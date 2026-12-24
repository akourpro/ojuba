<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
formsRequireModule();

if (!formsTableExists()) {
  sweet("error", "الوحدة غير جاهزة", "شغّل ترحيل النماذج أولاً.", "forms");
  exit;
}
$id = numer($_GET['id'] ?? 0);
dbSelect('forms', '*', 'WHERE id = ? LIMIT 1', [$id]);
if ($countrows != 1) {
  sweet("error", "خطأ", "النموذج غير موجود", "forms");
  exit;
}
$form = formDecodeRow($rows[0]);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$statusLabels = ['new' => ['جديد', 'primary'], 'read' => ['مقروء', 'secondary'], 'done' => ['تمت المعالجة', 'success']];
$base = 'forms/' . (int) $id . '/entries';
$fileUrl = $site['site_url'] . 'files/forms/';

/* ---------- عرض رد واحد ---------- */
$entryId = numer($_GET['entry'] ?? 0);
if ($entryId) {
  dbSelect('form_entries', '*', 'WHERE id = ? AND form_id = ? LIMIT 1', [$entryId, $id]);
  if ($countrows != 1) {
    sweet("error", "خطأ", "الرد غير موجود", $base);
    exit;
  }
  $e = $rows[0];
  if ($e['status'] === 'new') {
    dbUpdate('form_entries', 'status = ?', ['read', $entryId], 'WHERE id = ? LIMIT 1');
    $e['status'] = 'read';
  }
  $data = json_decode((string) $e['data'], true) ?: [];
  // جار سابق/تالٍ
  dbSelect('form_entries', 'id', 'WHERE form_id = ? AND id > ? ORDER BY id ASC LIMIT 1', [$id, $entryId]);
  $newer = $countrows ? $rows[0]['id'] : 0;
  dbSelect('form_entries', 'id', 'WHERE form_id = ? AND id < ? ORDER BY id DESC LIMIT 1', [$id, $entryId]);
  $older = $countrows ? $rows[0]['id'] : 0;
  $st = $statusLabels[$e['status']] ?? [$e['status'], 'secondary'];
?>
<title>رد #<?php echo (int) $entryId ?> — <?php echo $h($form['name']) ?></title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">النماذج / <?php echo $h($form['name']) ?> /</span> رد #<?php echo (int) $entryId ?></h4>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0">بيانات الرد</h5>
        <span class="badge bg-label-<?php echo $st[1] ?>"><?php echo $st[0] ?></span>
      </div>
      <div class="table-responsive">
        <table class="table mb-0" data-oj-raw>
          <tbody>
          <?php foreach ($data as $k => $d):
            $val = (string) ($d['value'] ?? ''); ?>
            <tr>
              <th style="width:34%" class="text-muted fw-semibold"><?php echo $h($d['label'] ?? $k) ?></th>
              <td style="white-space:pre-wrap;word-break:break-word"><?php
                if (!empty($d['file'])) {
                  echo '<a href="' . $h($fileUrl . $d['file']) . '" target="_blank" rel="noopener" data-no-pjax><i class="mdi mdi-paperclip"></i> ' . $h($val) . '</a>';
                } elseif ($val === '') {
                  echo '<span class="text-muted">—</span>';
                } elseif (($d['type'] ?? '') === 'email') {
                  echo '<a href="mailto:' . $h($val) . '" dir="ltr">' . $h($val) . '</a>';
                } elseif (($d['type'] ?? '') === 'tel') {
                  echo '<a href="tel:' . $h($val) . '" dir="ltr">' . $h($val) . '</a> <a class="ms-2 small" href="https://wa.me/' . $h(preg_replace('/\D+/', '', $val)) . '" target="_blank" rel="noopener">واتساب</a>';
                } elseif (($d['type'] ?? '') === 'url') {
                  echo '<a href="' . $h($val) . '" target="_blank" rel="noopener nofollow" dir="ltr">' . $h($val) . '</a>';
                } else {
                  echo $h($val);
                }
              ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card mb-4">
      <h5 class="card-header">تفاصيل</h5>
      <div class="card-body small">
        <div class="mb-2"><span class="text-muted">التاريخ:</span> <?php echo $h($e['date']) ?></div>
        <div class="mb-2"><span class="text-muted">اللغة:</span> <?php echo $e['lang'] === 'en' ? 'English' : 'العربية' ?></div>
        <?php if ($e['page_url']): ?><div class="mb-2 text-truncate"><span class="text-muted">الصفحة:</span> <a href="<?php echo $h($e['page_url']) ?>" target="_blank" rel="noopener" dir="ltr"><?php echo $h($e['page_url']) ?></a></div><?php endif; ?>
        <div class="mb-0"><span class="text-muted">IP:</span> <span dir="ltr"><?php echo $h($e['ip']) ?></span></div>
      </div>
    </div>
    <div class="card">
      <div class="card-body d-grid gap-2">
        <?php if ($e['status'] !== 'done'): ?>
          <button type="button" class="btn btn-success oj-entry-status" data-id="<?php echo (int) $entryId ?>" data-status="done"><i class="mdi mdi-check"></i> تمت المعالجة</button>
        <?php else: ?>
          <button type="button" class="btn btn-outline-secondary oj-entry-status" data-id="<?php echo (int) $entryId ?>" data-status="read"><i class="mdi mdi-undo"></i> إعادة لغير معالج</button>
        <?php endif; ?>
        <?php if ($e['email']): ?><a class="btn btn-outline-primary" href="mailto:<?php echo $h($e['email']) ?>"><i class="mdi mdi-reply"></i> الرد بالبريد</a><?php endif; ?>
        <div class="d-flex gap-2">
          <a class="btn btn-outline-secondary flex-fill<?php echo $newer ? '' : ' disabled' ?>" href="<?php echo $base ?>?entry=<?php echo (int) $newer ?>"><i class="mdi mdi-chevron-right"></i> الأحدث</a>
          <a class="btn btn-outline-secondary flex-fill<?php echo $older ? '' : ' disabled' ?>" href="<?php echo $base ?>?entry=<?php echo (int) $older ?>">الأقدم <i class="mdi mdi-chevron-left"></i></a>
        </div>
        <a class="btn btn-outline-secondary" href="<?php echo $base ?>"><i class="mdi mdi-format-list-bulleted"></i> كل الردود</a>
        <button type="button" class="btn btn-outline-danger oj-entry-delete" data-id="<?php echo (int) $entryId ?>" data-back="<?php echo $base ?>"><i class="mdi mdi-delete-outline"></i> حذف الرد</button>
      </div>
    </div>
  </div>
</div>
<script src="js/forms.js?v=2"></script>
<?php
  return;
}

/* ---------- قائمة الردود ---------- */
$filter = in_array($_GET['status'] ?? '', ['new', 'read', 'done'], true) ? $_GET['status'] : '';
$q = formClean($_GET['q'] ?? '', 100);
$where = 'WHERE form_id = ?';
$params = [$id];
if ($filter !== '') { $where .= ' AND status = ?'; $params[] = $filter; }
if ($q !== '') { $where .= ' AND data LIKE ?'; $params[] = '%' . $q . '%'; }

global $con;
$cnt = $con->prepare("SELECT status, COUNT(*) c FROM form_entries WHERE form_id = ? GROUP BY status");
$cnt->execute([$id]);
$counts = ['new' => 0, 'read' => 0, 'done' => 0];
foreach ($cnt->fetchAll(PDO::FETCH_ASSOC) as $r) { $counts[$r['status']] = (int) $r['c']; }
$total = array_sum($counts);

$perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));
$c2 = $con->prepare("SELECT COUNT(*) FROM form_entries $where");
$c2->execute($params);
$found = (int) $c2->fetchColumn();
$pages = max(1, (int) ceil($found / $perPage));
$page = min($page, $pages);
$stmt = $con->prepare("SELECT * FROM form_entries $where ORDER BY id DESC LIMIT " . (($page - 1) * $perPage) . ", $perPage");
$stmt->execute($params);
$entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

// أول 3 حقول قابلة للعرض كأعمدة
$cols = [];
foreach ($form['fields'] as $f) {
  if (in_array($f['type'], ['heading', 'step', 'consent', 'file'], true)) continue;
  $cols[$f['key']] = $f['label'] !== '' ? $f['label'] : $f['label_en'];
  if (count($cols) >= 3) break;
}
$qs = function ($extra = []) use ($filter, $q) {
  $p = array_filter(array_merge(['status' => $filter, 'q' => $q], $extra), function ($v) { return $v !== '' && $v !== null; });
  return $p ? '?' . http_build_query($p) : '';
};
?>
<title>ردود: <?php echo $h($form['name']) ?></title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">النماذج /</span> ردود «<?php echo $h($form['name']) ?>»</h4>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a href="forms/<?php echo (int) $id ?>/edit" class="btn btn-outline-secondary"><i class="mdi mdi-pen"></i> تعديل النموذج</a>
  <a href="api/forms?action=export&id=<?php echo (int) $id ?>" class="btn btn-outline-primary" data-no-pjax><i class="mdi mdi-file-excel-outline"></i> تصدير CSV (Excel)</a>
  <a href="../f/<?php echo $h($form['slug']) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="mdi mdi-open-in-new"></i> فتح النموذج</a>
</div>

<div class="card">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
    <ul class="nav nav-pills gap-1" role="tablist">
      <li class="nav-item"><a class="nav-link<?php echo $filter === '' ? ' active' : '' ?>" href="<?php echo $base . ($q !== '' ? '?q=' . urlencode($q) : '') ?>">الكل <span class="badge bg-label-secondary"><?php echo $total ?></span></a></li>
      <?php foreach ($statusLabels as $k => $sl): ?>
        <li class="nav-item"><a class="nav-link<?php echo $filter === $k ? ' active' : '' ?>" href="<?php echo $base . '?status=' . $k . ($q !== '' ? '&q=' . urlencode($q) : '') ?>"><?php echo $sl[0] ?> <span class="badge bg-label-<?php echo $sl[1] ?>"><?php echo $counts[$k] ?></span></a></li>
      <?php endforeach; ?>
    </ul>
    <form method="get" action="<?php echo $base ?>" class="d-flex gap-2">
      <?php if ($filter !== ''): ?><input type="hidden" name="status" value="<?php echo $h($filter) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?php echo $h($q) ?>" class="form-control form-control-sm" placeholder="بحث في الردود…" style="min-width:200px">
      <button class="btn btn-sm btn-primary" type="submit"><i class="mdi mdi-magnify"></i></button>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0" data-oj-raw>
      <thead class="table-light">
        <tr>
          <th style="width:70px">#</th>
          <?php foreach ($cols as $label): ?><th><?php echo $h($label) ?></th><?php endforeach; ?>
          <th>التاريخ</th>
          <th>الحالة</th>
          <th style="width:90px"></th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$entries): ?>
        <tr><td colspan="<?php echo count($cols) + 4 ?>" class="text-center text-muted py-5"><i class="mdi mdi-inbox-outline d-block mb-2" style="font-size:36px"></i><?php echo $q !== '' || $filter !== '' ? 'لا توجد ردود مطابقة' : 'لا توجد ردود بعد — شارك النموذج وستظهر الردود هنا.' ?></td></tr>
      <?php else: foreach ($entries as $e):
        $d = json_decode((string) $e['data'], true) ?: [];
        $st = $statusLabels[$e['status']] ?? [$e['status'], 'secondary']; ?>
        <tr class="<?php echo $e['status'] === 'new' ? 'fw-semibold' : '' ?>">
          <td><a href="<?php echo $base ?>?entry=<?php echo (int) $e['id'] ?>"><?php echo (int) $e['id'] ?></a></td>
          <?php foreach ($cols as $k => $label):
            $v = (string) ($d[$k]['value'] ?? ''); ?>
            <td class="text-truncate" style="max-width:240px"><?php echo $v !== '' ? $h(mb_substr($v, 0, 80)) : '<span class="text-muted">—</span>' ?></td>
          <?php endforeach; ?>
          <td class="small text-muted" title="<?php echo $h($e['date']) ?>"><?php echo $h(ago($e['date'])) ?></td>
          <td><span class="badge bg-label-<?php echo $st[1] ?>"><?php echo $st[0] ?></span></td>
          <td><a class="btn btn-sm btn-outline-primary" href="<?php echo $base ?>?entry=<?php echo (int) $e['id'] ?>">عرض</a></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="card-footer d-flex justify-content-center gap-1 flex-wrap">
    <?php for ($p = 1; $p <= $pages; $p++): ?>
      <a class="btn btn-sm <?php echo $p === $page ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?php echo $base . $qs(['page' => $p]) ?>"><?php echo $p ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>
<script src="js/forms.js?v=2"></script>
