<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner(); ?>
<?php
/** ترحيل وحدة «سجل الإضافات» (pluginstore) — آمن لإعادة التشغيل، ومسجَّل في updaterRunCoreMigrations() */
try {
  pluginStoreEnsureTables();
  $ok = true;
  $msg = 'تم تجهيز جدول سجل الإضافات بنجاح';
} catch (\Throwable $e) {
  $ok = false;
  $msg = 'خطأ: ' . $e->getMessage();
}
?>
<title>ترحيل سجل الإضافات</title>
<div class="card"><div class="card-body">
  <div class="alert alert-<?php echo $ok ? 'success' : 'danger' ?> mb-3"><?php echo htmlspecialchars($msg) ?></div>
  <a href="pluginstore" class="btn btn-primary">الذهاب لسجل الإضافات</a>
</div></div>
