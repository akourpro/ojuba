<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (function_exists('adminApiGuard')) adminApiGuard('inbox'); // صلاحيات المحرّر
/**
 * صندوق الوارد الموحّد — كل الإجراءات (POST JSON + CSRF ajax، لأي حساب مسجَّل الدخول):
 * list | get | status | delete | reply | assign | note_add | note_delete | reply_save | reply_delete
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!login_check_admin()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'سجّل دخولك أولاً']);
  exit;
}
require_once getpath() . 'includes/inbox.php';
$csrf->verify('ajax');
inboxEnsureTables();
$me = (int) (currentAdmin()['id'] ?? 0);

$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
global $con;
$formsOn = inboxFormsReady();
$names = inboxFormNames();
$out = function ($arr) {
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
};
$parseKey = function ($key) {
  if (!preg_match('/^([cf])-(\d+)$/', (string) $key, $m)) {
    return [null, 0];
  }
  return [$m[1], (int) $m[2]];
};

/* ---------- القائمة ---------- */
if ($action === 'list') {
  $box = (string) ($in['box'] ?? 'all');
  $status = in_array($in['status'] ?? '', ['open', 'new', 'done', 'all'], true) ? $in['status'] : 'open';
  $q = trim(mb_substr((string) ($in['q'] ?? ''), 0, 100, 'UTF-8'));
  $page = max(1, (int) ($in['page'] ?? 1));
  $per = 40;

  $mine = $box === 'mine';
  $wantC = ($box === 'all' || $box === 'contact' || $mine);
  $formId = preg_match('/^form:(\d+)$/', $box, $m) ? (int) $m[1] : 0;
  $wantF = $formsOn && ($box === 'all' || $formId > 0 || $mine);
  $mineSql = function ($p) { return "id IN (SELECT CAST(SUBSTRING(item_key, 3) AS UNSIGNED) FROM inbox_meta WHERE assigned_to = ? AND item_key LIKE '$p-%')"; };

  $parts = [];
  $binds = [];
  if ($wantC) {
    $w = [];
    if ($mine) { $w[] = $mineSql('c'); $binds[] = $me; }
    if ($status === 'open') $w[] = 'seen <> 2';
    if ($status === 'new') $w[] = 'seen = 0';
    if ($status === 'done') $w[] = 'seen = 2';
    if ($q !== '') {
      $w[] = '(CONCAT_WS(" ", first_name, last_name, email, phone, message) LIKE ?)';
      $binds[] = '%' . $q . '%';
    }
    $parts[] = "SELECT 'c' AS src, id, 0 AS form_id, CONCAT_WS(' ', first_name, last_name) AS nm, email, phone, message AS body,
      CASE seen WHEN 0 THEN 'new' WHEN 2 THEN 'done' ELSE 'read' END AS st, date FROM contact" . ($w ? ' WHERE ' . implode(' AND ', $w) : '');
  }
  if ($wantF) {
    $w = [];
    if ($mine) { $w[] = $mineSql('f'); $binds[] = $me; }
    if ($formId) { $w[] = 'form_id = ?'; $binds[] = $formId; }
    if ($status === 'open') $w[] = "status <> 'done'";
    if ($status === 'new') $w[] = "status = 'new'";
    if ($status === 'done') $w[] = "status = 'done'";
    if ($q !== '') { $w[] = 'data LIKE ?'; $binds[] = '%' . $q . '%'; }
    $parts[] = "SELECT 'f' AS src, id, form_id, '' AS nm, email, '' AS phone, data AS body, status AS st, date FROM form_entries" . ($w ? ' WHERE ' . implode(' AND ', $w) : '');
  }

  $items = [];
  $total = 0;
  if ($parts) {
    $union = implode(' UNION ALL ', array_map(function ($p) { return '(' . $p . ')'; }, $parts));
    $st = $con->prepare("SELECT COUNT(*) FROM ($union) t");
    $st->execute($binds);
    $total = (int) $st->fetchColumn();
    $st = $con->prepare("SELECT * FROM ($union) t ORDER BY date DESC, id DESC LIMIT " . (($page - 1) * $per) . ", $per");
    $st->execute($binds);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      if ($r['src'] === 'c') {
        $name = trim(unescapeSafe($r['nm'])) ?: unescapeSafe($r['email']);
        $preview = strip_tags(unescapeSafe($r['body']));
        $source = 'رسالة تواصل';
      } else {
        $s = inboxEntrySummary($r['body']);
        $name = $s['name'];
        $preview = $s['preview'];
        $source = $names[(int) $r['form_id']] ?? 'نموذج محذوف';
      }
      $items[] = [
        'key' => $r['src'] . '-' . $r['id'],
        'src' => $r['src'],
        'name' => $name,
        'preview' => mb_substr(preg_replace('/\s+/u', ' ', $preview), 0, 140, 'UTF-8'),
        'source' => $source,
        'status' => $r['st'],
        'date' => $r['date'],
        'ago' => ago($r['date']),
      ];
    }
  }

  $meta = inboxMetaFor(array_column($items, 'key'));
  $admins = inboxAdmins();
  foreach ($items as &$it) {
    $a = $meta[$it['key']]['assigned'] ?? 0;
    $it['assigned'] = $a;
    $it['assigned_name'] = $a ? ($a === $me ? 'أنت' : ($admins[$a] ?? '')) : '';
    $it['notes'] = $meta[$it['key']]['notes'] ?? 0;
  }
  unset($it);
  $counts = inboxCounts();
  $boxes = [['id' => 'all', 'label' => 'كل الرسائل', 'icon' => 'mdi-inbox-multiple-outline', 'new' => $counts['total']],
            ['id' => 'mine', 'label' => 'المُسندة إليّ', 'icon' => 'mdi-account-check-outline', 'new' => inboxMineCount($me)],
            ['id' => 'contact', 'label' => 'نموذج التواصل', 'icon' => 'mdi-email-outline', 'new' => $counts['contact']]];
  foreach ($names as $id => $n) {
    $boxes[] = ['id' => 'form:' . $id, 'label' => $n, 'icon' => 'mdi-form-select', 'new' => $counts['forms'][$id] ?? 0];
  }
  $out(['status' => true, 'items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'boxes' => $boxes, 'unread' => $counts['total']]);
}

/* ---------- رسالة واحدة ---------- */
$withExtras = function ($item) use ($con, $me) {
  $key = $item['key'];
  $st = $con->prepare('SELECT assigned_to FROM inbox_meta WHERE item_key = ? LIMIT 1');
  $st->execute([$key]);
  $item['assigned'] = (int) $st->fetchColumn();
  $admins = inboxAdmins();
  $st = $con->prepare('SELECT id, admin_id, note, date FROM inbox_notes WHERE item_key = ? ORDER BY id ASC');
  $st->execute([$key]);
  $item['notes'] = array_map(function ($n) use ($admins, $me) {
    return ['id' => (int) $n['id'], 'author' => (int) $n['admin_id'] === $me ? 'أنت' : ($admins[(int) $n['admin_id']] ?? 'حساب محذوف'),
      'mine' => (int) $n['admin_id'] === $me, 'note' => $n['note'], 'date' => $n['date'], 'ago' => ago($n['date'])];
  }, $st->fetchAll(PDO::FETCH_ASSOC));
  $list = [];
  foreach ($admins as $id => $n) $list[] = ['id' => $id, 'name' => $n . ($id === $me ? ' (أنت)' : '')];
  return ['status' => true, 'item' => $item, 'admins' => $list, 'replies' => $con->query('SELECT id, title, body FROM inbox_replies ORDER BY title ASC')->fetchAll(PDO::FETCH_ASSOC), 'unread' => inboxCounts()['total']];
};
$cleanKey = function ($key) use ($parseKey) {
  [$src, $id] = $parseKey($key);
  return $src ? $src . '-' . $id : '';
};
if ($action === 'get') {
  [$src, $id] = $parseKey($in['key'] ?? '');
  if ($src === 'c') {
    dbSelect('contact', '*', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows != 1) $out(['status' => false, 'message' => 'الرسالة غير موجودة']);
    $r = $rows[0];
    if ((int) $r['seen'] === 0) {
      dbUpdate('contact', 'seen = 1', [$id], 'WHERE id = ? LIMIT 1');
      $r['seen'] = 1;
    }
    $name = trim(unescapeSafe($r['first_name'] . ' ' . $r['last_name']));
    $email = unescapeSafe($r['email']);
    $phone = unescapeSafe($r['phone']);
    $fields = [
      ['label' => 'الاسم', 'type' => 'text', 'value' => $name],
      ['label' => 'البريد الإلكتروني', 'type' => 'email', 'value' => $email],
      ['label' => 'الجوال', 'type' => 'tel', 'value' => $phone],
      ['label' => 'الرسالة', 'type' => 'textarea', 'value' => strip_tags(unescapeSafe($r['message']))],
    ];
    $out($withExtras([
      'key' => 'c-' . $id, 'src' => 'c', 'source' => 'رسالة تواصل', 'name' => $name ?: $email, 'email' => $email, 'phone' => $phone,
      'status' => inboxContactStatus($r['seen']), 'date' => $r['date'], 'ago' => ago($r['date']), 'ip' => $r['ip'] ?? '', 'page' => '', 'lang' => '',
      'fields' => $fields, 'form_id' => 0,
    ]));
  }
  if ($src === 'f' && $formsOn) {
    dbSelect('form_entries', '*', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows != 1) $out(['status' => false, 'message' => 'الرد غير موجود']);
    $r = $rows[0];
    if ($r['status'] === 'new') {
      dbUpdate('form_entries', 'status = ?', ['read', $id], 'WHERE id = ? LIMIT 1');
      $r['status'] = 'read';
    }
    $s = inboxEntrySummary($r['data']);
    $fields = [];
    foreach ($s['data'] as $d) {
      $f = ['label' => $d['label'] ?? '', 'type' => $d['type'] ?? 'text', 'value' => (string) ($d['value'] ?? '')];
      if (!empty($d['file']) && preg_match('/^[a-f0-9]{24}\.[a-z0-9]{2,5}$/', $d['file'])) {
        $f['file'] = $site['site_url'] . 'files/forms/' . $d['file'];
      }
      $fields[] = $f;
    }
    $out($withExtras([
      'key' => 'f-' . $id, 'src' => 'f', 'source' => $names[(int) $r['form_id']] ?? 'نموذج محذوف', 'name' => $s['name'],
      'email' => $r['email'] ?: $s['email'], 'phone' => $s['phone'], 'status' => $r['status'], 'date' => $r['date'], 'ago' => ago($r['date']),
      'ip' => $r['ip'], 'page' => $r['page_url'], 'lang' => $r['lang'], 'fields' => $fields, 'form_id' => (int) $r['form_id'],
    ]));
  }
  $out(['status' => false, 'message' => 'طلب غير صالح']);
}

/* ---------- تغيير الحالة ---------- */
if ($action === 'status') {
  [$src, $id] = $parseKey($in['key'] ?? '');
  $status = in_array($in['status'] ?? '', ['new', 'read', 'done'], true) ? $in['status'] : 'read';
  if ($src === 'c') {
    dbUpdate('contact', 'seen = ?', [['new' => 0, 'read' => 1, 'done' => 2][$status], $id], 'WHERE id = ? LIMIT 1');
  } elseif ($src === 'f' && $formsOn) {
    dbUpdate('form_entries', 'status = ?', [$status, $id], 'WHERE id = ? LIMIT 1');
  } else {
    $out(['status' => false, 'message' => 'طلب غير صالح']);
  }
  $msg = ['new' => 'عُلّمت كغير مقروءة', 'read' => 'أُعيدت إلى الوارد', 'done' => 'نُقلت إلى «تمت المعالجة»'][$status];
  $out(['status' => true, 'message' => $msg, 'unread' => inboxCounts()['total']]);
}

/* ---------- الحذف ---------- */
if ($action === 'delete') {
  [$src, $id] = $parseKey($in['key'] ?? '');
  if ($src === 'c') {
    dbDelete('contact', 'WHERE id = ? LIMIT 1', [$id]);
    logAction('contact_delete', 'حذف رسالة تواصل #' . $id);
  } elseif ($src === 'f' && $formsOn) {
    dbSelect('form_entries', 'data', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows == 1) {
      foreach ((json_decode((string) $rows[0]['data'], true) ?: []) as $d) {
        if (!empty($d['file']) && preg_match('/^[a-f0-9]{24}\.[a-z0-9]{2,5}$/', $d['file'])) {
          @unlink(getpath() . 'files/forms/' . $d['file']);
        }
      }
      dbDelete('form_entries', 'WHERE id = ? LIMIT 1', [$id]);
    }
  } else {
    $out(['status' => false, 'message' => 'طلب غير صالح']);
  }
  $k = $src . '-' . $id;
  $con->prepare('DELETE FROM inbox_meta WHERE item_key = ?')->execute([$k]);
  $con->prepare('DELETE FROM inbox_notes WHERE item_key = ?')->execute([$k]);
  $out(['status' => true, 'message' => 'تم الحذف', 'unread' => inboxCounts()['total']]);
}

/* ---------- الرد بالبريد ---------- */
if ($action === 'reply') {
  [$src, $id] = $parseKey($in['key'] ?? '');
  $subject = trim(preg_replace('/[\r\n]+/', ' ', strip_tags((string) ($in['subject'] ?? ''))));
  $body = trim((string) ($in['message'] ?? ''));
  if ($subject === '' || $body === '') $out(['status' => false, 'message' => 'اكتب عنوان الرد ونصّه']);
  if (empty($site['smtp_host']) || empty($site['smtp_user']) || empty($site['smtp_pass'])) {
    $out(['status' => false, 'message' => 'إعدادات البريد (SMTP) غير مضبوطة بعد من صفحة الإعدادات']);
  }
  $email = '';
  $name = '';
  $original = '';
  if ($src === 'c') {
    dbSelect('contact', '*', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows == 1) {
      $email = unescapeSafe($rows[0]['email']);
      $name = trim(unescapeSafe($rows[0]['first_name'] . ' ' . $rows[0]['last_name']));
      $original = nl2br(htmlspecialchars(strip_tags(unescapeSafe($rows[0]['message'])), ENT_QUOTES, 'UTF-8'));
    }
  } elseif ($src === 'f' && $formsOn) {
    dbSelect('form_entries', '*', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows == 1) {
      $s = inboxEntrySummary($rows[0]['data']);
      $email = $rows[0]['email'] ?: $s['email'];
      $name = $s['name'];
      foreach ($s['data'] as $d) {
        if (($d['value'] ?? '') !== '') {
          $original .= '<b>' . htmlspecialchars($d['label'], ENT_QUOTES, 'UTF-8') . ':</b> ' . nl2br(htmlspecialchars($d['value'], ENT_QUOTES, 'UTF-8')) . '<br>';
        }
      }
    }
  }
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $out(['status' => false, 'message' => 'لا يوجد بريد إلكتروني صالح لهذا المرسل']);

  $html = '<div dir="auto" style="font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#111">'
    . '<p>' . ($name !== '' ? 'مرحباً ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '،' : 'مرحباً،') . '</p>'
    . '<div>' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</div>'
    . '<hr style="border:0;border-top:1px solid #eee;margin:22px 0">'
    . '<p style="color:#777;font-size:13px;margin:0 0 6px">رسالتك السابقة:</p>'
    . '<div style="color:#555;font-size:13px">' . $original . '</div></div>';
  try {
    mailer($email, $subject, $html);
  } catch (\Throwable $e) {
    $out(['status' => false, 'message' => 'تعذّر إرسال البريد: ' . $e->getMessage()]);
  }
  // الرد يعني المعالجة
  if ($src === 'c') dbUpdate('contact', 'seen = 2', [$id], 'WHERE id = ? LIMIT 1');
  else dbUpdate('form_entries', 'status = ?', ['done', $id], 'WHERE id = ? LIMIT 1');
  logAction('inbox_reply', 'رد بالبريد على ' . $email);
  $out(['status' => true, 'message' => 'أُرسل الرد إلى ' . $email, 'unread' => inboxCounts()['total']]);
}

/* ---------- الإسناد ---------- */
if ($action === 'assign') {
  $key = $cleanKey($in['key'] ?? '');
  $to = (int) ($in['admin_id'] ?? 0);
  if ($key === '' || ($to && !isset(inboxAdmins()[$to]))) $out(['status' => false, 'message' => 'طلب غير صالح']);
  if ($to) {
    $con->prepare('INSERT INTO inbox_meta (item_key, assigned_to, assigned_by, updated) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE assigned_to = VALUES(assigned_to), assigned_by = VALUES(assigned_by), updated = NOW()')->execute([$key, $to, $me]);
    logAction('inbox_assign', 'إسناد ' . $key . ' إلى ' . inboxAdmins()[$to]);
  } else {
    $con->prepare('DELETE FROM inbox_meta WHERE item_key = ?')->execute([$key]);
  }
  $out(['status' => true, 'message' => $to ? ('أُسندت إلى ' . ($to === $me ? 'نفسك' : inboxAdmins()[$to])) : 'أُلغي الإسناد', 'mine' => inboxMineCount($me)]);
}

/* ---------- الملاحظات الداخلية ---------- */
if ($action === 'note_add') {
  $key = $cleanKey($in['key'] ?? '');
  $note = trim(mb_substr(strip_tags((string) ($in['note'] ?? '')), 0, 3000, 'UTF-8'));
  if ($key === '' || $note === '') $out(['status' => false, 'message' => 'اكتب الملاحظة أولاً']);
  $con->prepare('INSERT INTO inbox_notes (item_key, admin_id, note, date) VALUES (?, ?, ?, ?)')->execute([$key, $me, $note, date('Y-m-d H:i:s')]);
  $out(['status' => true, 'message' => 'أُضيفت الملاحظة', 'note' => ['id' => (int) $con->lastInsertId(), 'author' => 'أنت', 'mine' => true, 'note' => $note, 'date' => date('Y-m-d H:i:s'), 'ago' => ago(date('Y-m-d H:i:s'))]]);
}
if ($action === 'note_delete') {
  $nid = (int) ($in['id'] ?? 0);
  $st = $con->prepare('SELECT admin_id FROM inbox_notes WHERE id = ?');
  $st->execute([$nid]);
  $author = $st->fetchColumn();
  if ($author === false) $out(['status' => false, 'message' => 'الملاحظة غير موجودة']);
  if ((int) $author !== $me && !isOwner()) $out(['status' => false, 'message' => 'يمكنك حذف ملاحظاتك فقط']);
  $con->prepare('DELETE FROM inbox_notes WHERE id = ?')->execute([$nid]);
  $out(['status' => true, 'message' => 'حُذفت الملاحظة']);
}

/* ---------- الردود الجاهزة ---------- */
if ($action === 'reply_save') {
  $title = trim(mb_substr(strip_tags((string) ($in['title'] ?? '')), 0, 190, 'UTF-8'));
  $body = trim(mb_substr(strip_tags((string) ($in['body'] ?? '')), 0, 6000, 'UTF-8'));
  if ($title === '' || $body === '') $out(['status' => false, 'message' => 'اكتب عنوان الرد الجاهز ونصّه']);
  $rid = (int) ($in['id'] ?? 0);
  if ($rid) $con->prepare('UPDATE inbox_replies SET title = ?, body = ? WHERE id = ?')->execute([$title, $body, $rid]);
  else { $con->prepare('INSERT INTO inbox_replies (title, body, admin_id, date) VALUES (?, ?, ?, ?)')->execute([$title, $body, $me, date('Y-m-d H:i:s')]); $rid = (int) $con->lastInsertId(); }
  $out(['status' => true, 'message' => 'حُفظ الرد الجاهز', 'replies' => $con->query('SELECT id, title, body FROM inbox_replies ORDER BY title ASC')->fetchAll(PDO::FETCH_ASSOC)]);
}
if ($action === 'reply_delete') {
  $con->prepare('DELETE FROM inbox_replies WHERE id = ?')->execute([(int) ($in['id'] ?? 0)]);
  $out(['status' => true, 'message' => 'حُذف الرد الجاهز', 'replies' => $con->query('SELECT id, title, body FROM inbox_replies ORDER BY title ASC')->fetchAll(PDO::FETCH_ASSOC)]);
}

$out(['status' => false, 'message' => 'طلب غير صالح']);
