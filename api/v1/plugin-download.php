<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__, 2) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/** تنزيل ملف ZIP لإضافة منشورة في سجل الإضافات (يُحتسب في عدّاد التنزيلات) — ?slug= */
include_once dirname(__DIR__, 2) . '/includes/config.php';
include_once dirname(__DIR__, 2) . '/includes/functions.php';
global $con;
$slug = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['slug'] ?? ''));
if (!moduleEnabled('pluginstore') || $slug === '') {
  http_response_code(404);
  exit('Not found');
}
pluginStoreEnsureTables();
$q = $con->prepare("SELECT id, slug, version, zip_file FROM store_plugins WHERE slug = ? AND status = 'active' LIMIT 1");
$q->execute([$slug]);
$r = $q->fetch(PDO::FETCH_ASSOC);
$file = $r && $r['zip_file'] ? getpath() . 'files/pluginstore/zips/' . basename($r['zip_file']) : '';
if (!$file || !is_file($file)) {
  http_response_code(404);
  exit('Not found');
}
$con->prepare("UPDATE store_plugins SET downloads = downloads + 1 WHERE id = ?")->execute([$r['id']]);
while (ob_get_level()) {
  ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Length: ' . filesize($file));
header('Content-Disposition: attachment; filename="' . $r['slug'] . '-' . preg_replace('/[^0-9a-zA-Z.-]/', '', $r['version']) . '.zip"');
header('X-Content-Type-Options: nosniff');
readfile($file);
exit;
