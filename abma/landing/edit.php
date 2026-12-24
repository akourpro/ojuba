<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
landingRequireModule();
landingEnsureTables();

$id = numer($_GET['id'] ?? 0);
$isNew = !$id;
$page = null;
if (!$isNew) {
  dbSelect('landing_pages', '*', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    sweet("error", "خطأ", "الصفحة غير موجودة", "landing");
    exit;
  }
  $page = landingDecodeRow($rows[0]);
}

if (isset($_POST['submit'])) {
  $csrf->verify();
  $title = formClean($_POST['title'] ?? '', 190);
  $titleEn = formClean($_POST['title_en'] ?? '', 190);
  $status = (($_POST['status'] ?? '') === 'active') ? 'active' : 'draft';
  $slug = formSlug($_POST['slug'] ?? '');
  if ($slug === '') {
    $slug = formSlug($titleEn) ?: 'lp-' . substr(bin2hex(random_bytes(3)), 0, 6);
  }
  $sections = landingSanitizeSections(json_decode((string) ($_POST['sections'] ?? '[]'), true));
  $settings = landingSanitizeSettings($_POST['settings'] ?? []);
  // قسم «كود HTML» خام — موثوق لأن الصفحة owner فقط
  $err = '';
  if ($title === '' && $titleEn === '') {
    $err = 'اكتب اسم الصفحة';
  } else {
    dbSelect('landing_pages', 'id', 'WHERE slug = ? AND id != ? LIMIT 1', [$slug, (int) $id]);
    if ($countrows > 0) {
      $err = 'الرابط المختصر مستخدم في صفحة أخرى';
    }
  }
  if ($err !== '') {
    sweet("error", "تعذّر الحفظ", $err);
    $page = array_merge($page ?? [], ['title' => $title, 'title_en' => $titleEn, 'slug' => $slug, 'status' => $status, 'sections' => $sections, 'settings' => $settings]);
  } else {
    $now = date('Y-m-d H:i:s');
    $sj = json_encode($sections, JSON_UNESCAPED_UNICODE);
    $cj = json_encode($settings, JSON_UNESCAPED_UNICODE);
    if ($isNew) {
      $id = dbInsert('landing_pages', 'title, title_en, slug, sections, settings, status, views, date, updated', [$title, $titleEn, $slug, $sj, $cj, $status, 0, $now, $now]);
      logAction('landing_create', 'إنشاء صفحة هبوط: ' . $title);
    } else {
      dbUpdate('landing_pages', 'title = ?, title_en = ?, slug = ?, sections = ?, settings = ?, status = ?, updated = ?', [$title, $titleEn, $slug, $sj, $cj, $status, $now, (int) $id], 'WHERE id = ? LIMIT 1');
      logAction('landing_update', 'تعديل صفحة هبوط: ' . $title);
    }
    // الصفحة الرئيسية للموقع
    $wasHome = landingHomeId() === (int) $id;
    if (!empty($_POST['as_home'])) {
      saveSetting('home_landing_id', (string) (int) $id);
      if (!$wasHome) logAction('landing_update', 'تعيين صفحة هبوط كرئيسية للموقع: ' . $title);
    } elseif ($wasHome) {
      saveSetting('home_landing_id', '0');
    }
    $msg = $status === 'active' ? 'حُفظت الصفحة وهي منشورة الآن' : 'حُفظت الصفحة كمسودة';
    if (!empty($_POST['as_home'])) $msg .= $status === 'active' ? ' — وهي الآن الصفحة الرئيسية للموقع' : ' — ستصبح الرئيسية بمجرد نشرها';
    sweet("success", "تم الحفظ", $msg, "landing/" . (int) $id . "/edit");
    exit;
  }
}

$p = $page ?? ['title' => '', 'title_en' => '', 'slug' => '', 'status' => 'draft', 'sections' => [], 'settings' => landingSanitizeSettings([])];
$s = $p['settings'];
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$langMode = $site['language_mode'] ?? 'both';
$forms = [];
if (function_exists('formsTableExists') && moduleEnabled('forms') && formsTableExists()) {
  global $con;
  foreach ($con->query("SELECT slug, name, status FROM forms ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $f) {
    $forms[] = ['slug' => $f['slug'], 'name' => unescapeSafe($f['name']) . ($f['status'] !== 'active' ? ' (معطّل)' : '')];
  }
}
$stats = $isNew ? null : landingStats(['id' => $id, 'slug' => $p['slug']]);
$isHome = !$isNew && landingHomeId() === (int) $id;
$publicUrl = $isHome ? $site['site_url'] : $site['site_url'] . 'lp/' . ($p['slug'] ?: 'slug');
?>
<title><?php echo $isNew ? 'صفحة هبوط جديدة' : 'تعديل صفحة الهبوط' ?></title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">صفحات الهبوط /</span> <?php echo $isNew ? 'صفحة هبوط جديدة' : 'تعديل صفحة الهبوط' ?></h4>

<form method="post" id="ojlEditor" class="ojlb" data-lang-mode="<?php echo $h($langMode) ?>" data-new="<?php echo $isNew ? '1' : '0' ?>">
  <?php $csrf->input(); ?>
  <input type="hidden" name="sections" id="ojlSections" value="<?php echo $h(json_encode($p['sections'], JSON_UNESCAPED_UNICODE)) ?>">

  <div class="row g-4">
    <div class="col-xl-5">
      <div class="card mb-4">
        <h5 class="card-header">الصفحة</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="title" value="<?php echo $h($p['title']) ?>" placeholder="اسم الصفحة" required>
                <label>اسم الصفحة <sup>(عربي)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="title_en" value="<?php echo $h($p['title_en']) ?>" placeholder="Page name" dir="ltr">
                <label>اسم الصفحة <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-md-7">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="slug" id="ojlSlug" value="<?php echo $h($p['slug']) ?>" placeholder="ramadan-offer" dir="ltr" pattern="[a-z0-9-]*">
                <label>الرابط المختصر (slug)</label>
              </div>
              <small class="text-muted d-block mt-1" dir="ltr">/lp/<span id="ojlSlugView"><?php echo $h($p['slug'] ?: 'slug') ?></span></small>
            </div>
            <div class="col-md-5">
              <div class="form-floating form-floating-outline">
                <select class="form-select" name="status">
                  <option value="draft" <?php echo $p['status'] !== 'active' ? 'selected' : '' ?>>مسودة (غير منشورة)</option>
                  <option value="active" <?php echo $p['status'] === 'active' ? 'selected' : '' ?>>منشورة</option>
                </select>
                <label>الحالة</label>
              </div>
            </div>
          </div>
          <div class="ojlb-home<?php echo $isHome ? ' is-on' : '' ?>">
            <label class="switch switch-primary mb-0">
              <input type="checkbox" class="switch-input" name="as_home" value="1" <?php echo $isHome ? 'checked' : '' ?>>
              <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
              <span class="switch-label"><i class="mdi mdi-home-outline"></i> اجعلها الصفحة الرئيسية للموقع</span>
            </label>
            <small class="text-muted d-block mt-1">تظهر عند فتح <span dir="ltr"><?php echo $h(preg_replace('#^https?://#', '', rtrim($site['site_url'], '/'))) ?></span> بدل الرئيسية المعتادة للقالب، وتبقى بقية صفحات الموقع كما هي. يعمل فقط والصفحة منشورة، وإلغاء الخيار يعيد الرئيسية الأصلية فوراً.<?php if (!$isHome && landingHomeId()): ?> <b>توجد صفحة هبوط أخرى معيّنة رئيسية حالياً وستحل هذه محلها.</b><?php endif; ?></small>
          </div>
          <?php if ($stats): ?>
          <div class="ojlb-stats">
            <div><b><?php echo number_format($stats['views30']) ?></b><span>زيارة (30 يوماً)</span></div>
            <div><b><?php echo number_format($stats['conv30']) ?></b><span>تسجيل</span></div>
            <div><b><?php echo $stats['rate'] === null ? '—' : $stats['rate'] . '%' ?></b><span>التحويل</span></div>
            <?php if ($p['status'] === 'active'): ?><a href="<?php echo $h($publicUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="mdi mdi-open-in-new"></i> فتح الصفحة</a><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="mb-0">الأقسام</h5>
          <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0" for="ojlPreset">ابدأ من قالب:</label>
            <select class="form-select form-select-sm" id="ojlPreset" style="width:auto">
              <option value="">— اختر —</option>
              <option value="product">منتج أو خدمة</option>
              <option value="event">فعالية أو ويبينار</option>
              <option value="offer">عرض محدود</option>
              <option value="lead">تحميل ملف / تسجيل اهتمام</option>
            </select>
          </div>
        </div>
        <div class="card-body">
          <div class="ojfb-list" id="ojlList"></div>
          <div class="ojfb-empty" id="ojlEmpty">
            <i class="mdi mdi-rocket-launch-outline"></i>
            <p>لا توجد أقسام بعد — اختر قالب بداية، أو أضف قسماً من الأسفل.</p>
          </div>
          <div class="ojlb-add">
            <span class="ojfb-add-title">إضافة قسم:</span>
            <div class="ojlb-types" id="ojlTypes"></div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">المظهر</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="switch switch-primary">
                <input type="hidden" name="settings[standalone]" value="0"><input type="checkbox" class="switch-input" name="settings[standalone]" value="1" <?php echo $s['standalone'] ? 'checked' : '' ?> id="ojlStandalone">
                <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
                <span class="switch-label">صفحة مستقلة بدون هيدر وفوتر القالب <small class="text-muted">(موصى به للإعلانات — يركّز الزائر على هدف واحد)</small></span>
              </label>
            </div>
            <div class="col-md-6 ojlb-only-standalone">
              <div class="form-floating form-floating-outline">
                <select class="form-select" name="settings[mode]">
                  <option value="light" <?php echo $s['mode'] !== 'dark' ? 'selected' : '' ?>>فاتح</option>
                  <option value="dark" <?php echo $s['mode'] === 'dark' ? 'selected' : '' ?>>داكن</option>
                </select>
                <label>خلفية الصفحة</label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="ojlb-color">
                <label for="ojlColor">لون الصفحة</label>
                <input type="color" id="ojlColorPick" value="<?php echo $h($s['color'] ?: '#603cf7') ?>" aria-label="اختيار اللون">
                <input type="text" class="form-control form-control-sm" name="settings[color]" id="ojlColor" value="<?php echo $h($s['color']) ?>" placeholder="لون القالب" dir="ltr" pattern="#[0-9a-fA-F]{6}">
              </div>
              <small class="text-muted">اتركه فارغاً لاستخدام لون القالب.</small>
            </div>
            <div class="col-12 ojlb-only-standalone">
              <label class="switch switch-primary">
                <input type="hidden" name="settings[show_brand]" value="0"><input type="checkbox" class="switch-input" name="settings[show_brand]" value="1" <?php echo $s['show_brand'] ? 'checked' : '' ?>>
                <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
                <span class="switch-label">شريط علوي بشعار الموقع وسطر حقوق بالأسفل</span>
              </label>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[sticky]" value="<?php echo $h($s['sticky']) ?>" placeholder="سجّل الآن">
                <label>زر ثابت (الشريط العلوي والجوال) <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[sticky_en]" value="<?php echo $h($s['sticky_en']) ?>" placeholder="Register now" dir="ltr">
                <label>نص الزر <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-12">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[sticky_url]" value="<?php echo $h($s['sticky_url']) ?>" placeholder="#form" dir="ltr">
                <label>رابط الزر الثابت (مثل #form لقسم بمعرّف form)</label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">محركات البحث والمشاركة</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[seo_title]" value="<?php echo $h($s['seo_title']) ?>" placeholder="عنوان">
                <label>عنوان الصفحة في جوجل <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[seo_title_en]" value="<?php echo $h($s['seo_title_en']) ?>" placeholder="Title" dir="ltr">
                <label>العنوان <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[seo_desc]" style="height:80px" placeholder="وصف"><?php echo $h($s['seo_desc']) ?></textarea>
                <label>الوصف <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[seo_desc_en]" style="height:80px" placeholder="Description" dir="ltr"><?php echo $h($s['seo_desc_en']) ?></textarea>
                <label>الوصف <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-12">
              <div class="ojlb-img" data-img>
                <label class="form-label">صورة المشاركة (og:image) <small class="text-muted">— إن تُركت فارغة تُستخدم أول صورة في الصفحة</small></label>
                <div class="ojlb-img-row">
                  <input type="text" class="form-control" name="settings[og_image]" id="ojlOg" value="<?php echo $h($s['og_image']) ?>" placeholder="https://" dir="ltr">
                  <button type="button" class="btn btn-sm btn-outline-secondary" data-upload="#ojlOg"><i class="mdi mdi-upload"></i> رفع</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary media-picker-btn" data-mode="reference" data-ext="image" data-target="#ojlOg"><i class="mdi mdi-image-multiple-outline"></i> المكتبة</button>
                </div>
              </div>
            </div>
            <div class="col-12">
              <label class="switch switch-primary">
                <input type="checkbox" class="switch-input" name="settings[noindex]" value="1" <?php echo $s['noindex'] ? 'checked' : '' ?>>
                <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
                <span class="switch-label">إخفاء الصفحة من محركات البحث <small class="text-muted">(مفيد لصفحات الإعلانات المدفوعة)</small></span>
              </label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-7">
      <div class="card ojfb-pv-card ojlb-pv" id="ojlPreviewCard">
        <div class="card-header ojfb-pv-head">
          <h5 class="mb-0"><i class="mdi mdi-eye-outline"></i> معاينة مباشرة <span class="ojlb-pv-state" id="ojlPvState" aria-live="polite"></span></h5>
          <div class="ojfb-pv-tools">
            <?php if ($langMode === 'both'): ?>
            <div class="ojfb-seg" role="group" aria-label="لغة المعاينة">
              <button type="button" class="is-on" data-pv-lang="ar">عربي</button>
              <button type="button" data-pv-lang="en">EN</button>
            </div>
            <?php endif; ?>
            <div class="ojfb-seg" role="group" aria-label="حجم الشاشة">
              <button type="button" class="is-on" data-pv-dev="desktop" title="سطح المكتب" aria-label="سطح المكتب"><i class="mdi mdi-monitor"></i></button>
              <button type="button" data-pv-dev="mobile" title="جوال" aria-label="جوال"><i class="mdi mdi-cellphone"></i></button>
            </div>
          </div>
        </div>
        <div class="ojfb-pv-stage ojlb-stage" id="ojlStage">
          <div class="ojfb-pv-frame" id="ojlBox"><iframe id="ojlFrame" title="معاينة صفحة الهبوط" tabindex="-1"></iframe></div>
        </div>
        <div class="ojfb-pv-foot"><i class="mdi mdi-gesture-tap"></i> اضغط أي قسم في المعاينة لتعديله. <span class="ojlb-only-embedded">في وضع «داخل القالب» يظهر هيدر وفوتر موقعك حول هذه الأقسام.</span></div>
      </div>
    </div>
  </div>

  <div class="mt-2">
    <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-content-save-outline"></i> حفظ الصفحة</button>
    <a href="landing" class="btn btn-outline-secondary">إلغاء</a>
  </div>
</form>

<script>
window.OJL_TYPES = <?php echo json_encode(array_map(function ($t) { return ['label' => $t[0], 'icon' => $t[1], 'desc' => $t[2], 'fields' => $t[3], 'items' => $t[4]]; }, landingSectionTypes()), JSON_UNESCAPED_UNICODE) ?>;
window.OJL_FORMS = <?php echo json_encode($forms, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="js/landing.js?v=3"></script>
