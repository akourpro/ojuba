<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
landingRequireModule();
landingEnsureTables();
global $con;
$list = $con->query("SELECT id, title, slug, status, views, settings, updated FROM landing_pages ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$tot = ['views' => 0, 'conv' => 0];
foreach ($list as &$p) {
  $p['stats'] = landingStats($p);
  $tot['views'] += $p['stats']['views30'];
  $tot['conv'] += $p['stats']['conv30'];
}
unset($p);
?>
<title>صفحات الهبوط</title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">التسويق /</span> صفحات الهبوط</h4>

<div class="row mb-3">
  <div class="col-sm">
    <a href="landing/new" class="btn btn-secondary"><i class="mdi mdi-plus"></i> صفحة هبوط جديدة</a>
  </div>
</div>

<?php if (!$list): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <i class="mdi mdi-rocket-launch-outline text-primary" style="font-size:54px"></i>
    <h5 class="mt-3 mb-2">ابنِ أول صفحة هبوط</h5>
    <p class="text-muted mb-4" style="max-width:520px;margin-inline:auto">صفحة مستقلة لحملة أو عرض أو فعالية: واجهة بعنوان وزر، مزايا، أسعار، آراء، عدّاد تنازلي، ونموذج من باني النماذج — وتعرف كم زائراً سجّل.</p>
    <a href="landing/new" class="btn btn-primary"><i class="mdi mdi-plus"></i> صفحة هبوط جديدة</a>
  </div>
</div>
<?php else: ?>

<div class="oj-stats mb-4">
  <div class="oj-stat oj-c-violet"><span class="oj-stat-ic"><i class="mdi mdi-rocket-launch-outline"></i></span><span class="oj-stat-b"><b><?php echo count($list) ?></b><span>صفحة هبوط</span></span></div>
  <div class="oj-stat oj-c-blue"><span class="oj-stat-ic"><i class="mdi mdi-eye-outline"></i></span><span class="oj-stat-b"><b><?php echo number_format($tot['views']) ?></b><span>زيارة خلال 30 يوماً</span></span></div>
  <div class="oj-stat oj-c-green"><span class="oj-stat-ic"><i class="mdi mdi-account-check-outline"></i></span><span class="oj-stat-b"><b><?php echo number_format($tot['conv']) ?></b><span>تسجيل عبر النماذج</span></span></div>
  <div class="oj-stat oj-c-orange"><span class="oj-stat-ic"><i class="mdi mdi-percent-outline"></i></span><span class="oj-stat-b"><b><?php echo $tot['views'] ? round($tot['conv'] / $tot['views'] * 100, 1) . '%' : '—' ?></b><span>نسبة التحويل</span></span></div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead><tr><th>الصفحة</th><th>الرابط</th><th>زيارات (30 يوماً)</th><th>تسجيلات</th><th>التحويل</th><th>الحالة</th><th>إجراء</th></tr></thead>
      <tbody>
      <?php $homeId = landingHomeId(); foreach ($list as $p): $st = $p['stats']; $isHome = (int) $p['id'] === $homeId; $url = $isHome ? $site['site_url'] : $site['site_url'] . 'lp/' . $p['slug']; ?>
        <tr>
          <td><a href="landing/<?php echo (int) $p['id'] ?>/edit" class="fw-semibold"><?php echo $h(unescapeSafe($p['title'])) ?></a><?php if ($isHome): ?> <span class="badge bg-label-primary"><i class="mdi mdi-home-outline"></i> الرئيسية<?php echo $p['status'] !== 'active' ? ' (غير منشورة)' : '' ?></span><?php endif; ?><br><small><?php echo $p['updated'] ? 'آخر تعديل ' . ago($p['updated']) : '' ?></small></td>
          <td><button type="button" class="btn btn-sm btn-outline-secondary oj-copy" data-copy="<?php echo $h($url) ?>" dir="ltr"><i class="mdi mdi-content-copy"></i> <?php echo $isHome ? '/' : '/lp/' . $h($p['slug']) ?></button></td>
          <td><b><?php echo number_format($st['views30']) ?></b><br><small>الإجمالي <?php echo number_format((int) $p['views']) ?></small></td>
          <td><?php echo number_format($st['conv30']) ?><br><small>الإجمالي <?php echo number_format($st['conv']) ?></small></td>
          <td><?php echo $st['rate'] === null ? '—' : $st['rate'] . '%' ?></td>
          <td><?php echo $p['status'] === 'active' ? '<span class="badge bg-label-success">منشورة</span>' : '<span class="badge bg-label-secondary">مسودة</span>' ?></td>
          <td>
            <div class="dropdown">
              <button type="button" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown">إجراء</button>
              <div class="dropdown-menu">
                <a class="dropdown-item" href="landing/<?php echo (int) $p['id'] ?>/edit"><i class="mdi mdi-pencil-outline me-1"></i> تعديل</a>
                <?php if ($p['status'] === 'active'): ?><a class="dropdown-item" href="<?php echo $h($url) ?>" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new me-1"></i> عرض الصفحة</a><?php endif; ?>
                <button type="button" class="dropdown-item oj-lp-home" data-id="<?php echo (int) $p['id'] ?>" data-on="<?php echo $isHome ? '0' : '1' ?>"><i class="mdi <?php echo $isHome ? 'mdi-home-off-outline' : 'mdi-home-outline' ?> me-1"></i> <?php echo $isHome ? 'إلغاء كصفحة رئيسية' : 'اجعلها الصفحة الرئيسية' ?></button>
                <button type="button" class="dropdown-item oj-lp-dup" data-id="<?php echo (int) $p['id'] ?>"><i class="mdi mdi-content-duplicate me-1"></i> نسخ الصفحة</button>
                <div class="dropdown-divider"></div>
                <button type="button" class="dropdown-item text-danger oj-lp-del" data-id="<?php echo (int) $p['id'] ?>" data-name="<?php echo $h(unescapeSafe($p['title'])) ?>"><i class="mdi mdi-delete-outline me-1"></i> حذف</button>
              </div>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="text-muted small mt-3"><i class="mdi mdi-information-outline"></i> التسجيلات = ردود أي نموذج أُرسل من داخل الصفحة. تُحسب الزيارة مرة لكل زائر كل 12 ساعة، ولا تُحسب زيارات محركات البحث.</p>
<?php endif; ?>

<script src="js/landing.js?v=3"></script>
