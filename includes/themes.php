<?php
/**
 * القوالب: الفحص والتثبيت المشترك + متجر القوالب (جهة المتجر styles.ojuba.net وجهة كل موقع)
 * -------------------------------------------------------------------------------------------
 * - themeZipStage()        : فحص أرشيف قالب واستخراجه لمجلد مؤقت محمي (مشترك بين رفع ZIP اليدوي والتثبيت من المتجر)
 * - themeInstallFromStage(): نقل القالب المفحوص إلى templates/ مع نسخة احتياطية للقالب القديم بنفس الاسم
 * - store*()               : وحدة «سجل القوالب» (themestore) — الموقع الذي يوزّع القوالب (styles.ojuba.net)
 * - themeMarket*()         : «متجر القوالب» داخل لوحة تحكم أي موقع — جلب الفهرس الموقّع، التحقق، التوافق، التثبيت
 *
 * الفهرس الموقّع: {"payload": "<نص JSON>", "signature": "<base64>", "alg": "RSA-SHA256"}
 * يُتحقق من التوقيع على نص payload حرفياً بالمفتاح العام المضبوط بالموقع (THEME_STORE_PUBLIC_KEY أو settings.theme_store_pubkey)،
 * ثم يُطابق SHA-256 لملف ZIP مع القيمة الموقّعة قبل أي استخراج.
 */

/** رابط المتجر الافتراضي — يمكن تغييره من صفحة القوالب (settings.theme_store_url) */
if (!defined('THEME_STORE_DEFAULT_URL')) {
	define('THEME_STORE_DEFAULT_URL', 'https://styles.ojuba.net/');
}
/**
 * المفتاح العام الرسمي لمتجر أُعجوبة (PEM). يُنسخ من صفحة «سجل القوالب» بموقع المتجر بعد توليد المفتاح هناك.
 * مفتاح styles.ojuba.net الرسمي. يمكن لأي موقع استخدام متجر آخر بلصق مفتاحه في «إعدادات المتجر».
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
		"videos" => false, "forms" => true, "landing" => true, "themestore" => false, "pluginstore" => false,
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

/* ============================== جهة المتجر: وحدة «سجل القوالب» (themestore) ============================== */

function storeEnsureTables()
{
	global $con;
	$con->exec("CREATE TABLE IF NOT EXISTS `store_themes` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`slug` varchar(60) NOT NULL,
		`name` varchar(190) NOT NULL,
		`name_en` varchar(190) DEFAULT NULL,
		`description` text DEFAULT NULL,
		`description_en` text DEFAULT NULL,
		`version` varchar(30) NOT NULL DEFAULT '1.0.0',
		`author` varchar(190) DEFAULT NULL,
		`author_url` varchar(255) DEFAULT NULL,
		`activity_type` varchar(60) DEFAULT NULL,
		`modules` text DEFAULT NULL,
		`languages` varchar(20) NOT NULL DEFAULT 'ar,en',
		`min_script` varchar(30) DEFAULT NULL,
		`demo_url` varchar(255) DEFAULT NULL,
		`screenshot` varchar(190) DEFAULT NULL,
		`zip_file` varchar(190) DEFAULT NULL,
		`zip_sha256` char(64) DEFAULT NULL,
		`zip_size` int(11) NOT NULL DEFAULT 0,
		`changelog` text DEFAULT NULL,
		`featured` tinyint(1) NOT NULL DEFAULT 0,
		`ordering` int(11) NOT NULL DEFAULT 0,
		`downloads` int(11) NOT NULL DEFAULT 0,
		`status` varchar(20) NOT NULL DEFAULT 'active',
		`created_at` datetime DEFAULT NULL,
		`updated_at` datetime DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `slug` (`slug`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function storeRequireModule()
{
	if (!moduleEnabled('themestore')) {
		sweet("error", "الوحدة غير مفعّلة", "وحدة «سجل القوالب» غير مفعّلة حالياً. يمكنك تفعيلها من صفحة الإضافات.", "addons");
		exit;
	}
}

function storeFilesDir($sub)
{
	$dir = getpath() . 'files/themestore/' . $sub . '/';
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	if ($sub === 'zips') {
		themeDenyHtaccess($dir); // التحميل عبر api/v1/theme-download فقط (يُحتسب العدّاد)
	}
	return $dir;
}

/** مفتاحا التوقيع (RSA-2048) — يُولَّدان مرة واحدة ويُحفظان في settings (لا يُعرض الخاص إطلاقاً) */
function storeSigningKeys($generate = true)
{
	global $site;
	$priv = (string) ($site['themestore_private_key'] ?? '');
	$pub = (string) ($site['themestore_public_key'] ?? '');
	if (($priv === '' || $pub === '') && $generate && function_exists('openssl_pkey_new')) {
		$res = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256']);
		if ($res && @openssl_pkey_export($res, $priv)) {
			$det = openssl_pkey_get_details($res);
			$pub = (string) ($det['key'] ?? '');
			if ($pub !== '') {
				saveSetting('themestore_private_key', $priv);
				saveSetting('themestore_public_key', $pub);
				$site['themestore_private_key'] = $priv;
				$site['themestore_public_key'] = $pub;
			}
		}
	}
	return ['private' => $priv, 'public' => $pub];
}

function storeSign($payload)
{
	$keys = storeSigningKeys(true);
	if ($keys['private'] === '') {
		return '';
	}
	$sig = '';
	if (!@openssl_sign($payload, $sig, $keys['private'], OPENSSL_ALGO_SHA256)) {
		return '';
	}
	return base64_encode($sig);
}

function storeThemeRow($r)
{
	global $site;
	$base = rtrim($site['site_url'], '/') . '/';
	$mods = json_decode((string) ($r['modules'] ?? ''), true);
	return [
		'slug' => $r['slug'],
		'name' => $r['name'],
		'name_en' => (string) ($r['name_en'] ?: $r['name']),
		'description' => (string) $r['description'],
		'description_en' => (string) ($r['description_en'] ?: $r['description']),
		'version' => $r['version'],
		'author' => (string) $r['author'],
		'author_url' => (string) $r['author_url'],
		'activity_type' => (string) $r['activity_type'],
		'modules' => is_array($mods) ? $mods : (object) [],
		'languages' => array_values(array_filter(explode(',', (string) $r['languages']))),
		'min_script' => (string) $r['min_script'],
		'demo_url' => (string) $r['demo_url'],
		'screenshot' => $r['screenshot'] ? $base . 'files/themestore/shots/' . $r['screenshot'] : '',
		'download' => $base . 'api/v1/theme-download.php?slug=' . rawurlencode($r['slug']),
		'sha256' => (string) $r['zip_sha256'],
		'size' => (int) $r['zip_size'],
		'changelog' => (string) $r['changelog'],
		'featured' => (int) $r['featured'] === 1,
		'downloads' => (int) $r['downloads'],
		'updated' => (string) $r['updated_at'],
	];
}

/** الفهرس الموقّع كاملاً (يُخدم من api/v1/themes) */
function storeCatalogResponse()
{
	global $con, $site;
	storeEnsureTables();
	$rows = $con->query("SELECT * FROM store_themes WHERE status = 'active' AND zip_file IS NOT NULL ORDER BY featured DESC, ordering ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
	$payload = json_encode([
		'format' => 1,
		'store' => $site['name'] ?? 'Ojuba Styles',
		'url' => rtrim($site['site_url'], '/') . '/',
		'generated' => gmdate('c'),
		'themes' => array_map('storeThemeRow', $rows),
	], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	return ['payload' => $payload, 'signature' => storeSign($payload), 'alg' => 'RSA-SHA256'];
}

/**
 * ينشئ ZIP نظيفاً (بلا مجلد لاف، بلا ملفات نظام) من مجلد قالب مفحوص — هذا ما يُوزَّع للمواقع
 * @return array ['ok', 'file', 'sha256', 'size', 'error']
 */
function storeBuildZip($root, $slug, $version)
{
	$dir = storeFilesDir('zips');
	$name = $slug . '-' . preg_replace('/[^0-9a-zA-Z.-]/', '', $version) . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.zip';
	$zip = new ZipArchive();
	if ($zip->open($dir . $name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		return ['ok' => false, 'error' => 'تعذّر إنشاء أرشيف التوزيع'];
	}
	$real = realpath($root);
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, RecursiveDirectoryIterator::SKIP_DOTS));
	foreach ($it as $f) {
		if ($f->isFile() && !in_array(strtolower($f->getFilename()), ['store.json', '.ds_store'], true)) {
			$zip->addFile($f->getPathname(), substr($f->getPathname(), strlen($real) + 1));
		}
	}
	$zip->close();
	return ['ok' => true, 'file' => $name, 'sha256' => hash_file('sha256', $dir . $name), 'size' => filesize($dir . $name)];
}

/* ============================== جهة كل موقع: «متجر القوالب» ============================== */

function themeMarketUrl()
{
	global $site;
	$u = trim((string) ($site['theme_store_url'] ?? ''));
	if ($u === '') {
		$u = THEME_STORE_DEFAULT_URL;
	}
	return rtrim($u, '/') . '/';
}

function themeMarketPublicKey()
{
	global $site;
	$k = trim((string) ($site['theme_store_pubkey'] ?? ''));
	return $k !== '' ? $k : trim(THEME_STORE_PUBLIC_KEY);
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
		return ['ok' => false, 'error' => 'لم يُضبط المفتاح العام للمتجر بعد — الصقه من «إعدادات المتجر».', 'code' => 'no_key'];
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

/** نوع النشاط المقابل لإعداد business_type (لترتيب «مقترح لك») */
function themeMarketActivityFor($businessType)
{
	$m = ['person' => 'personal_portfolio', 'blog_site' => 'blog', 'news_site' => 'blog', 'sports_site' => 'blog',
		'professional_service' => 'consulting_company', 'organization' => 'company', 'local_business' => 'company',
		'restaurant' => 'company', 'store' => 'company', 'medical_business' => 'company', 'educational_organization' => 'company'];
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
	$dl = themeMarketFetch((string) $t['download'], 25 * 1024 * 1024, 60);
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
