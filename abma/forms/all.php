<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
formsRequireModule();
?>
<title>النماذج</title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">التسويق /</span> النماذج</h4>

<?php if (!formsTableExists()): ?>
<div class="alert alert-warning d-flex align-items-center justify-content-between">
  <span><i class="mdi mdi-alert-outline"></i> جداول النماذج غير مُجهَّزة بعد بقاعدة البيانات، شغّل الترحيل أولاً.</span>
  <a href="forms/migrate" class="btn btn-sm btn-warning" data-no-pjax>تشغيل الترحيل</a>
</div>
<?php else: ?>

<div class="row mb-3">
  <div class="col-sm">
    <a href="forms/new" class="btn btn-secondary"><i class="mdi mdi-plus"></i> نموذج جديد</a>
  </div>
</div>

<?php
global $con;
$list = $con->query("SELECT f.id, f.name, f.slug, f.status, f.date, f.settings,
  (SELECT COUNT(*) FROM form_entries e WHERE e.form_id = f.id) AS total,
  (SELECT COUNT(*) FROM form_entries e WHERE e.form_id = f.id AND e.status = 'new') AS fresh,
  (SELECT MAX(e.date) FROM form_entries e WHERE e.form_id = f.id) AS last_at
  FROM forms f ORDER BY f.id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<?php if (!$list): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <i class="mdi mdi-form-select" style="font-size:48px;opacity:.5"></i>
    <h5 class="mt-3 mb-2">لا توجد نماذج بعد</h5>
    <p class="text-muted mb-4">أنشئ نموذجاً (طلب عرض سعر، تسجيل في فعالية، استبيان...) ثم ضعه في أي صفحة بالكود المختصر.</p>
    <a href="forms/new" class="btn btn-primary"><i class="mdi mdi-plus"></i> إنشاء أول نموذج</a>
  </div>
</div>
<?php else: ?>
<div class="card">
  <div class="table-responsive">
    <table class="table align-middle" data-oj-raw>
      <thead class="table-light">
        <tr>
          <th>النموذج</th>
          <th>الكود المختصر</th>
          <th class="text-center">الردود</th>
          <th>آخر رد</th>
          <th>الحالة</th>
          <th style="width:120px">إجراء</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $f):
          $name = htmlspecialchars(unescapeSafe($f['name']), ENT_QUOTES, 'UTF-8');
          $slug = htmlspecialchars($f['slug'], ENT_QUOTES, 'UTF-8'); ?>
        <tr>
          <td>
            <a href="forms/<?php echo (int) $f['id'] ?>/edit" class="fw-semibold"><?php echo $name ?></a>
            <div class="small text-muted" dir="ltr" style="text-align:right">/f/<?php echo $slug ?></div>
          </td>
          <td><button type="button" class="btn btn-sm btn-outline-secondary oj-copy" data-copy="[form:<?php echo $slug ?>]" dir="ltr"><i class="mdi mdi-content-copy"></i> [form:<?php echo $slug ?>]</button></td>
          <td class="text-center">
            <a href="forms/<?php echo (int) $f['id'] ?>/entries" class="fw-semibold"><?php echo (int) $f['total'] ?></a>
            <?php if ((int) $f['fresh'] > 0): ?><span class="badge bg-label-primary ms-1"><?php echo (int) $f['fresh'] ?> جديد</span><?php endif; ?>
          </td>
          <td class="small text-muted"><?php echo $f['last_at'] ? htmlspecialchars(ago($f['last_at'])) : '—' ?></td>
          <td><?php
            if ($f['status'] !== 'active') echo '<span class="badge bg-label-secondary">معطّل</span>';
            elseif (formClosedReason(['id' => $f['id'], 'settings' => formsSanitizeSettings(json_decode((string) $f['settings'], true) ?: [])]) !== '') echo '<span class="badge bg-label-warning">مغلق</span>';
            else echo '<span class="badge bg-label-success">مفعّل</span>';
          ?></td>
          <td>
            <div class="dropdown">
              <button class="btn btn-sm btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">إجراء</button>
              <div class="dropdown-menu">
                <a href="forms/<?php echo (int) $f['id'] ?>/entries" class="dropdown-item"><i class="mdi mdi-inbox-arrow-down-outline"></i> الردود</a>
                <a href="forms/<?php echo (int) $f['id'] ?>/edit" class="dropdown-item text-warning"><i class="mdi mdi-pen"></i> تعديل</a>
                <a href="../f/<?php echo $slug ?>" target="_blank" rel="noopener" class="dropdown-item"><i class="mdi mdi-open-in-new"></i> فتح النموذج</a>
                <span data-id="<?php echo (int) $f['id'] ?>" data-name="<?php echo $name ?>" class="dropdown-item text-danger oj-form-delete" role="button"><i class="mdi mdi-delete"></i> حذف</span>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<script src="js/forms.js?v=2"></script>
