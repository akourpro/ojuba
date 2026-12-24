<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner(); ?>
<?php
/** ترحيل وحدة «سجل القوالب» (themestore) — آمن لإعادة التشغيل، ومسجَّل في updaterRunCoreMigrations() */
try {
  storeEnsureTables();
  $ok = true;
  $msg = 'تم تجهيز جدول سجل القوالب بنجاح';
} catch (\Throwable $e) {
  $ok = false;
  $msg = 'خطأ: ' . $e->getMessage();
}
?>
<title>ترحيل سجل القوالب</title>
<div class="card"><div class="card-body">
  <div class="alert alert-<?php echo $ok ? 'success' : 'danger' ?> mb-3"><?php echo htmlspecialchars($msg) ?></div>
  <a href="themestore" class="btn btn-primary">الذهاب لسجل القوالب</a>
</div></div>
