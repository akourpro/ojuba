<?php

/**
 * AUTO LOAD WITH HEADER (لوحة التحكم)
 */
/*
 * بوتستراب صريح — لا يعتمد على auto_prepend_file/include_path من .htaccess أو .user.ini
 * (كلاهما غير مضمون عبر الاستضافات وكان سبب أخطاء 500). كل ملف دخول يبدأ بسطر
 * `defined('OJUBA_BOOT') || require_once .../<هذا الملف>;` فيعمل الموقع على أي سيرفر.
 */
if (defined('OJUBA_BOOT')) {
	return;
}
define('OJUBA_BOOT', 'admin');
$__ojubaRoot = dirname(__DIR__);
set_include_path($__ojubaRoot . PATH_SEPARATOR . get_include_path());
if (!is_file($__ojubaRoot . '/includes/config.php')) {
	// موقع لم يُثبَّت بعد: توجيه لمعالج التثبيت بدل خطأ قاتل
	$__docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
	$__siteRoot = rtrim(str_replace('\\', '/', $__ojubaRoot), '/');
	$__basePath = ($__docRoot !== '' && strpos($__siteRoot, $__docRoot) === 0) ? substr($__siteRoot, strlen($__docRoot)) : '';
	header('Location: ' . $__basePath . '/install/');
	exit;
}

require_once $__ojubaRoot . '/includes/config.php';
require_once $__ojubaRoot . '/includes/functions.php';
ojubaDecodeEncodedPost();

// login
sec_session_start("OJUBA-abma");
if (!login_check_admin()) {
    echo "<meta http-equiv='Refresh' content='0 url=" . safer($site["site_url"]) . "abma/auth/login'>";
    exit;
}

// لغة واجهة لوحة التحكم (عربي/English) — ?oj_lang= يبدّلها ويحفظها للحساب
if (function_exists('adminI18nStart')) {
	adminLangHandleSwitch((int) ($_SESSION['user_id'] ?? 0));
	adminI18nStart();
}

require_once $__ojubaRoot . '/includes/csrf.php';
$csrf = new CSRF_Protect("_csrf", "OJUBA-abma");

// صلاحيات المحرّر: منع فتح الأقسام غير المسموحة (المالك غير متأثر)
if (function_exists('adminPermsEnsure')) {
	adminPermsEnsure();
	adminGuardPage();
}

// إكمال آخر تحديث للسكربت (ترحيلات + تنظيف) في طلب جديد بكود الإصدار الجديد
if (isOwner()) {
	require_once $__ojubaRoot . '/includes/updater.php';
	updaterFinalizeIfNeeded();
	if (function_exists('contentTrashAutoPurge')) contentTrashAutoPurge(); // حذف ما مضى عليه 30 يوماً في السلة (مرة يومياً)
}

// الفوتر بدل auto_append_file: يُطبع بعد انتهاء الصفحة (مرة واحدة)
register_shutdown_function(function () use ($__ojubaRoot) {
    global $site, $csrf;
    require_once $__ojubaRoot . '/abma/footer.php';
});

require_once $__ojubaRoot . '/abma/header.php';
