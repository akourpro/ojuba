<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__, 2) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * فهرس متجر الإضافات الموقّع (جهة المتجر — يعمل فقط إن كانت وحدة pluginstore مفعّلة)
 * {"payload": "<JSON>", "signature": "<base64 RSA-SHA256>", "alg": "RSA-SHA256"}
 * المواقع تتحقق من التوقيع على نص payload حرفياً قبل استخدامه (includes/plugins.php → pluginMarketCatalog()).
 */
include_once dirname(__DIR__, 2) . '/includes/config.php';
include_once dirname(__DIR__, 2) . '/includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=300');
if (!moduleEnabled('pluginstore')) {
  http_response_code(404);
  echo json_encode(['status' => false, 'message' => 'متجر الإضافات غير مفعّل بهذا الموقع']);
  exit;
}
$r = pluginStoreCatalogResponse();
if ($r['signature'] === '') {
  http_response_code(503);
  echo json_encode(['status' => false, 'message' => 'تعذّر توقيع الفهرس (OpenSSL)']);
  exit;
}
echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
