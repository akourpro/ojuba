<?php
if (!defined('OJUBA_BOOT') && function_exists('gsite')) { return; } // مُضمَّن من مُحدِّث إصدار قديم: يُكمل لاحقاً عبر updaterFinalizeIfNeeded()
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<?php
/**
 * ترحيل قاعدة بيانات معرض الأعمال لدعم حقل "الأيقونة" (icon) — نفس حقل
 * الأيقونة الموجود بجدول services: نص حر يُستخدم بالقوالب إمّا كاسم أيقونة أو
 * ككود لون hex (مثل #704cf7) — قالب "واجهة العرض" (templates/showcase) يقرأه
 * كلون للعمل في العارض والدليل وصفحة العمل.
 *
 * آمن لإعادة التشغيل — يتجاهل خطأ "العمود موجود مسبقاً" بصمت، نفس اصطلاح
 * abma/blogs/migrate.php. مسجَّل أيضاً بمصفوفة $migrateFiles داخل
 * updaterRunCoreMigrations() (includes/updater.php) ليعمل تلقائياً بعد أي
 * تحديث مستقبلي للسكربت. تحقّق من وجود العمود عبر portfolioIconColumnExists()
 * قبل أي قراءة/كتابة له.
 */
global $con;

$results = [];
$alterQueries = [
  "ALTER TABLE `portfolio` ADD COLUMN `icon` varchar(100) DEFAULT NULL AFTER `url`" => 'تم تجهيز حقل "الأيقونة / اللون" لمعرض الأعمال بنجاح',
  // معرض لقطات الشاشة: مصفوفة JSON بأسماء ملفات داخل files/portfolio/ — راجع portfolioGalleryList()
  "ALTER TABLE `portfolio` ADD COLUMN `gallery` text DEFAULT NULL AFTER `image`" => 'تم تجهيز حقل "لقطات الشاشة" لمعرض الأعمال بنجاح',
  "ALTER TABLE `portfolio` ADD COLUMN `gallery_en` text DEFAULT NULL AFTER `gallery`" => 'تم تجهيز حقل "لقطات الشاشة (إنجليزي)" لمعرض الأعمال بنجاح',
];
foreach ($alterQueries as $aq => $successText) {
  try {
    $con->exec($aq);
    $results[] = ['ok' => true, 'text' => $successText];
  } catch (Exception $e) {
    if (stripos($e->getMessage(), 'duplicate column') === false) {
      $results[] = ['ok' => false, 'text' => 'خطأ: ' . $e->getMessage()];
    } else {
      $results[] = ['ok' => true, 'text' => 'الخاصية مجهّزة مسبقاً'];
    }
  }
}
?>
<title>ترحيل قاعدة بيانات معرض الأعمال</title>
<h4 class="py-3 mb-3">ترحيل قاعدة بيانات معرض الأعمال</h4>

<div class="card">
  <div class="card-body">
    <ul class="mb-3">
      <?php foreach ($results as $r): ?>
        <li class="<?php echo $r['ok'] ? 'text-success' : 'text-danger' ?>"><?php echo htmlspecialchars($r['text'], ENT_QUOTES, 'UTF-8') ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="portfolio" class="btn btn-primary">الذهاب لمعرض الأعمال</a>
  </div>
</div>
