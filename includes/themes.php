<?php
/**
 * القوالب: الفحص والتثبيت المشترك + «متجر القوالب» داخل لوحة تحكم كل موقع
 * - themeZipStage()        : فحص أرشيف قالب واستخراجه لمجلد مؤقت محمي (رفع ZIP اليدوي والتثبيت من المتجر)
 * - themeInstallFromStage(): نقل القالب المفحوص إلى templates/ مع نسخة احتياطية للقالب القديم بنفس الاسم
 * - themeMarket*()         : متجر القوالب الرسمي styles.ojuba.net — جلب الفهرس الموقّع، التحقق، التوافق، التثبيت
 *
 * الفهرس الموقّع: {"payload": "<نص JSON>", "signature": "<base64>", "alg": "RSA-SHA256"}
 * يُتحقق من التوقيع بالمفتاح العام الثابت THEME_STORE_PUBLIC_KEY، ثم يُطابق SHA-256 لملف ZIP مع القيمة الموقّعة قبل أي استخراج.
 */

/** رابط متجر القوالب الرسمي (ثابت لكل المواقع) */
if (!defined('THEME_STORE_DEFAULT_URL')) {
	define('THEME_STORE_DEFAULT_URL', 'https://styles.ojuba.net/');
}
/**
 * المفتاح العام الرسمي لمتجر القوالب styles.ojuba.net (PEM) — لا يُقبل أي فهرس لا يحمل توقيعه.
 */
if (!defined('THEME_STORE_PUBLIC_KEY')) {
	define('THEME_STORE_PUBLIC_KEY', <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAmP2vvhsD0KkXHatyixWi
5O8xdNsi0o0mEzbNQPaBs7H2abNZOfp1K6zugku5Jh0fcfLJtgKnWZHWsxwEKvFu
LnGLRMcPSGjwNWEKIA7kj0bcTgTEuyrdYWJRjC7FEg9Lw+E/O3tsZh7EE3G+y8l1
xc6Xk+84YQR8hrvI/fiWkgAW0NWQvxFSCX8ojAUgNAn8YUjDfq21eXi6bVzJbePX
fRmoqdSo9OqH8Egr5sJ7FLKX9qTxPVyD6OK9grnr6CN2DpXghD8ehKyhpN6GHzCr
tRXR9fYZ5KtPyvsvKALORy40BGKziKrUQqfW176ANhfi3haRfIvawQ/B9oOt6dnq
/QIDAQAB
-----END PUBLIC KEY-----
PEM);
}

/* ============================== أدوات عامة ============================== */

function themeTmpDir($sub)
{
	$dir = getpath() . 'abma/tmp/' . $sub . '/';
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	themeDenyHtaccess($dir);
	return $dir;
}

function themeDenyHtaccess($dir)
{
	$f = rtrim($dir, '/') . '/.htaccess';
	if (!is_file($f)) {
		@file_put_contents($f, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
	}
}

function themeRrmdir($dir)
{
	if (!is_dir($dir)) {
		return;
	}
	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($items as $item) {
		$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
	}
	@rmdir($dir);
}

function themeSlugify($v)
{
	$s = strtolower(preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $v));
	return substr(trim($s, '-_'), 0, 60);
}

/** قراءة theme.json لمجلد قالب (مسار كامل) — مصفوفة فارغة إن لم يوجد/غير صالح */
function themeJsonRead($dir)
{
	$f = rtrim($dir, '/') . '/theme.json';
	if (!is_file($f)) {
		return [];
	}
	$j = json_decode((string) @file_get_contents($f), true);
	return is_array($j) ? $j : [];
}

/** رقم إصدار قالب مثبّت (theme.json → version، أو store.json إن ثُبّت من المتجر) */
function themeInstalledVersion($slug)
{
	$dir = getpath() . 'templates/' . $slug;
	$j = themeJsonRead($dir);
	if (!empty($j['version'])) {
		return (string) $j['version'];
	}
	$s = @json_decode((string) @file_get_contents($dir . '/store.json'), true);
	return is_array($s) && !empty($s['version']) ? (string) $s['version'] : '';
}

/** القيم الافتراضية للوحدات (نفس themeManifest()) */
function themeModuleDefaults()
{
	return [
		"pages" => true, "blogs" => true, "blog_categories" => true, "services" => true, "portfolio" => true,
		"categories" => true, "contact" => true, "search" => true, "clients" => true, "team" => false,
		"testimonials" => false, "faq" => false, "stats" => false, "pricing" => false, "branches" => false,
		"certificates" => false, "mailing" => false, "ads" => false, "matches" => false, "standings" => false,
		"videos" => false, "forms" => true, "landing" => true,
	];
}

/* ============================== فحص أرشيف القالب ============================== */

/**
 * يفحص ملف ZIP لقالب ويستخرجه لمجلد مؤقت محمي.
 * @return array ['ok'=>bool, 'error'=>string, 'token','staging','root','slug','warnings'=>[], 'json'=>[]]
 */
function themeZipStage($zipPath, $origName = '', $forceSlug = '')
{
	$fail = function ($m, $dir = null) {
		if ($dir) {
			themeRrmdir($dir);
		}
		return ['ok' => false, 'error' => $m];
	};
	$allowedExt = ['twig', 'html', 'htm', 'css', 'scss', 'sass', 'less', 'map', 'js', 'mjs', 'json', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'avif', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'txt', 'md'];
	$textScanExt = ['twig', 'html', 'htm', 'css', 'scss', 'sass', 'less', 'js', 'mjs', 'json', 'txt', 'md'];
	$maxFiles = 3000;
	$maxTotal = 100 * 1024 * 1024;
	$maxSingle = 15 * 1024 * 1024;

	if (!class_exists('ZipArchive')) {
		return $fail('السيرفر لا يدعم معالجة ملفات zip حالياً (إضافة ZipArchive غير مفعّلة بـ PHP)');
	}
	$tmpRoot = themeTmpDir('theme_import');
	foreach ((glob($tmpRoot . '*', GLOB_ONLYDIR) ?: []) as $old) {
		if (@filemtime($old) < time() - 3600) {
			themeRrmdir($old);
		}
	}

	$zip = new ZipArchive();
	if ($zip->open($zipPath) !== true) {
		return $fail('تعذّر فتح ملف zip، قد يكون تالفاً');
	}
	$count = $zip->numFiles;
	if ($count <= 0) {
		$zip->close();
		return $fail('الأرشيف فارغ');
	}
	if ($count > $maxFiles) {
		$zip->close();
		return $fail('عدد الملفات داخل الأرشيف كبير جداً (الحد الأقصى ' . $maxFiles . ')');
	}
	$rootDirs = [];
	$total = 0;
	for ($i = 0; $i < $count; $i++) {
		$stat = $zip->statIndex($i);
		$name = $stat['name'];
		if (substr($name, -1) === '/') {
			continue;
		}
		if (strpos($name, '..') !== false || (isset($name[0]) && ($name[0] === '/' || $name[0] === '\\')) || preg_match('#^[a-zA-Z]:#', $name) || strpos($name, "\0") !== false) {
			$zip->close();
			return $fail('اسم ملف غير آمن داخل الأرشيف: ' . $name);
		}
		$base = strtolower(basename($name));
		if (in_array($base, ['.ds_store', 'thumbs.db'], true) || strpos($name, '__MACOSX/') === 0) {
			continue; // ملفات نظام تُتجاهل (تُحذف بعد الاستخراج)
		}
		if (in_array($base, ['.htaccess', '.user.ini', 'web.config', 'php.ini', '.htpasswd'], true)) {
			$zip->close();
			return $fail('غير مسموح بوجود ملف إعداد خادم (' . basename($name) . ') داخل القالب');
		}
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($ext, $allowedExt, true)) {
			$zip->close();
			return $fail('نوع ملف غير مسموح به داخل القالب: ' . $name . ' — المسموح: Twig, HTML, CSS, JS, JSON وملفات وسائط ثابتة');
		}
		if ($stat['size'] > $maxSingle) {
			$zip->close();
			return $fail('حجم أحد الملفات كبير جداً: ' . $name);
		}
		$total += $stat['size'];
		if ($total > $maxTotal) {
			$zip->close();
			return $fail('الحجم الإجمالي للملفات بعد فك الضغط أكبر من الحد المسموح (100 ميجابايت)');
		}
		$first = strstr($name, '/', true);
		$rootDirs[($first !== false && $first !== '') ? $first : '#ROOT#'] = true;
	}
	$wrapped = (count($rootDirs) === 1 && !isset($rootDirs['#ROOT#']));
	$wrapFolder = $wrapped ? array_key_first($rootDirs) : null;

	$token = bin2hex(random_bytes(16));
	$staging = $tmpRoot . $token;
	if (!@mkdir($staging, 0755, true)) {
		$zip->close();
		return $fail('تعذّر إنشاء مجلد مؤقت على السيرفر');
	}
	if (!$zip->extractTo($staging)) {
		$zip->close();
		return $fail('فشل استخراج ملفات الأرشيف', $staging);
	}
	$zip->close();
	themeRrmdir($staging . '/__MACOSX');

	$realStaging = realpath($staging);
	$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($staging, RecursiveDirectoryIterator::SKIP_DOTS));
	foreach ($iter as $file) {
		if ($file->isDir()) {
			continue;
		}
		$fn = strtolower($file->getFilename());
		if ($fn === '.ds_store' || $fn === 'thumbs.db') {
			@unlink($file->getPathname());
			continue;
		}
		$real = realpath($file->getPathname());
		if ($real === false || strpos($real, $realStaging) !== 0) {
			return $fail('تم رصد محاولة إفلات مسار غير آمنة داخل الأرشيف', $staging);
		}
		$ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
		if (in_array($ext, $textScanExt, true)) {
			$c = @file_get_contents($file->getPathname());
			if ($c !== false && (stripos($c, '<?php') !== false || stripos($c, '<?=') !== false)) {
				return $fail('تم رصد كود PHP داخل ملف من المفترض أنه ثابت: ' . $file->getFilename() . ' — القوالب لا تقبل أي كود من جانب الخادم', $staging);
			}
		}
	}
	$root = $wrapped ? rtrim($staging . '/' . $wrapFolder, '/') : rtrim($staging, '/');
	if (!is_dir($root)) {
		return $fail('تعذّر تحديد مجلد القالب داخل الأرشيف', $staging);
	}

	$slug = $forceSlug !== '' ? themeSlugify($forceSlug) : themeSlugify($wrapped ? $wrapFolder : pathinfo($origName, PATHINFO_FILENAME));
	if ($slug === '') {
		$slug = 'theme-' . substr($token, 0, 8);
	}

	$warnings = [];
	if (!is_file($root . '/base.twig') && !is_file($root . '/home.twig')) {
		$warnings[] = 'لا يوجد ملف home.twig أو base.twig — تأكد أن الأرشيف قالب أُعجوبة صالح.';
	}
	if (!is_file($root . '/screenshot.png')) {
		@file_put_contents($root . '/screenshot.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
		$warnings[] = 'لا يوجد ملف screenshot.png داخل القالب — تم إنشاء صورة فارغة تلقائياً حتى يظهر في المعرض.';
	}
	$json = [];
	if (is_file($root . '/theme.json')) {
		$json = json_decode((string) file_get_contents($root . '/theme.json'), true);
		if (!is_array($json)) {
			$json = [];
			$warnings[] = 'ملف theme.json غير صالح (JSON غير سليم) — سيعمل القالب بالإعدادات الافتراضية.';
		}
	} else {
		$warnings[] = 'لا يوجد ملف theme.json — ستُفعَّل الوحدات الأساسية فقط.';
	}

	return ['ok' => true, 'error' => '', 'token' => $token, 'staging' => $staging, 'root' => $root, 'slug' => $slug, 'warnings' => $warnings, 'json' => $json];
}

/** إيجاد مجلد القالب داخل staging موجود (لمرحلة تأكيد الاستبدال) */
function themeStageRoot($staging)
{
	$entries = array_values(array_diff(scandir($staging) ?: [], ['.', '..', '.htaccess']));
	if (count($entries) === 1 && is_dir($staging . '/' . $entries[0])) {
		return $staging . '/' . $entries[0];
	}
	return $staging;
}

/** نسخة ZIP احتياطية من قالب موجود قبل استبداله (backups/themes/) */
function themeBackupFolder($slug)
{
	$dir = getpath() . 'templates/' . $slug;
	if (!is_dir($dir) || !class_exists('ZipArchive')) {
		return '';
	}
	$bdir = getpath() . 'backups/themes/';
	if (!is_dir($bdir)) {
		@mkdir($bdir, 0755, true);
	}
	themeDenyHtaccess(getpath() . 'backups/');
	$ver = preg_replace('/[^0-9a-zA-Z.-]/', '', themeInstalledVersion($slug)) ?: 'x';
	$file = $bdir . $slug . '-' . $ver . '-' . date('Ymd-His') . '.zip';
	$zip = new ZipArchive();
	if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		return '';
	}
	$real = realpath($dir);
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, RecursiveDirectoryIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->isFile()) {
			$zip->addFile($f->getPathname(), $slug . '/' . substr($f->getPathname(), strlen($real) + 1));
		}
	}
	$zip->close();
	return $file;
}

/** نقل القالب المفحوص إلى templates/{slug} (يستبدل الموجود بعد نسخه احتياطياً) */
function themeInstallFromStage($root, $staging, $slug, $storeMeta = null)
{
	$target = getpath() . 'templates/' . $slug;
	$backup = '';
	if (is_dir($target)) {
		$backup = themeBackupFolder($slug);
		themeRrmdir($target);
	}
	if ($storeMeta !== null) {
		@file_put_contents($root . '/store.json', json_encode($storeMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
	}
	if (!@rename($root, $target)) {
		themeRrmdir($staging);
		return ['ok' => false, 'error' => 'تعذّر نقل ملفات القالب إلى مجلد templates (تحقق من صلاحيات الكتابة)'];
	}
	themeRrmdir($staging);
	// ذاكرة Twig المؤقتة قد تحمل نسخة قديمة من القالب
	foreach ((glob(getpath() . 'compilation_cache/*', GLOB_ONLYDIR) ?: []) as $d) {
		themeRrmdir($d);
	}
	return ['ok' => true, 'backup' => $backup ? basename($backup) : ''];
}

/* ============================== جهة كل موقع: «متجر القوالب» ============================== */

function themeMarketUrl()
{
	return rtrim(THEME_STORE_DEFAULT_URL, '/') . '/';
}

function themeMarketPublicKey()
{
	return trim(THEME_STORE_PUBLIC_KEY);
}

/** جلب ثنائي من رابط (cURL أو file_get_contents) */
function themeMarketFetch($url, $maxBytes, $timeout = 20)
{
	if (!preg_match('#^https?://#i', $url)) {
		return ['body' => null, 'error' => 'رابط غير صالح'];
	}
	if (function_exists('curl_init')) {
		$ch = curl_init($url);
		$buf = '';
		curl_setopt_array($ch, [
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 4,
			CURLOPT_TIMEOUT => $timeout,
			CURLOPT_CONNECTTIMEOUT => 8,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_USERAGENT => 'OjubaThemeMarket/' . installedVersion(),
			CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, $maxBytes) {
				$buf .= $chunk;
				return strlen($buf) > $maxBytes ? 0 : strlen($chunk);
			},
		]);
		$ok = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$err = curl_error($ch);
		curl_close($ch);
		if (strlen($buf) > $maxBytes) {
			return ['body' => null, 'error' => 'حجم الملف أكبر من المسموح'];
		}
		if ($ok === false) {
			return ['body' => null, 'error' => $err ?: 'فشل الاتصال بالمتجر'];
		}
		if ($code >= 400) {
			return ['body' => null, 'error' => 'استجابة المتجر: HTTP ' . $code];
		}
		return ['body' => $buf, 'error' => null];
	}
	$ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => "User-Agent: OjubaThemeMarket\r\n"]]);
	$body = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
	if ($body === false) {
		return ['body' => null, 'error' => 'فشل الاتصال بالمتجر'];
	}
	if (strlen($body) > $maxBytes) {
		return ['body' => null, 'error' => 'حجم الملف أكبر من المسموح'];
	}
	return ['body' => $body, 'error' => null];
}

/**
 * الفهرس بعد التحقق من التوقيع (مخزَّن مؤقتاً 6 ساعات بـ abma/tmp/theme_market/)
 * @return array ['ok', 'error', 'catalog'=>[...], 'cached_at']
 */
function themeMarketCatalog($force = false)
{
	$pub = themeMarketPublicKey();
	if ($pub === '') {
		return ['ok' => false, 'error' => 'المفتاح العام لمتجر القوالب غير موجود بالسكربت — حدّث أُعجوبة لآخر إصدار.', 'code' => 'no_key'];
	}
	$cacheFile = themeTmpDir('theme_market') . 'catalog-' . md5(themeMarketUrl() . $pub) . '.json';
	$raw = null;
	// force (فتح صفحة المتجر) يجلب نسخة جديدة دائماً، إلا إن كانت المخزّنة عمرها أقل من 30 ثانية (منع تكرار الطلب بنقرات متتالية)
	if (is_file($cacheFile) && filemtime($cacheFile) > time() - ($force ? 30 : 6 * 3600)) {
		$raw = @file_get_contents($cacheFile);
	}
	$fresh = false;
	if (!$raw) {
		$r = themeMarketFetch(themeMarketUrl() . 'api/v1/themes.php', 4 * 1024 * 1024, 15);
		if ($r['body'] === null) {
			if (is_file($cacheFile)) {
				$raw = @file_get_contents($cacheFile); // آخر نسخة سليمة عند تعذّر الاتصال
			} else {
				return ['ok' => false, 'error' => 'تعذّر الاتصال بالمتجر: ' . $r['error']];
			}
		} else {
			$raw = $r['body'];
			$fresh = true;
		}
	}
	$env = json_decode((string) $raw, true);
	if (!is_array($env) || empty($env['payload']) || empty($env['signature'])) {
		return ['ok' => false, 'error' => 'استجابة المتجر غير صالحة'];
	}
	$ok = function_exists('openssl_verify') ? @openssl_verify($env['payload'], (string) base64_decode($env['signature'], true), $pub, OPENSSL_ALGO_SHA256) : -1;
	if ($ok !== 1) {
		return ['ok' => false, 'error' => $ok === -1 ? 'السيرفر لا يدعم التحقق من التوقيع (إضافة OpenSSL غير مفعّلة)' : 'توقيع فهرس المتجر غير صحيح — لن يُعرض أو يُثبَّت شيء منه. تحقق من المفتاح العام ورابط المتجر.'];
	}
	$cat = json_decode($env['payload'], true);
	if (!is_array($cat) || !isset($cat['themes']) || !is_array($cat['themes'])) {
		return ['ok' => false, 'error' => 'محتوى فهرس المتجر غير صالح'];
	}
	if ($fresh) {
		@file_put_contents($cacheFile, $raw);
	}
	return ['ok' => true, 'catalog' => $cat, 'cached_at' => @filemtime($cacheFile) ?: time()];
}

/** عدد المحتوى لكل وحدة بالموقع الحالي (للتقرير) */
function themeMarketContentCounts()
{
	global $con;
	static $c = null;
	if ($c !== null) {
		return $c;
	}
	$map = ['blogs' => 'blogs', 'services' => 'services', 'portfolio' => 'portfolio', 'team' => 'team', 'testimonials' => 'testimonials',
		'faq' => 'faq', 'stats' => 'stats', 'pricing' => 'pricing', 'branches' => 'branches', 'certificates' => 'certificates',
		'clients' => 'clients', 'pages' => 'pages', 'matches' => 'sport_matches', 'standings' => 'sport_standings', 'videos' => 'sport_videos'];
	$c = [];
	foreach ($map as $m => $t) {
		try {
			$c[$m] = (int) $con->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
		} catch (\Throwable $e) {
			$c[$m] = 0;
		}
	}
	return $c;
}

function themeMarketModuleLabels()
{
	return ['blogs' => 'المقالات', 'services' => 'الخدمات', 'portfolio' => 'معرض الأعمال', 'team' => 'فريق العمل',
		'testimonials' => 'آراء العملاء', 'faq' => 'الأسئلة الشائعة', 'stats' => 'الإحصائيات', 'pricing' => 'الأسعار',
		'branches' => 'الفروع', 'certificates' => 'الشهادات', 'clients' => 'العملاء', 'pages' => 'الصفحات',
		'matches' => 'المباريات', 'standings' => 'جدول الترتيب', 'videos' => 'الفيديوهات'];
}

/**
 * تصنيفات المتجر كما يرسلها الفهرس الموقّع (مفتاح categories)، وإلا القائمة المضمّنة بالنواة.
 * يعيد [مفتاح => ['label' => ..., 'label_en' => ..., 'icon' => mdi-..., 'subs' => [مفتاح => [عربي، إنجليزي]]]]
 * فيظهر أي تصنيف جديد يضيفه مالك المتجر في لوحات تحكم كل المواقع دون تحديث السكربت.
 */
function marketCatalogCategories($raw, array $defaults, array $subDefaults = [])
{
	$clean = function ($v) {
		return mb_substr(trim(strip_tags((string) $v)), 0, 120);
	};
	$out = [];
	if (is_array($raw)) {
		foreach (array_slice($raw, 0, 60) as $c) {
			$k = is_array($c) ? (string) ($c['key'] ?? '') : '';
			if (!preg_match('/^[a-z0-9_]{1,40}$/', $k) || isset($out[$k])) {
				continue;
			}
			$label = $clean($c['label'] ?? '');
			if ($label === '') {
				continue;
			}
			$icon = (string) ($c['icon'] ?? '');
			$subs = [];
			foreach (array_slice((array) ($c['subs'] ?? []), 0, 60) as $sc) {
				$sk = is_array($sc) ? (string) ($sc['key'] ?? '') : '';
				$sl = is_array($sc) ? $clean($sc['label'] ?? '') : '';
				if (preg_match('/^[a-z0-9_]{1,40}$/', $sk) && $sl !== '') {
					$subs[$sk] = [$sl, $clean($sc['label_en'] ?? '') ?: $sl];
				}
			}
			$out[$k] = ['label' => $label, 'label_en' => $clean($c['label_en'] ?? '') ?: $label,
				'icon' => preg_match('/^mdi-[a-z0-9-]{1,60}$/', $icon) ? $icon : ($defaults[$k][2] ?? 'mdi-shape-outline'), 'subs' => $subs];
		}
	}
	if ($out) {
		return $out;
	}
	foreach ($defaults as $k => $v) {
		$subs = [];
		foreach ($subDefaults[$k] ?? [] as $sk => $sv) {
			$subs[$sk] = [$sv[0], $sv[1] ?? $sv[0]];
		}
		$out[$k] = ['label' => $v[0], 'label_en' => $v[1] ?? $v[0], 'icon' => $v[2] ?? 'mdi-shape-outline', 'subs' => $subs];
	}
	return $out;
}

/** قائمة التصنيفات للواجهة (بلغة لوحة التحكم) */
function marketCategoryList(array $defs)
{
	$en = function_exists('adminLang') && adminLang() === 'en';
	$list = [];
	foreach ($defs as $k => $v) {
		$subs = [];
		foreach ($v['subs'] as $sk => $sv) {
			$subs[] = ['key' => $sk, 'label' => $sv[$en ? 1 : 0]];
		}
		$list[] = ['key' => $k, 'label' => $en ? $v['label_en'] : $v['label'], 'icon' => $v['icon'], 'subs' => $subs];
	}
	return $list;
}

/**
 * تصنيفات القوالب حسب نوع النشاط — [عربي, إنجليزي, أيقونة mdi, وصف].
 * نسخة مطابقة في includes/store-server.php (storeCategoryDefs) لخادم المتجر — أبقِهما متطابقتين.
 */
function themeActivityDefs()
{
	return [
		'company' => ['شركات ومؤسسات', 'Companies', 'mdi-domain', 'مواقع تعريفية للشركات والمؤسسات بخدماتها وأعمالها وفريقها.'],
		'tech_company' => ['تقنية وبرمجيات', 'Tech & software', 'mdi-laptop', 'شركات التقنية والبرمجيات والمنتجات الرقمية والوكالات.'],
		'consulting_company' => ['خدمات مهنية', 'Professional services', 'mdi-briefcase-outline', 'مكاتب الاستشارات والمحاماة والمحاسبة والخدمات المهنية.'],
		'restaurant' => ['مطاعم ومقاهي', 'Restaurants & cafés', 'mdi-silverware-fork-knife', 'قوائم طعام رقمية ومواقع المطاعم والمقاهي.'],
		'medical' => ['طبي وصحي', 'Medical & health', 'mdi-stethoscope', 'العيادات والمراكز الطبية والصيدليات ومواقع الصحة.'],
		'education' => ['تعليم وتدريب', 'Education & training', 'mdi-school-outline', 'الأكاديميات ومنصات الدورات والمعاهد ومراكز التدريب.'],
		'blog' => ['أخبار ومدونات', 'News & blogs', 'mdi-newspaper-variant-outline', 'المواقع التي يكون المحتوى المكتوب محورها: أخبار ومجلات ومدونات ووصفات.'],
		'sports' => ['رياضة ولياقة', 'Sports & fitness', 'mdi-trophy-outline', 'الأندية والصالات الرياضية ومواقع الأخبار الرياضية.'],
		'travel' => ['سياحة وسفر', 'Travel & tourism', 'mdi-airplane', 'شركات السفر ومنظمو الرحلات والإرشاد السياحي.'],
		'personal_portfolio' => ['سير ذاتية وأعمال شخصية', 'Personal & portfolios', 'mdi-account-tie-outline', 'الأفراد والمستقلون لعرض سيرهم الذاتية وأعمالهم.'],
		'other' => ['أخرى', 'Other', 'mdi-shape-outline', 'قوالب عامة لا تنتمي لنشاط محدد.'],
	];
}

/** التسميات العربية لتصنيفات القوالب */
function themeActivities()
{
	$out = [];
	foreach (themeActivityDefs() as $k => $v) {
		$out[$k] = $v[0];
	}
	return $out;
}

/** تصنيف القالب المناسب لنوع نشاط الموقع (business_type بالإعدادات) */
function themeMarketActivityFor($businessType)
{
	$m = ['person' => 'personal_portfolio', 'blog_site' => 'blog', 'news_site' => 'blog', 'sports_site' => 'sports',
		'professional_service' => 'consulting_company', 'organization' => 'company', 'local_business' => 'company',
		'restaurant' => 'restaurant', 'store' => 'company', 'medical_business' => 'medical', 'educational_organization' => 'education'];
	return $m[$businessType] ?? '';
}

/**
 * تقرير توافق قالب من الفهرس مع بيانات هذا الموقع
 * @return array ['blocking'=>[], 'warn'=>[], 'shown'=>[], 'hidden'=>[], 'empty'=>[], 'recommended'=>bool]
 */
function themeMarketCompat($t)
{
	global $site;
	$labels = themeMarketModuleLabels();
	$counts = themeMarketContentCounts();
	$mods = array_merge(themeModuleDefaults(), is_array($t['modules'] ?? null) ? $t['modules'] : []);
	$r = ['blocking' => [], 'warn' => [], 'shown' => [], 'hidden' => [], 'empty' => [], 'recommended' => false];
	foreach ($labels as $m => $label) {
		$n = $counts[$m] ?? 0;
		if (!empty($mods[$m])) {
			if ($n > 0) {
				$r['shown'][] = ['module' => $m, 'label' => $label, 'count' => $n];
			} else {
				$r['empty'][] = ['module' => $m, 'label' => $label];
			}
		} elseif ($n > 0) {
			$r['hidden'][] = ['module' => $m, 'label' => $label, 'count' => $n];
		}
	}
	$min = trim((string) ($t['min_script'] ?? ''));
	if ($min !== '' && version_compare(installedVersion(), $min, '<')) {
		$r['blocking'][] = 'يتطلب أُعجوبة ' . $min . ' أو أحدث (المثبَّت لديك ' . installedVersion() . ') — حدّث السكربت أولاً.';
	}
	$langs = is_array($t['languages'] ?? null) && $t['languages'] ? $t['languages'] : ['ar', 'en'];
	$mode = $site['language_mode'] ?? 'both';
	if ($mode === 'ar' && !in_array('ar', $langs, true)) {
		$r['blocking'][] = 'القالب لا يدعم العربية، وموقعك مضبوط على العربية فقط.';
	} elseif ($mode === 'en' && !in_array('en', $langs, true)) {
		$r['blocking'][] = 'القالب لا يدعم الإنجليزية، وموقعك مضبوط على الإنجليزية فقط.';
	} elseif ($mode === 'both' && count(array_intersect(['ar', 'en'], $langs)) < 2) {
		$r['warn'][] = 'القالب يدعم ' . (in_array('ar', $langs, true) ? 'العربية' : 'الإنجليزية') . ' فقط، وموقعك بلغتين.';
	}
	if ($r['hidden']) {
		$r['warn'][] = 'بعض محتواك لن يظهر بهذا القالب: ' . implode('، ', array_map(function ($h) {
			return $h['label'] . ' (' . $h['count'] . ')';
		}, $r['hidden'])) . '. يمكنك تفعيل هذه الوحدات له من صفحة الإضافات بعد التثبيت.';
	}
	foreach ((array) ($t['requires_plugins'] ?? []) as $rp) {
		if (is_string($rp) && preg_match('/^[a-z0-9-]{2,60}$/', $rp) && !(function_exists('pluginIsActive') && pluginIsActive($rp))) {
			$ri = function_exists('pluginRead') ? pluginRead($rp) : null;
			$r['warn'][] = 'هذا القالب جزء من إضافة «' . ($ri['name'] ?? $rp) . '»، ولا يمكن تفعيله إلا بعد تثبيتها وتفعيلها' . ($ri ? '' : ' من متجر الإضافات') . '.';
		}
	}
	$act = themeMarketActivityFor($site['business_type'] ?? '');
	$r['recommended'] = $act !== '' && $act === ($t['activity_type'] ?? '');
	return $r;
}

/** تثبيت/تحديث قالب من المتجر: تنزيل ← مطابقة SHA-256 الموقّعة ← فحص ← تثبيت */
function themeMarketInstall($slug)
{
	$slug = themeSlugify($slug);
	$cat = themeMarketCatalog(true);
	if (!$cat['ok']) {
		return ['ok' => false, 'error' => $cat['error']];
	}
	$t = null;
	foreach ($cat['catalog']['themes'] as $x) {
		if (($x['slug'] ?? '') === $slug) {
			$t = $x;
			break;
		}
	}
	if (!$t) {
		return ['ok' => false, 'error' => 'القالب غير موجود في المتجر'];
	}
	$compat = themeMarketCompat($t);
	if ($compat['blocking']) {
		return ['ok' => false, 'error' => implode(' ', $compat['blocking'])];
	}
	if (!preg_match('/^[a-f0-9]{64}$/', (string) ($t['sha256'] ?? ''))) {
		return ['ok' => false, 'error' => 'بصمة القالب في الفهرس غير صالحة'];
	}
	$prep = marketPrepareDownload('themes', $t);
	if (!$prep['ok']) {
		return ['ok' => false, 'error' => $prep['error'], 'code' => $prep['code'] ?? ''];
	}
	$dl = themeMarketFetch($prep['url'], 25 * 1024 * 1024, 60);
	if ($dl['body'] === null) {
		return ['ok' => false, 'error' => 'تعذّر تنزيل القالب: ' . $dl['error']];
	}
	if (!hash_equals($t['sha256'], hash('sha256', $dl['body']))) {
		return ['ok' => false, 'error' => 'بصمة الملف المنزَّل لا تطابق الفهرس الموقّع — أُلغي التثبيت حمايةً لموقعك.'];
	}
	$tmp = themeTmpDir('theme_market') . 'dl-' . bin2hex(random_bytes(6)) . '.zip';
	file_put_contents($tmp, $dl['body']);
	$st = themeZipStage($tmp, $slug . '.zip', $slug);
	@unlink($tmp);
	if (!$st['ok']) {
		return ['ok' => false, 'error' => $st['error']];
	}
	$was = is_dir(getpath() . 'templates/' . $slug);
	$res = themeInstallFromStage($st['root'], $st['staging'], $slug, [
		'source' => themeMarketUrl(), 'slug' => $slug, 'version' => (string) $t['version'],
		'sha256' => $t['sha256'], 'installed_at' => date('c'),
	]);
	if (!$res['ok']) {
		return $res;
	}
	logAction($was ? 'theme_store_update' : 'theme_store_install', ($was ? 'تحديث قالب من المتجر: ' : 'تثبيت قالب من المتجر: ') . $slug . ' ' . $t['version']);
	return ['ok' => true, 'slug' => $slug, 'version' => $t['version'], 'updated' => $was, 'backup' => $res['backup'], 'warnings' => $st['warnings']];
}


/* ============================== تراخيص العناصر المدفوعة (جهة كل موقع) ============================== */

/** مفاتيح التراخيص المحفوظة: settings.market_licenses = {"themes:slug": "OJ-…", "plugins:slug": "OJ-…"} */
function marketLicenses()
{
	global $site;
	$a = json_decode((string) ($site['market_licenses'] ?? ''), true);
	return is_array($a) ? $a : [];
}

function marketLicenseFor($kind, $slug)
{
	return (string) (marketLicenses()[$kind . ':' . $slug] ?? '');
}

function marketLicenseSave($kind, $slug, $key)
{
	global $site;
	$a = marketLicenses();
	if ($key === '' || $key === null) {
		unset($a[$kind . ':' . $slug]);
	} else {
		$a[$kind . ':' . $slug] = (string) $key;
	}
	$v = json_encode($a, JSON_UNESCAPED_SLASHES);
	saveSetting('market_licenses', $v);
	$site['market_licenses'] = $v;
}

function marketNormalizeKey($key)
{
	$k = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) $key));
	return preg_match('/^OJ(-[A-Z0-9]{4}){4}$/', $k) ? $k : '';
}

function marketInstallId()
{
	global $site;
	$id = (string) ($site['install_id'] ?? '');
	if (!preg_match('/^[a-f0-9-]{16,64}$/', $id)) {
		$id = bin2hex(random_bytes(16));
		saveSetting('install_id', $id);
		$site['install_id'] = $id;
	}
	return $id;
}

function marketStoreBase($kind)
{
	return $kind === 'plugins' ? (function_exists('pluginMarketUrl') ? pluginMarketUrl() : '') : themeMarketUrl();
}

/**
 * طلب لخادم التراخيص في المتجر: action = check | activate | deactivate
 * @return array ['ok', 'code', 'error', 'license' => [...]|null]
 */
function marketLicenseCall($kind, $slug, $key, $action = 'check')
{
	global $site;
	$base = marketStoreBase($kind);
	if ($base === '') {
		return ['ok' => false, 'code' => 'net', 'error' => 'المتجر غير متاح'];
	}
	$url = $base . 'api/v1/license.php?' . http_build_query(['action' => $action, 'kind' => $kind, 'slug' => $slug, 'key' => $key, 'site' => rtrim((string) $site['site_url'], '/') . '/', 'iid' => marketInstallId()]);
	$r = themeMarketFetch($url, 65536, 20);
	if ($r['body'] === null) {
		return ['ok' => false, 'code' => 'net', 'error' => 'تعذّر الاتصال بخادم التراخيص: ' . $r['error']];
	}
	$j = json_decode((string) $r['body'], true);
	if (!is_array($j)) {
		return ['ok' => false, 'code' => 'net', 'error' => 'استجابة غير صالحة من خادم التراخيص'];
	}
	return ['ok' => !empty($j['status']), 'code' => (string) ($j['code'] ?? ''), 'error' => (string) ($j['message'] ?? ''), 'license' => is_array($j['license'] ?? null) ? $j['license'] : null];
}

/** أسعار العنصر من الفهرس للعرض: [['tier' => '1', 'price' => 29, 'label' => 'موقع واحد'], ...] + العملة */
function marketPricesShape(array $item)
{
	if (empty($item['paid'])) {
		return null;
	}
	$labels = ['1' => 'موقع واحد', '5' => '5 مواقع', 'unlimited' => 'مواقع غير محدودة'];
	$out = [];
	foreach ((array) ($item['prices'] ?? []) as $t => $p) {
		if (isset($labels[$t]) && (float) $p > 0) {
			$out[] = ['tier' => (string) $t, 'price' => (float) $p, 'label' => $labels[$t]];
		}
	}
	return ['currency' => preg_replace('/[^A-Z]/', '', strtoupper((string) ($item['currency'] ?? 'USD'))), 'options' => $out];
}

/** رابط التنزيل للعنصر المدفوع: نفس رابط الفهرس الموقّع + المفتاح ورابط الموقع (البصمة تبقى من الفهرس) */
function marketPaidDownloadUrl($url, $key)
{
	global $site;
	return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query(['license' => $key, 'site' => rtrim((string) $site['site_url'], '/') . '/', 'iid' => marketInstallId()]);
}

/** قبل تنزيل عنصر مدفوع: يتحقق من الترخيص ويفعّله لهذا الموقع. يعيد ['ok', 'url', 'error', 'code'] */
function marketPrepareDownload($kind, array $item)
{
	$url = (string) ($item['download'] ?? '');
	if (empty($item['paid'])) {
		return ['ok' => true, 'url' => marketReportAllowed() ? marketWithSite($url) : $url];
	}
	$key = marketLicenseFor($kind, (string) $item['slug']);
	if ($key === '') {
		return ['ok' => false, 'code' => 'license_required', 'error' => 'هذا العنصر مدفوع: أدخل مفتاح الترخيص أولاً (زر «لديّ ترخيص»)، أو اشترِه من المتجر.'];
	}
	$r = marketLicenseCall($kind, (string) $item['slug'], $key, 'activate');
	if (!$r['ok']) {
		return ['ok' => false, 'code' => $r['code'] ?: 'license', 'error' => $r['error'] ?: 'الترخيص غير صالح'];
	}
	if (empty($r['license']['updates_active'])) {
		return ['ok' => false, 'code' => 'expired', 'error' => 'انتهت فترة التحديثات لترخيص هذا العنصر. جدّد الترخيص من المتجر للحصول على الإصدارات الجديدة.'];
	}
	$dl = marketPaidDownloadUrl($url, $key);
	return ['ok' => true, 'url' => marketReportAllowed() ? $dl . '&report=1' : $dl];
}

/* ============ سجل المواقع المثبّتة لدى المتجرين (فقط بموافقة صاحب الموقع: settings.ojuba_ping = 1) ============
 * عند التنزيل يُضاف رابط الموقع ومعرّف التركيبة لرابط التنزيل، ومرة يومياً (أو عند تغيّر القائمة) يُرسَل لكل متجر
 * ما ثُبّت منه فقط: slug + الإصدار + مفعّل أم لا. لا اسم ولا بريد. عند إيقاف الموافقة يُطلب من المتجرين حذف السجل. */

function marketReportAllowed()
{
	return function_exists('ojubaPingAllowed') && ojubaPingAllowed();
}

function marketSiteUrl()
{
	global $site;
	return rtrim((string) ($site['site_url'] ?? ''), '/') . '/';
}

function marketWithSite($url)
{
	return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query(['site' => marketSiteUrl(), 'iid' => marketInstallId(), 'report' => 1]);
}

/** ما ثُبّت من المتجر فقط: [['slug','version','active'], ...] */
function marketInstalledItems($kind)
{
	global $site;
	$out = [];
	if ($kind === 'plugins') {
		if (!function_exists('pluginsInstalled')) {
			return [];
		}
		$active = pluginsActive();
		foreach (pluginsInstalled() as $p) {
			if (!empty($p['from_store'])) {
				$out[] = ['slug' => $p['slug'], 'version' => $p['version'], 'active' => in_array($p['slug'], $active, true) ? 1 : 0];
			}
		}
	} else {
		$current = (string) ($site['theme'] ?? '');
		foreach ((glob(getpath() . 'templates/*', GLOB_ONLYDIR) ?: []) as $d) {
			$s = @json_decode((string) @file_get_contents($d . '/store.json'), true);
			if (is_array($s) && !empty($s['source'])) {
				$slug = basename($d);
				$out[] = ['slug' => $slug, 'version' => themeInstalledVersion($slug), 'active' => $slug === $current ? 1 : 0];
			}
		}
	}
	usort($out, function ($a, $b) {
		return strcmp($a['slug'], $b['slug']);
	});
	return $out;
}

function marketPostJson($url, array $data)
{
	$body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	try {
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			curl_setopt_array($ch, [
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $body,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_USERAGENT => 'OjubaMarket/' . installedVersion(),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 4,
				CURLOPT_TIMEOUT => 8,
			]);
			$res = curl_exec($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			return $res !== false && $code >= 200 && $code < 300;
		}
		$ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nUser-Agent: OjubaMarket\r\n", 'content' => $body, 'timeout' => 8]]);
		return @file_get_contents($url, false, $ctx) !== false;
	} catch (\Throwable $e) {
		return false;
	}
}

/** يرسل القائمة لمتجر واحد إن تغيّرت أو مرّ يوم ($force = الآن). */
function marketReport($kind, $force = false)
{
	global $site;
	if (!marketReportAllowed() || !in_array($kind, ['themes', 'plugins'], true)) {
		return false;
	}
	$base = marketStoreBase($kind);
	if ($base === '') {
		return false;
	}
	$items = marketInstalledItems($kind);
	$hash = md5(json_encode($items) . marketSiteUrl() . installedVersion());
	$prev = explode('|', (string) ($site['market_report_' . $kind] ?? ''));
	if (!$force && ($prev[0] ?? '') === $hash && (time() - (int) ($prev[1] ?? 0)) < 86400) {
		return true;
	}
	if (!$items && ($prev[0] ?? '') === '') {
		return true;
	}
	$ok = marketPostJson($base . 'api/v1/installs.php', [
		'action' => 'report', 'kind' => $kind, 'iid' => marketInstallId(), 'site' => marketSiteUrl(),
		'script' => installedVersion(), 'items' => $items,
	]);
	if ($ok) {
		saveSetting('market_report_' . $kind, $hash . '|' . time());
	}
	return $ok;
}

function marketReportMaybe()
{
	marketReport('plugins');
	marketReport('themes');
}

/** عند إيقاف الموافقة: يطلب من المتجرين حذف سجل هذا الموقع. */
function marketReportForget()
{
	foreach (['plugins', 'themes'] as $kind) {
		$base = marketStoreBase($kind);
		if ($base !== '') {
			marketPostJson($base . 'api/v1/installs.php', ['action' => 'forget', 'kind' => $kind, 'iid' => marketInstallId()]);
		}
		saveSetting('market_report_' . $kind, '');
	}
}

/** القوالب المثبّتة التي لها إصدار أحدث في آخر فهرس مخزَّن (بلا اتصال شبكة) */
function themeMarketUpdatesCached()
{
	$pub = themeMarketPublicKey();
	if ($pub === '') {
		return [];
	}
	$cacheFile = getpath() . 'abma/tmp/theme_market/catalog-' . md5(themeMarketUrl() . $pub) . '.json';
	if (!is_file($cacheFile)) {
		return [];
	}
	$env = json_decode((string) @file_get_contents($cacheFile), true);
	$cat = is_array($env) ? json_decode((string) ($env['payload'] ?? ''), true) : null;
	$out = [];
	foreach ((is_array($cat) ? ($cat['themes'] ?? []) : []) as $t) {
		$s = themeSlugify($t['slug'] ?? '');
		if ($s !== '' && is_dir(getpath() . 'templates/' . $s)) {
			$v = themeInstalledVersion($s);
			if ($v !== '' && version_compare((string) $t['version'], $v, '>')) {
				$out[$s] = (string) $t['version'];
			}
		}
	}
	return $out;
}

/* ===================== قوالب تتطلب إضافات (requires_plugins) =====================
 * قالب يعلن في theme.json: "requires_plugins": ["food-menu"] لا يُفعَّل إلا والإضافات مفعّلة،
 * وإن عُطّلت الإضافة بعد تفعيله يُعرض الموقع مؤقتاً بالقالب الافتراضي (themeEnforceRequirements).
 * والإضافة نفسها تتحقق أن القالب النشط يدعمها عبر themeSupportsPlugin(). */

function themeRequiredPlugins($slug)
{
	static $cache = [];
	$slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $slug);
	if ($slug === '') {
		return [];
	}
	if (!isset($cache[$slug])) {
		$cache[$slug] = [];
		$f = getpath() . 'templates/' . $slug . '/theme.json';
		if (is_file($f)) {
			$j = json_decode((string) file_get_contents($f), true);
			$req = is_array($j) ? ($j['requires_plugins'] ?? []) : [];
			if (is_string($req)) {
				$req = [$req];
			}
			foreach ((array) $req as $p) {
				if (is_string($p) && preg_match('/^[a-z0-9-]{2,60}$/', $p)) {
					$cache[$slug][] = $p;
				}
			}
		}
	}
	return $cache[$slug];
}

/** الإضافات المطلوبة وغير المفعّلة: [['slug','name','installed'], ...] */
function themeMissingPlugins($slug)
{
	$out = [];
	foreach (themeRequiredPlugins($slug) as $p) {
		if (function_exists('pluginIsActive') && pluginIsActive($p)) {
			continue;
		}
		$info = function_exists('pluginRead') ? pluginRead($p) : null;
		$out[] = ['slug' => $p, 'name' => $info['name'] ?? $p, 'installed' => (bool) $info];
	}
	return $out;
}

/** هل القالب (النشط افتراضياً) يعلن دعمه للإضافة؟ */
function themeSupportsPlugin($pluginSlug, $themeSlug = null)
{
	global $site;
	return in_array($pluginSlug, themeRequiredPlugins($themeSlug ?? ($site['theme'] ?? '')), true);
}

/** نص قابل للعرض بأسماء الإضافات الناقصة */
function themeMissingPluginsLabel(array $missing)
{
	return implode('، ', array_map(function ($m) { return '«' . $m['name'] . '»'; }, $missing));
}

/** للموقع العام: إن كان القالب الحالي يتطلب إضافة غير مفعّلة يُعرض بقالب بديل (بالذاكرة فقط) */
function themeEnforceRequirements()
{
	global $site;
	$cur = (string) ($site['theme'] ?? '');
	if ($cur === '' || !themeRequiredPlugins($cur)) {
		return;
	}
	$missing = themeMissingPlugins($cur);
	if (!$missing) {
		return;
	}
	$fallback = '';
	if (is_dir(getpath() . 'templates/default') && !themeRequiredPlugins('default')) {
		$fallback = 'default';
	} else {
		foreach ((glob(getpath() . 'templates/*', GLOB_ONLYDIR) ?: []) as $d) {
			$s = basename($d);
			if (!themeRequiredPlugins($s) && is_file($d . '/home.twig')) {
				$fallback = $s;
				break;
			}
		}
	}
	if ($fallback !== '') {
		$GLOBALS['ojuba_theme_fallback'] = ['theme' => $cur, 'missing' => $missing];
		$site['theme'] = $fallback;
	}
}
