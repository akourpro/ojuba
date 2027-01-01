<?php
/**
 * الإضافات البرمجية (Plugins)
 * --------------------------------------------------------------------------------------
 * كل إضافة مجلد داخل plugins/{slug}/ يحوي plugin.json + ملف رئيسي (plugin.php افتراضياً).
 * - الإضافات المفعّلة تُحمَّل في نهاية includes/functions.php لكل طلب (الموقع ولوحة التحكم والـAPI).
 * - كل ملف PHP داخل الإضافة يجب أن يبدأ بالسطر: defined('OJUBA_BOOT') || exit;
 * - أي خطأ قاتل مصدره ملفات إضافة يعطّلها تلقائياً ويُسجَّل سببه (plugin_error_{slug}).
 * - لتعطيل كل الإضافات مؤقتاً: define('OJUBA_NO_PLUGINS', true); في includes/config.php.
 *
 * متجر الإضافات الرسمي plugins.ojuba.net بنفس آلية متجر القوالب: فهرس موقّع RSA-SHA256 + بصمة SHA-256 لكل ملف.
 *  - pluginMarket*() : تبويب «متجر الإضافات» بصفحة الإضافات البرمجية (الرابط والمفتاح ثابتان لكل المواقع).
 */

if (!defined('PLUGIN_STORE_DEFAULT_URL')) {
	define('PLUGIN_STORE_DEFAULT_URL', 'https://plugins.ojuba.net/');
}
/** المفتاح العام الرسمي لمتجر الإضافات plugins.ojuba.net (PEM) — لا يُقبل أي فهرس لا يحمل توقيعه */
if (!defined('PLUGIN_STORE_PUBLIC_KEY')) {
	define('PLUGIN_STORE_PUBLIC_KEY', <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAxMngEPJ998Et4kjHFk3W
aUTZMSD2wkXJoXazIexwmuoLTQImQuzTVBceEN4Racmtsy50dS3Yv2D+AjAFF4Z9
CFjM+5DC8GxxwgpCrYNH4ZEaN5Dbw+2qqxCXSXJQnMZo4LeaG3RoQ51ydDm+lrag
J/9wLxr7XOCryxuspiCP9wajCiQsEaHjGhr9EZRQE1Z5nNr0dx0tnAYNbMd1kQLX
dXNcQgSn4PAl+f5c2ce8Sj3iXhtrHjgqpNHVka5nX9KEzqtzLHdAtlQ/ioYaNNrL
QGYd0XLu2r6LTQB69stMm6AqyhVziLG7wY8PiYRW85UfoDfKdhvOyAc0ZPkXb0Fz
KwIDAQAB
-----END PUBLIC KEY-----
PEM);
}

$GLOBALS['ojuba_plugin_pages'] = [];
$GLOBALS['ojuba_plugin_routes'] = [];
$GLOBALS['ojuba_plugin_apis'] = [];
$GLOBALS['ojuba_plugins_loaded'] = [];
$GLOBALS['ojuba_plugin_current'] = '';

/* ============================== المسارات والقراءة ============================== */

function pluginsDir()
{
	return getpath() . 'plugins/';
}

/** ينشئ plugins/ مع .htaccess يمنع طلب ملفات PHP/JSON مباشرة (طبقة إضافية فوق سطر OJUBA_BOOT) */
function pluginsEnsureDir()
{
	$dir = pluginsDir();
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	$f = $dir . '.htaccess';
	if (!is_file($f)) {
		@file_put_contents($f, "<FilesMatch \"\\.(php|phtml|phar|php[0-9]|pht|inc|json|md|txt|sql|ini|log|lock|twig)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n");
	}
	return $dir;
}

function pluginSlugValid($slug)
{
	return is_string($slug) && preg_match('/^[a-z0-9][a-z0-9-]{1,59}$/', $slug) === 1;
}

/** بيانات إضافة مثبّتة من plugin.json (مع حقول محسوبة) أو null */
function pluginRead($slug)
{
	if (!pluginSlugValid($slug)) {
		return null;
	}
	$dir = pluginsDir() . $slug;
	$file = $dir . '/plugin.json';
	if (!is_file($file)) {
		return null;
	}
	$j = json_decode((string) @file_get_contents($file), true);
	if (!is_array($j)) {
		return null;
	}
	$main = basename((string) ($j['main'] ?? 'plugin.php'));
	if (strtolower(pathinfo($main, PATHINFO_EXTENSION)) !== 'php') {
		$main = 'plugin.php';
	}
	$store = @json_decode((string) @file_get_contents($dir . '/store.json'), true);
	return [
		'slug' => $slug,
		'name' => (string) ($j['name'] ?? $slug),
		'name_en' => (string) (($j['name_en'] ?? '') ?: ($j['name'] ?? $slug)),
		'description' => (string) ($j['description'] ?? ''),
		'description_en' => (string) (($j['description_en'] ?? '') ?: ($j['description'] ?? '')),
		'version' => preg_replace('/[^0-9a-zA-Z.-]/', '', (string) ($j['version'] ?? '1.0.0')) ?: '1.0.0',
		'requires' => preg_replace('/[^0-9.]/', '', (string) ($j['requires'] ?? '')),
		'requires_php' => preg_replace('/[^0-9.]/', '', (string) ($j['requires_php'] ?? '')),
		'depends' => pluginDependsList($j['depends'] ?? []),
		'author' => (string) ($j['author'] ?? ''),
		'author_url' => (string) ($j['author_url'] ?? ''),
		'icon' => (string) ($j['icon'] ?? 'mdi-puzzle-outline'),
		'main' => $main,
		'dir' => $dir,
		'main_path' => $dir . '/' . $main,
		'from_store' => is_array($store) && !empty($store['source']),
		'json' => $j,
	];
}

/** قائمة الإضافات المطلوبة (depends) بعد التنظيف */
function pluginDependsList($v)
{
	if (is_string($v)) {
		$v = preg_split('/[\s,]+/', $v);
	}
	return is_array($v) ? array_values(array_unique(array_filter(array_map('strval', $v), 'pluginSlugValid'))) : [];
}

/** اسم إضافة للعرض (المثبّتة أو من الفهرس المخزَّن) */
function pluginDisplayName($slug)
{
	$p = pluginRead($slug);
	if ($p) {
		return (function_exists('adminLang') && adminLang() === 'en') ? $p['name_en'] : $p['name'];
	}
	return $slug;
}

/** الإضافات المطلوبة غير المفعّلة لإضافة ما */
function pluginMissingDepends(array $p)
{
	$out = [];
	foreach (pluginDependsList($p['depends'] ?? []) as $d) {
		if ($d !== ($p['slug'] ?? '') && !pluginIsActive($d)) {
			$out[] = $d;
		}
	}
	return $out;
}

/** نص «تتطلب إضافة …» أو '' */
function pluginDependsReason(array $p)
{
	$miss = pluginMissingDepends($p);
	if (!$miss) {
		return '';
	}
	$names = array_map(function ($d) {
		return '«' . pluginDisplayName($d) . '»' . (pluginRead($d) ? '' : ' (غير مثبّتة)');
	}, $miss);
	return 'تتطلب تفعيل إضافة ' . implode('، ', $names) . ' أولاً';
}

/** الإضافات المفعّلة التي تعتمد على إضافة ما */
function pluginActiveDependents($slug)
{
	$out = [];
	foreach (pluginsActive() as $s) {
		$p = pluginRead($s);
		if ($p && in_array($slug, $p['depends'], true)) {
			$out[] = $s;
		}
	}
	return $out;
}

/** كل الإضافات المثبّتة (مرتّبة بالاسم) */
function pluginsInstalled()
{
	$out = [];
	foreach ((glob(pluginsDir() . '*', GLOB_ONLYDIR) ?: []) as $d) {
		$p = pluginRead(basename($d));
		if ($p) {
			$out[$p['slug']] = $p;
		}
	}
	uasort($out, function ($a, $b) {
		return strcmp($a['name'], $b['name']);
	});
	return $out;
}

function pluginsActive()
{
	global $site;
	$a = json_decode((string) ($site['plugins_active'] ?? ''), true);
	return is_array($a) ? array_values(array_filter($a, 'pluginSlugValid')) : [];
}

function pluginsSetActive(array $slugs)
{
	global $site;
	$slugs = array_values(array_unique(array_filter($slugs, 'pluginSlugValid')));
	$v = json_encode($slugs);
	saveSetting('plugins_active', $v);
	$site['plugins_active'] = $v;
}

function pluginIsActive($slug)
{
	return in_array($slug, pluginsActive(), true);
}

/** هل الإضافة متوافقة مع هذا الموقع؟ يعيد نص السبب أو '' */
function pluginIncompatibleReason(array $p)
{
	$req = (string) ($p['requires'] ?? ($p['min_script'] ?? ''));
	if ($req !== '' && version_compare(installedVersion(), $req, '<')) {
		return 'تتطلب أُعجوبة ' . $req . ' أو أحدث (المثبَّت لديك ' . installedVersion() . ')';
	}
	$php = (string) ($p['requires_php'] ?? '');
	if ($php !== '' && version_compare(PHP_VERSION, $php, '<')) {
		return 'تتطلب PHP ' . $php . ' أو أحدث (الخادم: ' . PHP_VERSION . ')';
	}
	return '';
}

/* ============================== التحميل والحماية من الأعطال ============================== */

/** يحفظ سبب تعطيل إضافة تلقائياً ويزيلها من قائمة المفعّلة */
function pluginFail($slug, $message)
{
	if (!pluginSlugValid($slug)) {
		return;
	}
	try {
		foreach (pluginActiveDependents($slug) as $dep) {
			pluginFail($dep, 'عُطّلت لأن الإضافة المطلوبة «' . $slug . '» عُطّلت');
		}
		pluginsSetActive(array_diff(pluginsActive(), [$slug]));
		saveSetting('plugin_error_' . $slug, date('Y-m-d H:i') . ' — ' . mb_substr((string) $message, 0, 600));
	} catch (\Throwable $e) {
		error_log('[Plugins] تعذّر تعطيل الإضافة ' . $slug . ': ' . $e->getMessage());
	}
	error_log('[Plugins] عُطّلت الإضافة ' . $slug . ' تلقائياً: ' . $message);
}

/** أي خطأ قاتل داخل ملفات إضافة (حتى في استدعاءاتها اللاحقة) يعطّلها تلقائياً */
function pluginsShutdownGuard()
{
	$e = error_get_last();
	if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
		return;
	}
	$base = realpath(pluginsDir());
	$file = realpath((string) $e['file']) ?: (string) $e['file'];
	$slug = '';
	if ($base && strpos($file, $base . DIRECTORY_SEPARATOR) === 0) {
		$slug = strtok(substr($file, strlen($base) + 1), DIRECTORY_SEPARATOR);
	} elseif ($GLOBALS['ojuba_plugin_current'] !== '') {
		$slug = $GLOBALS['ojuba_plugin_current'];
	}
	if ($slug !== '' && pluginIsActive($slug)) {
		pluginFail($slug, $e['message'] . ' (' . basename($file) . ':' . $e['line'] . ')');
	}
}

/** تضمين ملف من إضافة داخل try (ملفات install/uninstall وغيرها) */
function pluginIncludeFile($slug, $file)
{
	$path = pluginsDir() . $slug . '/' . $file;
	if (!is_file($path)) {
		return ['ok' => true];
	}
	$prev = $GLOBALS['ojuba_plugin_current'];
	$GLOBALS['ojuba_plugin_current'] = $slug;
	try {
		(function ($__file) {
			global $site, $con, $lang, $language;
			include $__file;
		})($path);
		return ['ok' => true];
	} catch (\Throwable $e) {
		return ['ok' => false, 'error' => $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'];
	} finally {
		$GLOBALS['ojuba_plugin_current'] = $prev;
	}
}

/** تحميل إضافة واحدة (مرة واحدة لكل طلب) */
function pluginLoad($slug)
{
	if (isset($GLOBALS['ojuba_plugins_loaded'][$slug])) {
		return ['ok' => true];
	}
	$p = pluginRead($slug);
	if (!$p || !is_file($p['main_path'])) {
		return ['ok' => false, 'error' => 'ملفات الإضافة غير موجودة'];
	}
	if (($why = pluginIncompatibleReason($p)) !== '') {
		return ['ok' => false, 'error' => $why];
	}
	static $loading = [];
	if (isset($loading[$slug])) {
		return ['ok' => false, 'error' => 'اعتماد دائري بين الإضافات'];
	}
	$loading[$slug] = true;
	foreach ($p['depends'] as $d) {
		if ($d === $slug) {
			continue;
		}
		if (!pluginIsActive($d)) {
			unset($loading[$slug]);
			return ['ok' => false, 'error' => pluginDependsReason($p)];
		}
		$rd = pluginLoad($d);
		if (!$rd['ok']) {
			unset($loading[$slug]);
			return ['ok' => false, 'error' => 'تعذّر تشغيل الإضافة المطلوبة «' . $d . '»: ' . $rd['error']];
		}
	}
	unset($loading[$slug]);
	$GLOBALS['ojuba_plugins_loaded'][$slug] = $p;
	$r = pluginIncludeFile($slug, $p['main']);
	if (!$r['ok']) {
		unset($GLOBALS['ojuba_plugins_loaded'][$slug]);
	}
	return $r;
}

/** تحميل كل الإضافات المفعّلة — يُستدعى مرة واحدة من نهاية includes/functions.php */
function ojubaLoadPlugins()
{
	static $done = false;
	if ($done || (defined('OJUBA_NO_PLUGINS') && OJUBA_NO_PLUGINS)) {
		return;
	}
	$done = true;
	$active = pluginsActive();
	if (!$active) {
		return;
	}
	register_shutdown_function('pluginsShutdownGuard');
	foreach ($active as $slug) {
		$r = pluginLoad($slug);
		if (!$r['ok']) {
			pluginFail($slug, $r['error']);
		}
	}
	do_action('ojuba_plugins_loaded');
}

/* ============================== التفعيل والتعطيل والحذف ============================== */

function pluginActivate($slug)
{
	$p = pluginRead($slug);
	if (!$p) {
		return ['ok' => false, 'error' => 'الإضافة غير موجودة'];
	}
	if (($why = pluginIncompatibleReason($p)) !== '') {
		return ['ok' => false, 'error' => $why];
	}
	if (($why = pluginDependsReason($p)) !== '') {
		return ['ok' => false, 'error' => $why, 'depends' => pluginMissingDepends($p)];
	}
	$r = pluginLoad($slug);
	if (!$r['ok']) {
		return ['ok' => false, 'error' => 'تعذّر تشغيل الإضافة: ' . $r['error']];
	}
	$r = pluginIncludeFile($slug, 'install.php');
	if (!$r['ok']) {
		return ['ok' => false, 'error' => 'فشل ملف التثبيت install.php: ' . $r['error']];
	}
	pluginsSetActive(array_merge(pluginsActive(), [$slug]));
	saveSetting('plugin_error_' . $slug, '');
	saveSetting('plugin_version_' . $slug, $p['version']);
	do_action('ojuba_plugin_activated', $slug);
	logAction('plugin_activate', 'تفعيل إضافة: ' . $slug . ' ' . $p['version']);
	return ['ok' => true];
}

function pluginDeactivate($slug)
{
	if (!pluginIsActive($slug)) {
		return ['ok' => true];
	}
	$also = [];
	foreach (pluginActiveDependents($slug) as $dep) {
		$r = pluginDeactivate($dep);
		$also[] = $dep;
		foreach (($r['also'] ?? []) as $x) {
			$also[] = $x;
		}
	}
	do_action('ojuba_plugin_deactivated', $slug);
	pluginsSetActive(array_diff(pluginsActive(), [$slug]));
	logAction('plugin_deactivate', 'تعطيل إضافة: ' . $slug . ($also ? ' (ومعها: ' . implode(', ', $also) . ')' : ''));
	return ['ok' => true, 'also' => array_values(array_unique($also))];
}

/** حذف إضافة معطّلة: يشغّل uninstall.php ثم يحذف ملفاتها وإعداداتها plugin_{slug}_* */
function pluginDelete($slug)
{
	global $con;
	$p = pluginRead($slug);
	if (!$p) {
		return ['ok' => false, 'error' => 'الإضافة غير موجودة'];
	}
	if (pluginIsActive($slug)) {
		return ['ok' => false, 'error' => 'عطّل الإضافة أولاً قبل حذفها'];
	}
	$r = pluginIncludeFile($slug, 'uninstall.php');
	themeRrmdir($p['dir']);
	try {
		$like = 'plugin\\_' . str_replace(['-', '_'], ['\\-', '\\_'], $slug) . '\\_%';
		$con->prepare("DELETE FROM settings WHERE name LIKE ? OR name IN (?, ?)")->execute([$like, 'plugin_error_' . $slug, 'plugin_version_' . $slug]);
	} catch (\Throwable $e) {
	}
	logAction('plugin_delete', 'حذف إضافة: ' . $slug);
	return ['ok' => true, 'warning' => $r['ok'] ? '' : 'تعذّر تشغيل uninstall.php: ' . $r['error']];
}

/* ============================== فحص أرشيف الإضافة ============================== */

/**
 * يفحص ZIP لإضافة ويستخرجه لمجلد مؤقت محمي.
 * @return array ['ok', 'error', 'staging', 'root', 'slug', 'json', 'warnings']
 */
function pluginZipStage($zipPath, $forceSlug = '')
{
	$fail = function ($m, $dir = null) {
		if ($dir) {
			themeRrmdir($dir);
		}
		return ['ok' => false, 'error' => $m];
	};
	$allowedExt = ['php', 'json', 'js', 'mjs', 'css', 'map', 'twig', 'html', 'htm', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'avif',
		'woff', 'woff2', 'ttf', 'otf', 'eot', 'txt', 'md', 'sql', 'csv', 'xml', 'po', 'mo', 'pot'];
	$maxFiles = 3000;
	$maxTotal = 60 * 1024 * 1024;
	if (!class_exists('ZipArchive')) {
		return $fail('السيرفر لا يدعم معالجة ملفات zip (إضافة ZipArchive غير مفعّلة)');
	}
	$tmpRoot = themeTmpDir('plugin_import');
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
	if ($count <= 0 || $count > $maxFiles) {
		$zip->close();
		return $fail($count <= 0 ? 'الأرشيف فارغ' : 'عدد الملفات داخل الأرشيف كبير جداً');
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
			continue;
		}
		if ($base[0] === '.' || in_array($base, ['web.config', 'php.ini'], true)) {
			$zip->close();
			return $fail('غير مسموح بملفات مخفية أو ملفات إعداد خادم داخل الإضافة: ' . basename($name));
		}
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		if (!in_array($ext, $allowedExt, true)) {
			$zip->close();
			return $fail('نوع ملف غير مسموح به داخل الإضافة: ' . $name);
		}
		$total += $stat['size'];
		if ($total > $maxTotal) {
			$zip->close();
			return $fail('حجم الإضافة بعد فك الضغط أكبر من 60 ميجابايت');
		}
		$first = strstr($name, '/', true);
		$rootDirs[($first !== false && $first !== '') ? $first : '#ROOT#'] = true;
	}
	$wrapped = (count($rootDirs) === 1 && !isset($rootDirs['#ROOT#']));
	$staging = $tmpRoot . bin2hex(random_bytes(16));
	if (!@mkdir($staging, 0755, true) || !$zip->extractTo($staging)) {
		$zip->close();
		return $fail('فشل استخراج ملفات الأرشيف', $staging);
	}
	$zip->close();
	themeRrmdir($staging . '/__MACOSX');
	$root = $wrapped ? $staging . '/' . array_key_first($rootDirs) : $staging;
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
		if (strtolower(pathinfo($fn, PATHINFO_EXTENSION)) === 'php') {
			$head = (string) @file_get_contents($file->getPathname(), false, null, 0, 2048);
			if (strpos($head, 'OJUBA_BOOT') === false) {
				return $fail('كل ملف PHP داخل الإضافة يجب أن يبدأ بالسطر: defined(\'OJUBA_BOOT\') || exit; — الملف المخالف: ' . substr($real, strlen($realStaging) + 1), $staging);
			}
		}
	}
	if (!is_file($root . '/plugin.json')) {
		return $fail('لا يوجد ملف plugin.json في جذر الإضافة', $staging);
	}
	$json = json_decode((string) file_get_contents($root . '/plugin.json'), true);
	if (!is_array($json)) {
		return $fail('ملف plugin.json غير صالح (JSON غير سليم)', $staging);
	}
	$slug = (string) ($json['slug'] ?? '');
	if (!pluginSlugValid($slug)) {
		return $fail('المعرّف "slug" في plugin.json مطلوب: أحرف إنجليزية صغيرة وأرقام وشرطة (2–60 حرفاً)', $staging);
	}
	if ($forceSlug !== '' && $slug !== $forceSlug) {
		return $fail('معرّف الإضافة داخل الملف (' . $slug . ') لا يطابق المعرّف المتوقع (' . $forceSlug . ')', $staging);
	}
	$main = basename((string) ($json['main'] ?? 'plugin.php'));
	if (!is_file($root . '/' . $main) || strtolower(pathinfo($main, PATHINFO_EXTENSION)) !== 'php') {
		return $fail('الملف الرئيسي للإضافة (' . $main . ') غير موجود', $staging);
	}
	$warnings = [];
	if (empty($json['version'])) {
		$warnings[] = 'لا يوجد "version" في plugin.json — استُخدم 1.0.0.';
	}
	if (empty($json['name'])) {
		$warnings[] = 'لا يوجد "name" في plugin.json — سيظهر المعرّف بدل الاسم.';
	}
	return ['ok' => true, 'error' => '', 'staging' => $staging, 'root' => rtrim($root, '/'), 'slug' => $slug, 'json' => $json, 'warnings' => $warnings];
}

/** نسخة ZIP احتياطية من إضافة قبل استبدالها (backups/plugins/) */
function pluginBackup($slug)
{
	$dir = pluginsDir() . $slug;
	if (!is_dir($dir) || !class_exists('ZipArchive')) {
		return '';
	}
	$bdir = getpath() . 'backups/plugins/';
	if (!is_dir($bdir)) {
		@mkdir($bdir, 0755, true);
	}
	themeDenyHtaccess(getpath() . 'backups/');
	$p = pluginRead($slug);
	$file = $bdir . $slug . '-' . ($p['version'] ?? 'x') . '-' . date('Ymd-His') . '.zip';
	$zip = new ZipArchive();
	if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		return '';
	}
	$real = realpath($dir);
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
		if ($f->isFile()) {
			$zip->addFile($f->getPathname(), $slug . '/' . substr($f->getPathname(), strlen($real) + 1));
		}
	}
	$zip->close();
	return basename($file);
}

/** نقل الإضافة المفحوصة إلى plugins/{slug} (تحديث: نسخة احتياطية ثم استبدال، وتبقى مفعّلة مع تشغيل install.php) */
function pluginInstallFromStage($root, $staging, $slug, $storeMeta = null)
{
	pluginsEnsureDir();
	$target = pluginsDir() . $slug;
	$was = is_dir($target);
	$wasActive = pluginIsActive($slug);
	$backup = $was ? pluginBackup($slug) : '';
	if ($storeMeta !== null) {
		@file_put_contents($root . '/store.json', json_encode($storeMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
	}
	if ($was) {
		themeRrmdir($target);
	}
	if (!@rename($root, $target)) {
		themeRrmdir($staging);
		return ['ok' => false, 'error' => 'تعذّر نقل ملفات الإضافة إلى مجلد plugins (تحقق من صلاحيات الكتابة)'];
	}
	themeRrmdir($staging);
	if (function_exists('opcache_reset')) {
		@opcache_reset();
	}
	$warning = '';
	if ($wasActive) {
		$p = pluginRead($slug);
		$r = pluginIncludeFile($slug, 'install.php');
		if ($r['ok']) {
			saveSetting('plugin_version_' . $slug, $p['version'] ?? '');
		} else {
			$warning = 'تعذّر تشغيل install.php بعد التحديث: ' . $r['error'];
		}
	}
	return ['ok' => true, 'updated' => $was, 'backup' => $backup, 'warning' => $warning];
}

/* ============================== واجهة المطوّرين ============================== */

/** رابط ملف داخل الإضافة (للأصول: css/js/صور) */
function plugin_url($slug, $path = '')
{
	global $site;
	return rtrim($site['site_url'], '/') . '/plugins/' . rawurlencode($slug) . '/' . ltrim($path, '/');
}

/** المسار الكامل على القرص لملف داخل الإضافة */
function plugin_path($slug, $path = '')
{
	return pluginsDir() . $slug . '/' . ltrim($path, '/');
}

/** إعداد خاص بإضافة (يُخزَّن بجدول settings باسم plugin_{slug}_{key}) */
function plugin_option($slug, $key, $default = null)
{
	global $site;
	$k = 'plugin_' . $slug . '_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key);
	if (!isset($site[$k]) || $site[$k] === '') {
		return $default;
	}
	$d = json_decode((string) $site[$k], true);
	return json_last_error() === JSON_ERROR_NONE ? $d : $site[$k];
}

/** حفظ إعداد خاص بإضافة (أي قيمة: نص، رقم، مصفوفة، منطقية) */
function plugin_update_option($slug, $key, $value)
{
	global $site;
	$k = 'plugin_' . $slug . '_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key);
	$v = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	saveSetting($k, $v);
	$site[$k] = $v;
}

/**
 * صفحة إدارة لإضافة داخل لوحة التحكم: abma/plugin/{slug}/{page}
 * $args: title, icon (mdi-*), callback (يطبع HTML الصفحة), role ('owner' افتراضياً أو 'editor'), menu (true)
 */
function ojuba_add_admin_page($slug, $page, array $args)
{
	if (!pluginSlugValid($slug) || !preg_match('/^[a-z0-9-]{1,40}$/', (string) $page) || !is_callable($args['callback'] ?? null)) {
		return;
	}
	$GLOBALS['ojuba_plugin_pages'][$slug . '/' . $page] = [
		'slug' => $slug, 'page' => $page,
		'title' => (string) ($args['title'] ?? $page),
		'icon' => preg_match('/^mdi-[a-z0-9-]+$/', (string) ($args['icon'] ?? '')) ? $args['icon'] : 'mdi-puzzle-outline',
		'callback' => $args['callback'],
		'role' => ($args['role'] ?? 'owner') === 'editor' ? 'editor' : 'owner',
		'menu' => !isset($args['menu']) || $args['menu'],
	];
}

/**
 * صفحة عامة للإضافة على الموقع: /p/{slug}/{path}
 * callback($path, $params) يعيد: نصاً (HTML داخل قالب الموقع)، أو مصفوفة ['title' => ..., 'html' => ..., 'standalone' => bool]
 */
function ojuba_add_route($slug, $path, callable $callback)
{
	if (pluginSlugValid($slug)) {
		$GLOBALS['ojuba_plugin_routes'][$slug][trim((string) $path, '/')] = $callback;
	}
}

/**
 * نقطة API للإضافة: api/plugin?plugin={slug}&action={action} (عامة)
 * أو abma/api/plugin?plugin=..&action=.. ($args['admin'] = true: تتطلب تسجيل الدخول + CSRF)
 * callback($input) يعيد مصفوفة تُرسل JSON.
 */
function ojuba_add_api($slug, $action, callable $callback, array $args = [])
{
	if (pluginSlugValid($slug) && preg_match('/^[a-z0-9_-]{1,40}$/', (string) $action)) {
		$GLOBALS['ojuba_plugin_apis'][$slug][$action] = ['callback' => $callback, 'admin' => !empty($args['admin']), 'role' => ($args['role'] ?? 'owner') === 'editor' ? 'editor' : 'owner', 'methods' => $args['methods'] ?? ['GET', 'POST']];
	}
}

/** Twig: {{ hook('name') }} — يجمع ما تضيفه الإضافات بـ add_filter('ojuba_hook_name', ...) */
function twigHookFunction($name, ...$args)
{
	$name = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $name));
	if ($name === '' || !function_exists('apply_filters')) {
		return '';
	}
	return (string) apply_filters('ojuba_hook_' . $name, '', ...$args);
}

/** يحقن ما تضيفه الإضافات في <head> وقبل </body> لصفحات الموقع العامة */
function pluginsInjectHtml($html)
{
	if (!is_string($html) || !function_exists('apply_filters')) {
		return $html;
	}
	if (has_filter('ojuba_head') && stripos($html, '</head>') !== false) {
		$add = (string) apply_filters('ojuba_head', '');
		if ($add !== '') {
			$html = preg_replace('/<\/head>/i', str_replace(['\\', '$'], ['\\\\', '\\$'], $add) . '</head>', $html, 1);
		}
	}
	if (has_filter('ojuba_footer') && stripos($html, '</body>') !== false) {
		$add = (string) apply_filters('ojuba_footer', '');
		if ($add !== '') {
			$pos = strripos($html, '</body>');
			$html = substr($html, 0, $pos) . $add . substr($html, $pos);
		}
	}
	return $html;
}

/** تصنيفات الإضافات (تُعرض في متجر الإضافات) */
/**
 * تصنيفات الإضافات (6) — [عربي, إنجليزي, أيقونة mdi]. المفاتيح القديمة تُحوَّل بـpluginCategoryKey().
 * نسخة مطابقة في includes/store-server.php (storeCategoryDefs) لخادم المتجر — أبقِهما متطابقتين.
 */
function pluginCategoryDefs()
{
	return [
		'content' => ['المحتوى والنشر', 'Content & publishing', 'mdi-text-box-multiple-outline'],
		'marketing' => ['التسويق والظهور', 'Marketing & visibility', 'mdi-bullhorn-outline'],
		'forms' => ['النماذج والتواصل', 'Forms & engagement', 'mdi-message-text-outline'],
		'ecommerce' => ['التجارة الإلكترونية', 'E-commerce', 'mdi-cart-outline'],
		'business' => ['الأعضاء والتعليم والأعمال', 'Members, courses & business', 'mdi-briefcase-outline'],
		'security' => ['الأمان والنسخ الاحتياطي', 'Security & backups', 'mdi-shield-check-outline'],
		'tools' => ['الأدوات والانتقال', 'Tools & migration', 'mdi-wrench-outline'],
	];
}

/** التصنيفات الفرعية: [تصنيف => [مفتاح => [عربي، إنجليزي]]] — مطابقة لتصنيفات متجر الإضافات */
function pluginSubcategoryDefs()
{
	return [
		'ecommerce' => ['store' => ['المتجر الأساسي', 'Store core'], 'payments' => ['بوابات الدفع', 'Payment gateways'], 'bnpl' => ['الدفع بالتقسيط', 'Buy now, pay later'],
			'shipping' => ['الشحن والتوصيل', 'Shipping & delivery'], 'invoicing' => ['الفوترة الإلكترونية', 'E-invoicing'], 'messaging' => ['التواصل مع العملاء', 'Customer messaging']],
		'content' => ['publishing' => ['النشر والكتّاب', 'Publishing & authors'], 'navigation' => ['القوائم والتنقّل', 'Menus & navigation'], 'widgets' => ['أدوات للزوار', 'Visitor widgets']],
		'marketing' => ['analytics' => ['الإحصاءات والتتبّع', 'Analytics & tracking'], 'seo' => ['الروابط والظهور', 'Links & SEO'], 'promotion' => ['الترويج والنشر', 'Promotion & sharing']],
		'forms' => ['booking' => ['الحجوزات والمواعيد', 'Bookings'], 'chat' => ['التواصل والمحادثة', 'Chat & contact']],
		'business' => ['members' => ['الأعضاء والعضويات', 'Members'], 'education' => ['التعليم والدورات', 'Education'], 'restaurants' => ['المطاعم والمقاهي', 'Restaurants']],
		'security' => ['protection' => ['حماية الدخول', 'Login protection'], 'backup' => ['النسخ الاحتياطي', 'Backups'], 'privacy' => ['الخصوصية', 'Privacy']],
		'tools' => ['migration' => ['الانتقال من منصات أخرى', 'Migration'], 'performance' => ['السرعة والأداء', 'Performance']],
	];
}

/** مفتاح تصنيف فرعي صالح لتصنيفه أو '' */
function pluginSubcategoryKey($cat, $sub)
{
	$d = pluginSubcategoryDefs();
	return isset($d[$cat][(string) $sub]) ? (string) $sub : '';
}

/** يحوّل أي مفتاح تصنيف (قديم أو جديد) إلى أحد التصنيفات الحالية */
function pluginCategoryKey($key)
{
	$key = (string) $key;
	if (isset(pluginCategoryDefs()[$key])) {
		return $key;
	}
	$legacy = ['seo' => 'marketing', 'analytics' => 'marketing', 'design' => 'content',
		'integrations' => 'tools', 'other' => 'tools'];
	return $legacy[$key] ?? 'tools';
}

function pluginCategories()
{
	$out = [];
	foreach (pluginCategoryDefs() as $k => $v) {
		$out[$k] = $v[0];
	}
	return $out;
}

/* ============================== جهة كل موقع: «متجر الإضافات» ============================== */

function pluginMarketUrl()
{
	return rtrim(PLUGIN_STORE_DEFAULT_URL, '/') . '/';
}

function pluginMarketPublicKey()
{
	return trim(PLUGIN_STORE_PUBLIC_KEY);
}

function pluginMarketCacheFile()
{
	return getpath() . 'abma/tmp/plugin_market/catalog-' . md5(pluginMarketUrl() . pluginMarketPublicKey()) . '.json';
}

/** الفهرس بعد التحقق من التوقيع (ذاكرة مؤقتة 6 ساعات، و30 ثانية عند force) */
function pluginMarketCatalog($force = false)
{
	$pub = pluginMarketPublicKey();
	if ($pub === '') {
		return ['ok' => false, 'error' => 'المفتاح العام لمتجر الإضافات غير موجود بالسكربت — حدّث أُعجوبة لآخر إصدار.', 'code' => 'no_key'];
	}
	themeTmpDir('plugin_market');
	$cacheFile = pluginMarketCacheFile();
	$raw = null;
	if (is_file($cacheFile) && filemtime($cacheFile) > time() - ($force ? 30 : 6 * 3600)) {
		$raw = @file_get_contents($cacheFile);
	}
	$fresh = false;
	if (!$raw) {
		$r = themeMarketFetch(pluginMarketUrl() . 'api/v1/plugins.php', 4 * 1024 * 1024, 15);
		if ($r['body'] === null) {
			if (!is_file($cacheFile)) {
				return ['ok' => false, 'error' => 'تعذّر الاتصال بمتجر الإضافات: ' . $r['error']];
			}
			$raw = @file_get_contents($cacheFile);
		} else {
			$raw = $r['body'];
			$fresh = true;
		}
	}
	$env = json_decode((string) $raw, true);
	if (!is_array($env) || empty($env['payload']) || empty($env['signature'])) {
		return ['ok' => false, 'error' => 'استجابة متجر الإضافات غير صالحة'];
	}
	$ok = function_exists('openssl_verify') ? @openssl_verify($env['payload'], (string) base64_decode($env['signature'], true), $pub, OPENSSL_ALGO_SHA256) : -1;
	if ($ok !== 1) {
		return ['ok' => false, 'error' => $ok === -1 ? 'السيرفر لا يدعم التحقق من التوقيع (إضافة OpenSSL غير مفعّلة)' : 'توقيع فهرس متجر الإضافات غير صحيح — لن يُعرض أو يُثبَّت شيء منه.'];
	}
	$cat = json_decode($env['payload'], true);
	if (!is_array($cat) || !isset($cat['plugins']) || !is_array($cat['plugins'])) {
		return ['ok' => false, 'error' => 'محتوى فهرس متجر الإضافات غير صالح'];
	}
	if ($fresh) {
		@file_put_contents($cacheFile, $raw);
	}
	return ['ok' => true, 'catalog' => $cat, 'cached_at' => @filemtime($cacheFile) ?: time()];
}

/** تثبيت/تحديث إضافة من المتجر: تنزيل ← مطابقة SHA-256 الموقّعة ← فحص ← تثبيت */
function pluginMarketInstall($slug)
{
	if (!pluginSlugValid($slug)) {
		return ['ok' => false, 'error' => 'معرّف غير صالح'];
	}
	$cat = pluginMarketCatalog(true);
	if (!$cat['ok']) {
		return ['ok' => false, 'error' => $cat['error']];
	}
	$p = null;
	foreach ($cat['catalog']['plugins'] as $x) {
		if (($x['slug'] ?? '') === $slug) {
			$p = $x;
			break;
		}
	}
	if (!$p) {
		return ['ok' => false, 'error' => 'الإضافة غير موجودة في المتجر'];
	}
	if (($why = pluginIncompatibleReason(['requires' => $p['min_script'] ?? '', 'requires_php' => $p['min_php'] ?? ''])) !== '') {
		return ['ok' => false, 'error' => $why];
	}
	if (!preg_match('/^[a-f0-9]{64}$/', (string) ($p['sha256'] ?? ''))) {
		return ['ok' => false, 'error' => 'بصمة الإضافة في الفهرس غير صالحة'];
	}
	$prep = marketPrepareDownload('plugins', $p);
	if (!$prep['ok']) {
		return ['ok' => false, 'error' => $prep['error'], 'code' => $prep['code'] ?? ''];
	}
	$dl = themeMarketFetch($prep['url'], 25 * 1024 * 1024, 60);
	if ($dl['body'] === null) {
		return ['ok' => false, 'error' => 'تعذّر تنزيل الإضافة: ' . $dl['error']];
	}
	if (!hash_equals($p['sha256'], hash('sha256', $dl['body']))) {
		return ['ok' => false, 'error' => 'بصمة الملف المنزَّل لا تطابق الفهرس الموقّع — أُلغي التثبيت حمايةً لموقعك.'];
	}
	$tmp = themeTmpDir('plugin_market') . 'dl-' . bin2hex(random_bytes(6)) . '.zip';
	file_put_contents($tmp, $dl['body']);
	$st = pluginZipStage($tmp, $slug);
	@unlink($tmp);
	if (!$st['ok']) {
		return ['ok' => false, 'error' => $st['error']];
	}
	$res = pluginInstallFromStage($st['root'], $st['staging'], $slug, [
		'source' => pluginMarketUrl(), 'slug' => $slug, 'version' => (string) $p['version'], 'sha256' => $p['sha256'], 'installed_at' => date('c'),
	]);
	if (!$res['ok']) {
		return $res;
	}
	logAction($res['updated'] ? 'plugin_store_update' : 'plugin_store_install', ($res['updated'] ? 'تحديث إضافة من المتجر: ' : 'تثبيت إضافة من المتجر: ') . $slug . ' ' . $p['version']);
	return ['ok' => true, 'slug' => $slug, 'version' => (string) $p['version'], 'updated' => $res['updated'], 'backup' => $res['backup'], 'warning' => $res['warning'], 'warnings' => $st['warnings']];
}

/** الإضافات المثبّتة التي لها إصدار أحدث في آخر فهرس مخزَّن (بلا اتصال شبكة) */
function pluginMarketUpdatesCached()
{
	if (pluginMarketPublicKey() === '' || !is_file(pluginMarketCacheFile())) {
		return [];
	}
	$env = json_decode((string) @file_get_contents(pluginMarketCacheFile()), true);
	$cat = is_array($env) ? json_decode((string) ($env['payload'] ?? ''), true) : null;
	$out = [];
	foreach ((is_array($cat) ? ($cat['plugins'] ?? []) : []) as $p) {
		$s = (string) ($p['slug'] ?? '');
		if (pluginSlugValid($s) && ($i = pluginRead($s)) && version_compare((string) $p['version'], $i['version'], '>')) {
			$out[$s] = (string) $p['version'];
		}
	}
	return $out;
}
