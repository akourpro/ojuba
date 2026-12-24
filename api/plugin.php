<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * نقاط API العامة للإضافات: api/plugin?plugin={slug}&action={action}
 * تسجّلها الإضافة بـ ojuba_add_api($slug, $action, $callback). الدالة تستقبل مدخلات الطلب وتعيد مصفوفة (JSON).
 * النقاط الإدارية (admin => true) تُطلب من abma/api/plugin بدلاً من هنا.
 */
header('Content-Type: application/json; charset=utf-8');
$slug = preg_replace('/[^a-z0-9-]/', '', (string) ($_REQUEST['plugin'] ?? ''));
$action = preg_replace('/[^a-z0-9_-]/', '', (string) ($_REQUEST['action'] ?? ''));
$api = $GLOBALS['ojuba_plugin_apis'][$slug][$action] ?? null;
if (!$api || !empty($api['admin']) || !pluginIsActive($slug)) {
  http_response_code(404);
  echo json_encode(['status' => false, 'message' => 'Not found']);
  exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', (array) $api['methods'], true)) {
  http_response_code(405);
  echo json_encode(['status' => false, 'message' => 'Method not allowed']);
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
  error_log('[Plugins] خطأ في API الإضافة ' . $slug . ': ' . $e->getMessage());
  http_response_code(500);
  $res = ['status' => false, 'message' => 'Server error'];
}
echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
