<?php
if (!defined('OJUBA_BOOT') && function_exists('gsite')) { return; } // مُضمَّن من مُحدِّث إصدار قديم: يُكمل لاحقاً عبر updaterFinalizeIfNeeded()
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<?php
/**
 * ترحيل جدول الصفحات إلى utf8mb4 — التركيبات القديمة أنشأت جدول pages بترميز latin1 فكان حفظ أي حرف عربي
 * أو رمز مثل «—» في name_en/description_en يفشل. يُحوَّل الجدول فقط إن وُجد عمود نصي بترميز غير utf8mb4،
 * فلا يتكرر ALTER في كل تحديث. مسجَّل بـ updaterRunCoreMigrations().
 */
global $con;

$results = [];
try {
  $st = $con->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pages' AND CHARACTER_SET_NAME IS NOT NULL AND CHARACTER_SET_NAME <> 'utf8mb4'");
  $bad = (int) $st->fetchColumn();
  if ($bad > 0) {
    $con->exec("ALTER TABLE `pages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $results[] = ['ok' => true, 'text' => 'تم تحويل جدول الصفحات إلى ترميز utf8mb4 بنجاح'];
  } else {
    $results[] = ['ok' => true, 'text' => 'جدول الصفحات يستخدم ترميز utf8mb4 مسبقاً'];
  }
} catch (Exception $e) {
  $results[] = ['ok' => false, 'text' => 'خطأ: ' . $e->getMessage()];
}
?>
<title>ترحيل جدول الصفحات</title>
<h4 class="py-3 mb-3">ترحيل جدول الصفحات</h4>

<div class="card">
  <div class="card-body">
    <ul class="mb-3">
      <?php foreach ($results as $r): ?>
        <li class="<?php echo $r['ok'] ? 'text-success' : 'text-danger' ?>"><?php echo htmlspecialchars($r['text'], ENT_QUOTES, 'UTF-8') ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="pages" class="btn btn-primary">الذهاب للصفحات</a>
  </div>
</div>
