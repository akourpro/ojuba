<?php

/**
 * AUTO LOAD WITHOUT HEADER (نقاط api/** العامة)
 */
/*
 * بوتستراب صريح — لا يعتمد على auto_prepend_file/include_path من .htaccess أو .user.ini
 * (كلاهما غير مضمون عبر الاستضافات وكان سبب أخطاء 500). كل ملف دخول يبدأ بسطر
 * `defined('OJUBA_BOOT') || require_once .../<هذا الملف>;` فيعمل الموقع على أي سيرفر.
 */
if (defined('OJUBA_BOOT')) {
	return;
}
define('OJUBA_BOOT', 'api');
$__ojubaRoot = __DIR__;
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
require_once $__ojubaRoot . '/includes/csrf.php';
$csrf = new CSRF_Protect('_csrf', "Ojuba-auth");
require_once $__ojubaRoot . '/twigload.php';

if (login_check()) {
    guser();
}
