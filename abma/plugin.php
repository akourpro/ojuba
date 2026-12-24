<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/** صفحة إدارة مسجّلة من إضافة (ojuba_add_admin_page): abma/plugin/{slug}/{page} */
$__key = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['p'] ?? '')) . '/' . preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['page'] ?? ''));
$__pg = $GLOBALS['ojuba_plugin_pages'][$__key] ?? null;
if (!$__pg || !pluginIsActive($__pg['slug'])) {
  sweet("error", "غير موجودة", "هذه الصفحة غير موجودة أو أن الإضافة معطّلة", "plugins");
  exit;
}
if ($__pg['role'] !== 'editor') {
  requireOwner();
}
echo '<title>' . htmlspecialchars($__pg['title'], ENT_QUOTES, 'UTF-8') . '</title>';
echo '<h4 class="py-3 mb-3"><span class="text-muted fw-light">الإضافات /</span> ' . htmlspecialchars($__pg['title'], ENT_QUOTES, 'UTF-8') . '</h4>';
try {
  call_user_func($__pg['callback']);
} catch (\Throwable $e) {
  error_log('[Plugins] خطأ في صفحة إدارة ' . $__key . ': ' . $e->getMessage());
  echo '<div class="alert alert-danger">حدث خطأ في صفحة الإضافة: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
}
