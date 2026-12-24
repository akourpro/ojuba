<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// استقبال إرسال نماذج «باني النماذج» من الموقع العام (multipart/form-data عبر js/ojuba-forms.js)
include_once 'includes/config.php';
include_once 'includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => false]);
    exit;
}
if (!moduleEnabled('forms') || !formsTableExists()) {
    http_response_code(404);
    echo json_encode(['status' => false, 'message' => formsUiText('invalid', ($_POST['_lang'] ?? '') === 'en' ? 'en' : 'ar')]);
    exit;
}

try {
    $res = formsHandleSubmit();
} catch (\Throwable $e) {
    error_log('[forms] ' . $e->getMessage());
    $res = ['status' => false, 'message' => formsUiText('error', ($_POST['_lang'] ?? '') === 'en' ? 'en' : 'ar')];
}
echo json_encode($res, JSON_UNESCAPED_UNICODE);
