<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
pluginsEnsureDir();
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$installed = pluginsInstalled();
$active = pluginsActive();
$updates = pluginMarketUpdatesCached();
$pages = [];
foreach ($GLOBALS['ojuba_plugin_pages'] as $k => $pg) {
  $pages[$pg['slug']][] = ['url' => 'plugin/' . $k, 'title' => $pg['title'], 'icon' => $pg['icon']];
}
$disabled = defined('OJUBA_NO_PLUGINS') && OJUBA_NO_PLUGINS;
?>
<title>الإضافات البرمجية</title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">الإعدادات /</span> الإضافات البرمجية</h4>
<p class="text-muted mb-4">أضف مزايا جديدة لموقعك بإضافات يبنيها المطوّرون. الإضافة كود يعمل على موقعك بكامل الصلاحيات، <b>فثبّت فقط ما تثق بمصدره</b> — إضافات المتجر الرسمي موقّعة ومُراجَعة.</p>

<?php if ($disabled): ?>
<div class="alert alert-warning"><i class="mdi mdi-power-plug-off-outline"></i> كل الإضافات معطّلة مؤقتاً بالثابت <code>OJUBA_NO_PLUGINS</code> في <code>includes/config.php</code>.</div>
<?php endif; ?>

<ul class="nav nav-tabs mb-4" role="tablist">
  <li class="nav-item" role="presentation"><button type="button" class="nav-link active" data-pl-tab="installed" role="tab" aria-selected="true"><i class="mdi mdi-power-plug-outline"></i> المثبّتة <span class="badge bg-label-secondary ms-1"><?php echo count($installed) ?></span></button></li>
  <li class="nav-item" role="presentation"><button type="button" class="nav-link" data-pl-tab="updates" role="tab" aria-selected="false"><i class="mdi mdi-update"></i> التحديثات<?php if ($updates): ?> <span class="badge bg-danger ms-1" id="plUpdCount"><?php echo count($updates) ?></span><?php endif; ?></button></li>
  <li class="nav-item" role="presentation"><button type="button" class="nav-link" data-pl-tab="store" role="tab" aria-selected="false"><i class="mdi mdi-storefront-outline"></i> متجر الإضافات</button></li>
</ul>

<div id="plUpdatesWrap" hidden>
  <div id="plUpdates"><div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري التحقق من التحديثات…</div></div>
</div>

<div id="plStoreWrap" hidden>
  <div id="plStore"><div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري تحميل المتجر…</div></div>
</div>

<div id="plInstalled">
  <div class="card mb-4">
    <div class="card-body">
      <h5 class="card-title mb-2"><i class="mdi mdi-upload"></i> رفع إضافة (ملف zip)</h5>
      <form id="plUpload" class="row g-2 align-items-end" data-no-pjax>
        <div class="col-md-8 col-lg-6"><input type="file" name="zipfile" class="form-control" accept=".zip,application/zip" required></div>
        <div class="col-auto"><button type="submit" class="btn btn-primary"><i class="mdi mdi-upload"></i> رفع وتثبيت</button></div>
        <div class="col-12"><small class="text-muted">إن كانت الإضافة مثبّتة بنفس المعرّف تُستبدل بالإصدار الجديد بعد نسخة احتياطية في <code>backups/plugins</code>، وتبقى على حالتها (مفعّلة أو معطّلة).</small></div>
      </form>
    </div>
  </div>

  <?php if (!$installed): ?>
  <div class="card"><div class="card-body text-center py-5">
    <i class="mdi mdi-power-plug-outline text-primary" style="font-size:54px"></i>
    <h5 class="mt-3 mb-2">لا توجد إضافات مثبّتة بعد</h5>
    <p class="text-muted mb-4 mx-auto" style="max-width:520px">ثبّت إضافة من المتجر بضغطة واحدة، أو ارفع ملف ZIP لإضافة حصلت عليها من مطوّر. ودليل بناء الإضافات في «دليل المصممين».</p>
    <button type="button" class="btn btn-primary" data-pl-tab="store"><i class="mdi mdi-storefront-outline"></i> تصفّح المتجر</button>
    <a href="developers#plugins" class="btn btn-outline-secondary"><i class="mdi mdi-code-braces"></i> دليل المطوّرين</a>
  </div></div>
  <?php else: ?>
  <div class="row">
    <?php foreach ($installed as $p):
      $on = in_array($p['slug'], $active, true);
      $err = (string) ($site['plugin_error_' . $p['slug']] ?? '');
      $why = pluginIncompatibleReason($p);
      $dwhy = $on ? '' : pluginDependsReason($p);
      $deps = $p['depends'];
      $dependents = $on ? pluginActiveDependents($p['slug']) : [];
      $icon = preg_match('/^mdi-[a-z0-9-]+$/', $p['icon']) ? $p['icon'] : 'mdi-puzzle-outline';
      $iconImg = (!preg_match('/^mdi-/', $p['icon']) && preg_match('/^[a-zA-Z0-9_\/.-]+\.(png|svg|webp|jpg)$/', $p['icon']) && is_file($p['dir'] . '/' . $p['icon'])) ? plugin_url($p['slug'], $p['icon']) : '';
    ?>
    <div class="col-md-6 col-xl-4 mb-4">
      <div class="card h-100<?php echo $on ? ' border-primary' : '' ?>" data-plugin="<?php echo $h($p['slug']) ?>">
        <div class="card-body d-flex flex-column gap-2">
          <div class="d-flex gap-3 align-items-start">
            <?php if ($iconImg): ?><img src="<?php echo $h($iconImg) ?>" alt="" style="width:46px;height:46px;border-radius:12px;object-fit:cover"><?php else: ?>
            <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-label-primary" style="width:46px;height:46px;font-size:24px;flex:none"><i class="mdi <?php echo $icon ?>"></i></span><?php endif; ?>
            <div class="flex-grow-1">
              <h5 class="mb-0"><?php echo $h($p['name']) ?> <small class="text-muted fw-normal" dir="ltr">v<?php echo $h($p['version']) ?></small></h5>
              <div class="small text-muted"><?php if ($p['author']): ?><?php echo $p['author_url'] && preg_match('#^https?://#', $p['author_url']) ? '<a href="' . $h($p['author_url']) . '" target="_blank" rel="noopener">' . $h($p['author']) . '</a>' : $h($p['author']) ?> · <?php endif; ?><span dir="ltr"><?php echo $h($p['slug']) ?></span></div>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-1">
            <?php echo $on ? '<span class="badge bg-label-success">مفعّلة</span>' : '<span class="badge bg-label-secondary">معطّلة</span>' ?>
            <?php if ($p['from_store']): ?><span class="badge bg-label-info">من المتجر</span><?php endif; ?>
            <?php if (isset($updates[$p['slug']])): ?><button type="button" class="badge bg-danger border-0" data-pl-tab="updates">تحديث <?php echo $h($updates[$p['slug']]) ?> متاح</button><?php endif; ?>
          </div>
          <?php if ($p['description']): ?><p class="small mb-0"><?php echo $h($p['description']) ?></p><?php endif; ?>
          <?php if ($err !== '' && !$on): ?><div class="alert alert-danger small mb-0 py-2"><i class="mdi mdi-alert-octagon-outline"></i> عُطّلت تلقائياً بسبب خطأ: <span dir="ltr" class="d-block text-break"><?php echo $h($err) ?></span></div><?php endif; ?>
          <?php if ($why !== ''): ?><div class="alert alert-warning small mb-0 py-2"><i class="mdi mdi-alert-outline"></i> <?php echo $h($why) ?></div><?php endif; ?>
          <?php if ($dwhy !== ''): ?><div class="alert alert-warning small mb-0 py-2"><i class="mdi mdi-link-variant"></i> <?php echo $h($dwhy) ?></div>
          <?php elseif ($deps): ?><div class="small text-muted"><i class="mdi mdi-link-variant"></i> تعمل مع: <?php echo $h(implode('، ', array_map('pluginDisplayName', $deps))) ?></div><?php endif; ?>
          <?php if ($dependents): ?><div class="small text-muted"><i class="mdi mdi-puzzle-outline"></i> تعتمد عليها: <?php echo $h(implode('، ', array_map('pluginDisplayName', $dependents))) ?></div><?php endif; ?>
          <?php if ($on && !empty($pages[$p['slug']])): ?>
          <div class="d-flex flex-wrap gap-1"><?php foreach ($pages[$p['slug']] as $pg): ?><a class="btn btn-sm btn-outline-primary" href="<?php echo $h($pg['url']) ?>"><i class="mdi <?php echo $h($pg['icon']) ?>"></i> <?php echo $h($pg['title']) ?></a><?php endforeach; ?></div>
          <?php endif; ?>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2">
          <?php if ($on): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-pl="deactivate" data-slug="<?php echo $h($p['slug']) ?>"<?php if ($dependents): ?> data-dependents="<?php echo $h(implode('، ', array_map('pluginDisplayName', $dependents))) ?>"<?php endif; ?>><i class="mdi mdi-power"></i> تعطيل</button>
          <?php else: ?>
            <button type="button" class="btn btn-sm btn-primary" data-pl="activate" data-slug="<?php echo $h($p['slug']) ?>" <?php echo ($why !== '' || $dwhy !== '' || $disabled) ? 'disabled' : '' ?>><i class="mdi mdi-power"></i> تفعيل</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-pl="delete" data-slug="<?php echo $h($p['slug']) ?>" data-name="<?php echo $h($p['name']) ?>"><i class="mdi mdi-delete-outline"></i> حذف</button>
          <?php endif; ?>
          <?php $hp = (string) ($p['json']['homepage'] ?? ''); if (preg_match('#^https?://#', $hp)): ?><a class="btn btn-sm btn-outline-secondary" href="<?php echo $h($hp) ?>" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new"></i> الصفحة</a><?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p class="text-muted small"><i class="mdi mdi-lifebuoy"></i> إن تعطّل الموقع بعد تفعيل إضافة: تُعطَّل الإضافة المسبِّبة تلقائياً عند أول خطأ قاتل. ولتعطيل كل الإضافات يدوياً أضف <code>define('OJUBA_NO_PLUGINS', true);</code> إلى <code>includes/config.php</code>، أو احذف مجلد الإضافة من <code>plugins/</code>.</p>
</div>

<script src="js/market-ui.js?v=4"></script>
<script src="js/plugins.js?v=12"></script>
