<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
storeRequireModule();
storeEnsureTables();
global $con;
$keys = storeSigningKeys(true);
$list = $con->query("SELECT * FROM store_themes ORDER BY featured DESC, ordering ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$base = rtrim($site['site_url'], '/') . '/';
$downloads = array_sum(array_map(function ($r) { return (int) $r['downloads']; }, $list));
$active = count(array_filter($list, function ($r) { return $r['status'] === 'active' && $r['zip_file']; }));
?>
<title>سجل القوالب</title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">التصميم /</span> سجل القوالب</h4>

<div class="row mb-3">
  <div class="col-sm d-flex gap-2 flex-wrap">
    <a href="themestore/new" class="btn btn-secondary"><i class="mdi mdi-plus"></i> نشر قالب جديد</a>
    <a href="<?php echo $h($base) ?>themes.php" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="mdi mdi-open-in-new"></i> معرض القوالب العام</a>
  </div>
  <div class="col-sm-auto d-flex align-items-center">
    <label class="switch mb-0"><input type="checkbox" class="switch-input" id="tsHome" <?php echo !empty($site['themestore_home']) ? 'checked' : '' ?>><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label">اجعل معرض القوالب الصفحة الرئيسية</span></label>
  </div>
</div>

<div class="oj-stats mb-4">
  <div class="oj-stat oj-c-violet"><span class="oj-stat-ic"><i class="mdi mdi-palette-swatch-outline"></i></span><span class="oj-stat-b"><b><?php echo count($list) ?></b><span>قالب في السجل</span></span></div>
  <div class="oj-stat oj-c-green"><span class="oj-stat-ic"><i class="mdi mdi-check-decagram-outline"></i></span><span class="oj-stat-b"><b><?php echo $active ?></b><span>منشور في الفهرس</span></span></div>
  <div class="oj-stat oj-c-blue"><span class="oj-stat-ic"><i class="mdi mdi-download-outline"></i></span><span class="oj-stat-b"><b><?php echo number_format($downloads) ?></b><span>تنزيل وتثبيت</span></span></div>
</div>

<div class="card mb-4">
  <div class="card-body">
    <h5 class="mb-1"><i class="mdi mdi-shield-key-outline"></i> ربط المواقع بهذا المتجر</h5>
    <p class="text-muted mb-3">كل موقع أُعجوبة يقرأ الفهرس من الرابط أدناه، ولا يقبل أي قالب إلا إذا كان الفهرس موقّعاً بمفتاح هذا المتجر. المفتاح الخاص محفوظ بقاعدة البيانات ولا يظهر أبداً.</p>
    <div class="row g-3">
      <div class="col-lg-5">
        <label class="form-label">رابط المتجر (يُضبط في «إعدادات المتجر» بصفحة القوالب لكل موقع)</label>
        <div class="input-group"><input class="form-control" dir="ltr" readonly value="<?php echo $h($base) ?>"><button type="button" class="btn btn-outline-secondary oj-copy" data-copy="<?php echo $h($base) ?>"><i class="mdi mdi-content-copy"></i></button></div>
        <label class="form-label mt-3">الفهرس الموقّع</label>
        <div class="input-group"><input class="form-control" dir="ltr" readonly value="<?php echo $h($base) ?>api/v1/themes.php"><a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="<?php echo $h($base) ?>api/v1/themes.php"><i class="mdi mdi-open-in-new"></i></a></div>
      </div>
      <div class="col-lg-7">
        <label class="form-label d-flex justify-content-between">المفتاح العام (RSA-SHA256)
          <?php if ($keys['public'] !== ''): ?><button type="button" class="btn btn-sm btn-outline-secondary oj-copy" data-copy="<?php echo $h($keys['public']) ?>"><i class="mdi mdi-content-copy"></i> نسخ</button><?php endif; ?></label>
        <?php if ($keys['public'] !== ''): ?>
          <textarea class="form-control" dir="ltr" rows="7" readonly style="font-family:monospace;font-size:12px"><?php echo $h($keys['public']) ?></textarea>
          <small class="text-muted">لتعمل كل نسخ أُعجوبة مع هذا المتجر دون إعداد: ضع هذا المفتاح في الثابت <code>THEME_STORE_PUBLIC_KEY</code> بملف <code>includes/themes.php</code> قبل نشر الإصدار. أو الصقه يدوياً في «إعدادات المتجر» بكل موقع.</small>
        <?php else: ?>
          <div class="alert alert-danger mb-0">تعذّر توليد مفتاح التوقيع — إضافة OpenSSL غير متاحة بهذا السيرفر.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if (!$list): ?>
<div class="card"><div class="card-body text-center py-5">
  <i class="mdi mdi-palette-swatch-outline text-primary" style="font-size:54px"></i>
  <h5 class="mt-3 mb-2">انشر أول قالب</h5>
  <p class="text-muted mb-4" style="max-width:520px;margin-inline:auto">ارفع ملف ZIP للقالب: يُفحص بنفس فحوصات الاستيراد، وتُقرأ بياناته من theme.json، ثم يظهر لكل المواقع المرتبطة بهذا المتجر.</p>
  <a href="themestore/new" class="btn btn-primary"><i class="mdi mdi-plus"></i> نشر قالب جديد</a>
</div></div>
<?php else: ?>
<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0 align-middle">
      <thead><tr><th>القالب</th><th>الإصدار</th><th>النشاط</th><th>التنزيلات</th><th>الحالة</th><th>إجراء</th></tr></thead>
      <tbody>
      <?php foreach ($list as $r): ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-3">
              <?php if ($r['screenshot']): ?><img src="<?php echo $h($base . 'files/themestore/shots/' . $r['screenshot']) ?>" alt="" style="width:84px;height:52px;object-fit:cover;object-position:top;border-radius:8px;border:1px solid rgba(0,0,0,.08)"><?php endif; ?>
              <div><a href="themestore/<?php echo (int) $r['id'] ?>/edit" class="fw-semibold"><?php echo $h($r['name']) ?></a><?php if ((int) $r['featured']): ?> <span class="badge bg-label-warning">مميّز</span><?php endif; ?><br><small dir="ltr"><?php echo $h($r['slug']) ?></small></div>
            </div>
          </td>
          <td><b dir="ltr"><?php echo $h($r['version']) ?></b><br><small><?php echo $r['updated_at'] ? ago($r['updated_at']) : '' ?></small></td>
          <td><?php echo $h($r['activity_type'] ?: '—') ?></td>
          <td><?php echo number_format((int) $r['downloads']) ?></td>
          <td><?php echo ($r['status'] === 'active' && $r['zip_file']) ? '<span class="badge bg-label-success">منشور</span>' : '<span class="badge bg-label-secondary">مخفي</span>' ?></td>
          <td>
            <div class="dropdown">
              <button type="button" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown">إجراء</button>
              <div class="dropdown-menu">
                <a class="dropdown-item" href="themestore/<?php echo (int) $r['id'] ?>/edit"><i class="mdi mdi-pencil-outline me-1"></i> تعديل / إصدار جديد</a>
                <?php if ($r['demo_url']): ?><a class="dropdown-item" href="<?php echo $h($r['demo_url']) ?>" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new me-1"></i> التجربة الحيّة</a><?php endif; ?>
                <div class="dropdown-divider"></div>
                <button type="button" class="dropdown-item text-danger oj-ts-del" data-id="<?php echo (int) $r['id'] ?>" data-name="<?php echo $h($r['name']) ?>"><i class="mdi mdi-delete-outline me-1"></i> حذف</button>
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
<p class="text-muted small mt-3"><i class="mdi mdi-information-outline"></i> المواقع تكتشف التحديث عندما يرتفع رقم الإصدار — ارفع إصداراً جديداً بنفس المعرّف (slug) وبرقم أعلى في theme.json.</p>

<script src="js/themestore.js?v=1"></script>
