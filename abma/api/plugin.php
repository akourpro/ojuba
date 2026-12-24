<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * نقاط API الإدارية للإضافات (ojuba_add_api(..., ['admin' => true])): abma/api/plugin?plugin={slug}&action={action}
 * تتطلب تسجيل الدخول + ترويسة _csrf (طلبات $.ajax بلوحة التحكم تضيفها تلقائياً) — والمالك فقط ما لم تُسجَّل بـ role => editor.
 */
header('Content-Type: application/json; charset=utf-8');
if (!login_check_admin()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
$slug = preg_replace('/[^a-z0-9-]/', '', (string) ($_REQUEST['plugin'] ?? ''));
$action = preg_replace('/[^a-z0-9_-]/', '', (string) ($_REQUEST['action'] ?? ''));
$api = $GLOBALS['ojuba_plugin_apis'][$slug][$action] ?? null;
if (!$api || empty($api['admin']) || !pluginIsActive($slug)) {
  http_response_code(404);
  echo json_encode(['status' => false, 'message' => 'غير موجود']);
  exit;
}
if ($api['role'] !== 'editor' && !isOwner()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'هذا الإجراء لمالك الموقع فقط']);
  exit;
}
$input = $_REQUEST;
$raw = file_get_contents('php://input');
if ($raw !== '' && ($j = json_decode($raw, true)) && is_array($j)) {
  $input = array_merge($input, $j);
}
try {
  $res = call_user_func($api['callback'], $input);
} catch (\Throwable $e) {
  error_log('[Plugins] خطأ في API الإدارية للإضافة ' . $slug . ': ' . $e->getMessage());
  http_response_code(500);
  $res = ['status' => false, 'message' => 'خطأ في الخادم: ' . $e->getMessage()];
}
echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
