<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/** سجل الإضافات (جهة المتجر) — owner فقط، POST JSON + CSRF ajax: delete */
header('Content-Type: application/json; charset=utf-8');
if (!isOwner()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
pluginStoreEnsureTables();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
global $con;

if ($action === 'delete') {
  $id = (int) ($in['id'] ?? 0);
  $q = $con->prepare("SELECT * FROM store_plugins WHERE id = ?");
  $q->execute([$id]);
  $r = $q->fetch(PDO::FETCH_ASSOC);
  if (!$r) {
    echo json_encode(['status' => false, 'message' => 'الإضافة غير موجودة']);
    exit;
  }
  if ($r['zip_file']) {
    @unlink(getpath() . 'files/pluginstore/zips/' . basename($r['zip_file']));
  }
  if ($r['icon']) {
    @unlink(getpath() . 'files/pluginstore/icons/' . basename($r['icon']));
  }
  $con->prepare("DELETE FROM store_plugins WHERE id = ?")->execute([$id]);
  logAction('pluginstore_delete', 'حذف إضافة من السجل: ' . $r['slug']);
  echo json_encode(['status' => true, 'message' => 'تم حذف الإضافة من السجل']);
  exit;
}
if ($action === 'set_home') {
  $on = !empty($in['on']) ? '1' : '0';
  saveSetting('pluginstore_home', $on);
  logAction('pluginstore_home', $on === '1' ? 'معرض الإضافات أصبح الصفحة الرئيسية' : 'إلغاء معرض الإضافات كصفحة رئيسية');
  echo json_encode(['status' => true, 'message' => $on === '1' ? 'أصبح معرض الإضافات الصفحة الرئيسية للموقع' : 'عادت رئيسية القالب كالمعتاد']);
  exit;
}
echo json_encode(['status' => false, 'message' => 'طلب غير صالح']);
