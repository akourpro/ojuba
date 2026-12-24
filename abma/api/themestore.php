<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/** سجل القوالب (جهة المتجر) — owner فقط، POST JSON + CSRF ajax: delete */
header('Content-Type: application/json; charset=utf-8');
if (!isOwner()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
storeEnsureTables();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
global $con;

if ($action === 'delete') {
  $id = (int) ($in['id'] ?? 0);
  $q = $con->prepare("SELECT * FROM store_themes WHERE id = ?");
  $q->execute([$id]);
  $r = $q->fetch(PDO::FETCH_ASSOC);
  if (!$r) {
    echo json_encode(['status' => false, 'message' => 'القالب غير موجود']);
    exit;
  }
  if ($r['zip_file']) {
    @unlink(getpath() . 'files/themestore/zips/' . basename($r['zip_file']));
  }
  if ($r['screenshot']) {
    @unlink(getpath() . 'files/themestore/shots/' . basename($r['screenshot']));
  }
  $con->prepare("DELETE FROM store_themes WHERE id = ?")->execute([$id]);
  logAction('themestore_delete', 'حذف قالب من السجل: ' . $r['slug']);
  echo json_encode(['status' => true, 'message' => 'تم حذف القالب من السجل']);
  exit;
}
if ($action === 'set_home') {
  $on = !empty($in['on']) ? '1' : '0';
  saveSetting('themestore_home', $on);
  logAction('themestore_home', $on === '1' ? 'معرض القوالب أصبح الصفحة الرئيسية' : 'إلغاء معرض القوالب كصفحة رئيسية');
  echo json_encode(['status' => true, 'message' => $on === '1' ? 'أصبح معرض القوالب الصفحة الرئيسية للموقع' : 'عادت رئيسية القالب كالمعتاد']);
  exit;
}
echo json_encode(['status' => false, 'message' => 'طلب غير صالح']);
