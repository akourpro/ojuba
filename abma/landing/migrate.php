<?php
if (!defined('OJUBA_BOOT') && function_exists('gsite')) { return; } // مُضمَّن من مُحدِّث إصدار قديم: يُكمل لاحقاً عبر updaterFinalizeIfNeeded()
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<?php
/**
 * ترحيل وحدة «صفحات الهبوط» (landing) — آمن لإعادة التشغيل، ومسجَّل في updaterRunCoreMigrations().
 * الجداول تُنشأ أيضاً تلقائياً عند فتح أي صفحة من صفحات الوحدة (landingEnsureTables()).
 */
try {
  landingEnsureTables();
  $ok = true;
  $msg = 'تم تجهيز جداول صفحات الهبوط بنجاح';
} catch (\Throwable $e) {
  $ok = false;
  $msg = 'خطأ: ' . $e->getMessage();
}
?>
<title>ترحيل صفحات الهبوط</title>
<div class="card"><div class="card-body">
  <div class="alert alert-<?php echo $ok ? 'success' : 'danger' ?> mb-3"><?php echo htmlspecialchars($msg) ?></div>
  <a href="landing" class="btn btn-primary">الذهاب لصفحات الهبوط</a>
</div></div>
