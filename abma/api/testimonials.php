<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (function_exists('adminApiGuard')) adminApiGuard('testimonials'); // صلاحيات المحرّر
if (!login_check_admin()) {
  http_response_code(403);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
header('Content-Type: application/json; charset=utf-8');

$raw = file_get_contents('php://input');
$data  = json_decode($raw, true);

if (isset($data['action']) and !empty($data['action'])) {
  $action = safer($data['action'] ?? '');

  if ($action === 'delete') {
    $csrf->verify('ajax');
    $id = numer($data['id'] ?? 0);
    dbSelect("testimonials", "id, image", "WHERE id=? LIMIT 1", [$id]);
    if ($countrows === 1) {
      $row = $rows[0];
      if (!empty($row['image']) and file_exists('../../files/testimonials/' . $row['image'])) {
        unlink('../../files/testimonials/' . $row['image']);
      }
      dbDelete("testimonials", "WHERE id=? LIMIT 1", [$id]);
      echo json_encode(['status' => true, 'message' => 'تم الحذف']);
      exit;
    }
    echo json_encode(['status' => false, 'message' => 'العنصر غير موجود']);
    exit;
  }
} else {
  echo json_encode(['status' => false, 'message' => 'طلب غير صالح']);
  exit;
}
