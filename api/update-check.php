<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * نقطة عامة (بدون تسجيل دخول، GET فقط) تُشغِّل الفحص الدوري التلقائي لوجود
 * إصدار جديد من السكربت على GitHub — تُستدعى كـ"نبضة" خفيفة (fetch بلا
 * انتظار) من abma/footer.php في كل مرة يتصفّح فيها صاحب الموقع (owner) لوحة
 * التحكم، بنفس فلسفة api/feeds-cron.php بالضبط.
 *
 * هذه النقطة لا تُطبّق أي تحديث فعلياً — قراءة فقط (فحص GitHub API + تخزين
 * النتيجة كإعدادات settings)، لذلك لا حاجة لتوكن سري كما بـfeeds-cron (لا
 * يوجد خطر إغراق طرف ثالث بطلبات، فقط استهلاك حصة GitHub API الخاصة بهذا
 * الموقع نفسه — وهي محمية أصلاً بحد المعدل الداخلي بـupdaterCheckForUpdate()).
 */
include_once dirname(__DIR__) . '/includes/config.php';
include_once dirname(__DIR__) . '/includes/functions.php';
require_once 'includes/updater.php';

header('Content-Type: application/json; charset=utf-8');

$result = updaterCheckForUpdate(false);

// قناة "التحديثات الأمنية/التصحيحية" (اختيارية، settings.update_auto_apply_patches)
// — إن كانت مفعّلة والإصدار الجديد رفع Patch فقط (نفس major.minor)، يُطبَّق
// تلقائياً دون انتظار ضغطة "تحديث الآن" اليدوية. راجع updaterIsPatchOnlyBump()
// بـ includes/updater.php لتفسير هذا القرار بالتفصيل.
if (($site['update_auto_apply_patches'] ?? '0') === '1') {
	$info = updaterAvailableInfo();
	// محاولة تلقائية واحدة لكل إصدار هدف كل 12 ساعة، ولا شيء إن كان تحديث يدوي يعمل الآن —
	// حتى لا يتكرر التحديث (ونسخته الاحتياطية) مع كل نبضة إن لم يغيّر الإصدار رقم VERSION.
	$autoKey = (string) ($info['latest'] ?? '');
	$lastTry = explode('|', (string) ($site['update_auto_last_try'] ?? ''));
	$recent = ($lastTry[0] ?? '') === $autoKey && (time() - (int) ($lastTry[1] ?? 0)) < 43200;
	$applyLock = getpath() . 'abma/tmp/updates/apply.lock';
	$busy = is_file($applyLock) && (time() - (int) @filemtime($applyLock)) < 900;
	if ($info['available'] && !$recent && !$busy && updaterIsPatchOnlyBump($info['current'], $info['latest'])) {
		saveSetting('update_auto_last_try', $autoKey . '|' . time());
		if (!is_dir(dirname($applyLock))) {
			@mkdir(dirname($applyLock), 0755, true);
		}
		@file_put_contents($applyLock, (string) time());
		try {
			updaterApplyUpdate();
		} finally {
			@unlink($applyLock);
		}
	}
}

// نسخ احتياطية دورية تلقائية (اختيارية، settings.scheduled_backup_enabled) —
// محمية داخلياً بحد معدّل خاص بها، فآمنة للاستدعاء بكل نبضة.
updaterMaybeRunScheduledBackup();

// سجل القوالب والإضافات المثبّتة لدى المتجرين — فقط بموافقة صاحب الموقع، ومرة يومياً أو عند تغيّر القائمة.
if (function_exists('marketReportMaybe')) {
	marketReportMaybe();
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
