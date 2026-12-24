<?php
if (!defined('OJUBA_BOOT') && function_exists('gsite')) { return; } // مُضمَّن من مُحدِّث إصدار قديم: يُكمل لاحقاً عبر updaterFinalizeIfNeeded()
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<?php
/**
 * ترحيل قاعدة بيانات وحدة «باني النماذج» (forms) — آمن لإعادة التشغيل
 * (CREATE TABLE IF NOT EXISTS)، ومسجَّل في updaterRunCoreMigrations() (includes/updater.php)
 * فيُهيَّأ تلقائياً بعد أي تحديث للسكربت.
 *
 * forms.fields   : JSON — مصفوفة حقول [{key,type,label,label_en,placeholder,placeholder_en,help,help_en,required,width,options:[{ar,en}]}]
 * forms.settings : JSON — {submit,submit_en,success,success_en,redirect,notify,notify_wa,autoreply,autoreply_subject,autoreply_body,list_id}
 * form_entries.data : JSON — {key: {label, value}} بنص عادي (يُرمَّز عند العرض فقط)
 */
global $con;

$queries = [
  'forms' => "CREATE TABLE IF NOT EXISTS `forms` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `name` varchar(190) NOT NULL,
    `name_en` varchar(190) DEFAULT NULL,
    `slug` varchar(120) NOT NULL,
    `intro` text DEFAULT NULL,
    `intro_en` text DEFAULT NULL,
    `fields` mediumtext DEFAULT NULL,
    `settings` text DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `date` datetime DEFAULT NULL,
    `updated` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `slug` (`slug`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
  'form_entries' => "CREATE TABLE IF NOT EXISTS `form_entries` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `form_id` int(11) NOT NULL,
    `data` mediumtext DEFAULT NULL,
    `email` varchar(190) DEFAULT NULL,
    `lang` varchar(5) DEFAULT NULL,
    `page_url` varchar(500) DEFAULT NULL,
    `ip` varchar(45) DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'new',
    `date` datetime DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `form_status` (`form_id`,`status`),
    KEY `ip_date` (`ip`,`date`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
];

$results = [];
foreach ($queries as $table => $q) {
  try {
    $con->exec($q);
    $results[] = ['ok' => true, 'text' => "تم تجهيز جدول {$table} بنجاح"];
  } catch (Exception $e) {
    $results[] = ['ok' => false, 'text' => 'خطأ: ' . $e->getMessage()];
  }
}

// مجلد مرفقات النماذج + منع تنفيذ أي سكربت داخله
$dir = getpath() . 'files/forms';
if (!is_dir($dir)) {
  @mkdir($dir, 0755, true);
}
if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
  @file_put_contents($dir . '/.htaccess', "# مرفقات باني النماذج — منع تنفيذ أي سكربت\n<FilesMatch \"\\.(php|php3|php4|php5|php7|php8|phtml|phar|pl|py|cgi|sh|asp|aspx|jsp|html?|svg)$\">\n    Require all denied\n</FilesMatch>\nOptions -Indexes\n");
}
?>
<title>ترحيل قاعدة بيانات النماذج</title>
<h4 class="py-3 mb-3">ترحيل قاعدة بيانات النماذج</h4>

<div class="card">
  <div class="card-body">
    <ul class="mb-3">
      <?php foreach ($results as $r): ?>
        <li class="<?php echo $r['ok'] ? 'text-success' : 'text-danger' ?>"><?php echo htmlspecialchars($r['text'], ENT_QUOTES, 'UTF-8') ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="forms" class="btn btn-primary">الذهاب للنماذج</a>
  </div>
</div>
