<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * باني النماذج — إجراءات لوحة التحكم (owner فقط):
 *  POST JSON: delete_form | delete_entry | entry_status   (CSRF ajax)
 *  GET:       ?action=export&id=   تصدير الردود CSV بترميز UTF-8 مع BOM (يفتح بالعربية في Excel)
 */
if (!isOwner()) {
  http_response_code(403);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
if (!formsTableExists()) {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'شغّل ترحيل النماذج أولاً']);
  exit;
}

/* ---------- تصدير CSV ---------- */
if (($_GET['action'] ?? '') === 'export') {
  $id = (int) numer($_GET['id'] ?? 0);
  dbSelect('forms', '*', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    http_response_code(404);
    exit('Not found');
  }
  $form = formDecodeRow($rows[0]);
  global $con;
  $stmt = $con->prepare('SELECT * FROM form_entries WHERE form_id = ? ORDER BY id ASC');
  $stmt->execute([$id]);

  $cols = [];
  foreach ($form['fields'] as $f) {
    if (!in_array($f['type'], ['heading', 'step'], true)) {
      $cols[$f['key']] = $f['label'] !== '' ? $f['label'] : $f['label_en'];
    }
  }
  $statusLabels = ['new' => 'جديد', 'read' => 'مقروء', 'done' => 'تمت المعالجة'];
  $fileUrl = $site['site_url'] . 'files/forms/';
  // يمنع حقن الصيغ في Excel (= + - @ في بداية الخلية)
  $cell = function ($v) {
    $v = (string) $v;
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
  };

  $name = $form['slug'] . '-entries-' . date('Y-m-d') . '.csv';
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . $name . '"');
  header('X-Content-Type-Options: nosniff');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, array_merge(['#', 'التاريخ', 'الحالة'], array_values($cols), ['اللغة', 'الصفحة']));
  while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $d = json_decode((string) $e['data'], true) ?: [];
    $row = [$e['id'], $e['date'], $statusLabels[$e['status']] ?? $e['status']];
    foreach ($cols as $k => $label) {
      $v = $d[$k]['value'] ?? '';
      if (!empty($d[$k]['file'])) {
        $v = $fileUrl . $d[$k]['file'];
      }
      $row[] = $cell($v);
    }
    $row[] = $e['lang'];
    $row[] = $cell($e['page_url']);
    fputcsv($out, $row);
  }
  fclose($out);
  logAction('form_export', 'تصدير ردود نموذج: ' . $form['name']);
  exit;
}

header('Content-Type: application/json; charset=utf-8');
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($data['action'] ?? '');
$csrf->verify('ajax');

$deleteFiles = function ($json) {
  $d = json_decode((string) $json, true) ?: [];
  foreach ($d as $v) {
    if (!empty($v['file']) && preg_match('/^[a-f0-9]{24}\.[a-z0-9]{2,5}$/', $v['file'])) {
      $p = getpath() . 'files/forms/' . $v['file'];
      if (is_file($p)) {
        @unlink($p);
      }
    }
  }
};

if ($action === 'delete_form') {
  $id = (int) numer($data['id'] ?? 0);
  dbSelect('forms', 'id, name', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    echo json_encode(['status' => false, 'message' => 'النموذج غير موجود']);
    exit;
  }
  $name = $rows[0]['name'];
  global $con;
  $st = $con->prepare('SELECT data FROM form_entries WHERE form_id = ?');
  $st->execute([$id]);
  while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $deleteFiles($r['data']);
  }
  dbDelete('form_entries', 'WHERE form_id = ?', [$id]);
  dbDelete('forms', 'WHERE id = ? LIMIT 1', [$id]);
  logAction('form_delete', 'حذف نموذج: ' . $name);
  echo json_encode(['status' => true, 'message' => 'تم حذف النموذج']);
  exit;
}

if ($action === 'delete_entry') {
  $id = (int) numer($data['id'] ?? 0);
  dbSelect('form_entries', 'id, data', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    echo json_encode(['status' => false, 'message' => 'الرد غير موجود']);
    exit;
  }
  $deleteFiles($rows[0]['data']);
  dbDelete('form_entries', 'WHERE id = ? LIMIT 1', [$id]);
  echo json_encode(['status' => true, 'message' => 'تم حذف الرد']);
  exit;
}

if ($action === 'entry_status') {
  $id = (int) numer($data['id'] ?? 0);
  $status = in_array($data['status'] ?? '', ['new', 'read', 'done'], true) ? $data['status'] : 'read';
  dbUpdate('form_entries', 'status = ?', [$status, $id], 'WHERE id = ? LIMIT 1');
  echo json_encode(['status' => true, 'message' => 'تم التحديث']);
  exit;
}

echo json_encode(['status' => false, 'message' => 'طلب غير صالح']);
