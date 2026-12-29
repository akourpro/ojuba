<?php

/**
 * AUTO LOAD WITH HEADER (الموقع العام)
 */
/*
 * بوتستراب صريح — لا يعتمد على auto_prepend_file/include_path من .htaccess أو .user.ini
 * (كلاهما غير مضمون عبر الاستضافات وكان سبب أخطاء 500). كل ملف دخول يبدأ بسطر
 * `defined('OJUBA_BOOT') || require_once .../<هذا الملف>;` فيعمل الموقع على أي سيرفر.
 */
if (defined('OJUBA_BOOT')) {
	return;
}
define('OJUBA_BOOT', 'site');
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

// وضع "الصيانة" أثناء تحديث السكربت: ملف علامة .maintenance بجذر الموقع
// (يُنشئه/يُزيله updaterApplyUpdate() تلقائياً بـ includes/updater.php أثناء
// نسخ ملفات الإصدار الجديد فعلياً). يخص الموقع العام فقط — لوحة التحكم
// (abma/*) تستخدم سلسلة auto_prepend_file منفصلة تماماً (abma/autoload.php)
// فتبقى تعمل دائماً حتى يتابع صاحب الموقع تقدّم التحديث. نقاط api/*.php
// العامة مستثناة أيضاً (JSON، ليست صفحات زوار، وبعضها جزء من آلية التحديث
// نفسها مثل api/update-check.php) — لا تلمس هذا الاستثناء بأي كود مستقبلي.
$maintenanceFlag = getpath() . '.maintenance';
// علامة صيانة أقدم من 20 دقيقة تعني تحديثاً انقطع قبل أن يُزيلها — تُحذف تلقائياً
if (is_file($maintenanceFlag) && (time() - (int) @filemtime($maintenanceFlag)) > 1200) {
	@unlink($maintenanceFlag);
}
$isApiRequest = strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false;
if (is_file($maintenanceFlag) && !$isApiRequest) {
	http_response_code(503);
	header('Retry-After: 120');
	header('Content-Type: text/html; charset=utf-8');
	$maintenanceMessage = trim((string) @file_get_contents($maintenanceFlag));
	if ($maintenanceMessage === '') {
		$maintenanceMessage = 'الموقع قيد الصيانة حالياً، سنعود قريباً.';
	}
	echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>الموقع قيد الصيانة</title><style>body{font-family:-apple-system,Segoe UI,Tahoma,Arial,sans-serif;background:#f6f5fb;color:#1b1730;text-align:center;padding:100px 20px;margin:0}.box{max-width:520px;margin:0 auto}h1{font-size:26px;margin-bottom:12px}p{color:#5c5876;font-size:16px;line-height:1.8}.icon{font-size:44px;margin-bottom:18px}</style></head><body><div class="box"><div class="icon">🛠️</div><h1>الموقع قيد الصيانة حالياً</h1><p>' . htmlspecialchars($maintenanceMessage, ENT_QUOTES, 'UTF-8') . '</p></div></body></html>';
	exit;
}

// وضع معاينة القوالب: يبدّل $site['theme'] مؤقتاً (owner فقط) قبل تحميل Twig
// إن كانت المعاينة مفعّلة بجلسة لوحة التحكم — انظر previewModeInit() بـ functions.php
previewModeInit();
if (function_exists('themeEnforceRequirements')) {
	themeEnforceRequirements();
}

require_once $__ojubaRoot . '/includes/csrf.php';
$csrf = new CSRF_Protect('_csrf', "OJUBA-abma");



// Load the Twig functions
require_once $__ojubaRoot . '/twigload.php';
