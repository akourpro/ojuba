<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
formsRequireModule();

if (!formsTableExists()) {
  sweet("error", "الوحدة غير جاهزة", "جداول النماذج غير مُجهَّزة بعد، شغّل الترحيل أولاً من صفحة النماذج.", "forms");
  exit;
}

$id = numer($_GET['id'] ?? 0);
$isNew = !$id;
$form = null;
if (!$isNew) {
  dbSelect('forms', '*', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    sweet("error", "خطأ", "النموذج غير موجود", "forms");
    exit;
  }
  $form = formDecodeRow($rows[0]);
}

if (isset($_POST['submit'])) {
  $csrf->verify();
  $name = formClean($_POST['name'] ?? '', 190);
  $nameEn = formClean($_POST['name_en'] ?? '', 190);
  $intro = formClean($_POST['intro'] ?? '', 2000);
  $introEn = formClean($_POST['intro_en'] ?? '', 2000);
  $status = (($_POST['status'] ?? 'active') === 'disabled') ? 'disabled' : 'active';
  $slug = formSlug($_POST['slug'] ?? '');
  if ($slug === '') {
    $slug = formSlug($nameEn) ?: 'form-' . substr(bin2hex(random_bytes(3)), 0, 6);
  }
  $fields = formsSanitizeFields(json_decode((string) ($_POST['fields'] ?? '[]'), true));
  $settings = formsSanitizeSettings($_POST['settings'] ?? []);

  $err = '';
  if ($name === '' && $nameEn === '') {
    $err = 'اكتب اسم النموذج';
  } elseif (!$fields) {
    $err = 'أضف حقلاً واحداً على الأقل';
  } else {
    dbSelect('forms', 'id', 'WHERE slug = ? AND id != ? LIMIT 1', [$slug, (int) $id]);
    if ($countrows > 0) {
      $err = 'الرابط المختصر (slug) مستخدم في نموذج آخر';
    }
  }

  if ($err !== '') {
    sweet("error", "تعذّر الحفظ", $err);
    // إبقاء ما كتبه المستخدم
    $form = array_merge($form ?? [], ['name' => $name, 'name_en' => $nameEn, 'intro' => $intro, 'intro_en' => $introEn, 'slug' => $slug, 'status' => $status, 'fields' => $fields, 'settings' => $settings]);
  } else {
    $now = date('Y-m-d H:i:s');
    $fj = json_encode($fields, JSON_UNESCAPED_UNICODE);
    $sj = json_encode($settings, JSON_UNESCAPED_UNICODE);
    if ($isNew) {
      $id = dbInsert('forms', 'name, name_en, slug, intro, intro_en, fields, settings, status, date, updated', [$name, $nameEn, $slug, $intro, $introEn, $fj, $sj, $status, $now, $now]);
      logAction('form_create', 'إنشاء نموذج: ' . $name);
    } else {
      dbUpdate('forms', 'name = ?, name_en = ?, slug = ?, intro = ?, intro_en = ?, fields = ?, settings = ?, status = ?, updated = ?', [$name, $nameEn, $slug, $intro, $introEn, $fj, $sj, $status, $now, (int) $id], 'WHERE id = ? LIMIT 1');
      logAction('form_update', 'تعديل نموذج: ' . $name);
    }
    sweet("success", "تم الحفظ", "حُفظ النموذج بنجاح", "forms/" . (int) $id . "/edit");
    exit;
  }
}

$f = $form ?? ['name' => '', 'name_en' => '', 'slug' => '', 'intro' => '', 'intro_en' => '', 'status' => 'active', 'fields' => [], 'settings' => formsSanitizeSettings([])];
$s = $f['settings'];
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };

// القوائم البريدية (للإضافة التلقائية)
$lists = [];
if (moduleEnabled('mailing')) {
  try {
    dbSelect('email_lists', 'id, name', 'ORDER BY id DESC');
    if ($countrows > 0) $lists = $rows;
  } catch (\Throwable $e) {}
}
$types = formFieldTypes();
$langMode = $site['language_mode'] ?? 'both';
?>
<title><?php echo $isNew ? 'نموذج جديد' : 'تعديل النموذج' ?></title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">النماذج /</span> <?php echo $isNew ? 'نموذج جديد' : 'تعديل النموذج' ?></h4>

<form method="post" id="ojfEditor" class="ojfb" data-lang-mode="<?php echo $h($langMode) ?>" data-site="<?php echo $h($site['site_url']) ?>">
  <?php $csrf->input(); ?>
  <input type="hidden" name="fields" id="ojfFields" value="<?php echo $h(json_encode($f['fields'], JSON_UNESCAPED_UNICODE)) ?>">

  <div class="row g-4">
    <div class="col-xl-7">
      <div class="card mb-4">
        <h5 class="card-header">معلومات النموذج</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="name" id="ojfName" value="<?php echo $h($f['name']) ?>" placeholder="اسم النموذج" required>
                <label>اسم النموذج <sup>(عربي)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="name_en" value="<?php echo $h($f['name_en']) ?>" placeholder="Form name" dir="ltr">
                <label>اسم النموذج <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="intro" style="height:90px" placeholder="مقدمة قصيرة"><?php echo $h($f['intro']) ?></textarea>
                <label>مقدمة تظهر أعلى النموذج <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="intro_en" style="height:90px" placeholder="Short intro" dir="ltr"><?php echo $h($f['intro_en']) ?></textarea>
                <label>المقدمة <sup>(انجليزي)</sup></label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h5 class="mb-0">الحقول</h5>
          <?php if ($isNew): ?>
          <div class="d-flex align-items-center gap-2">
            <label class="small text-muted mb-0" for="ojfPreset">ابدأ من قالب:</label>
            <select class="form-select form-select-sm" id="ojfPreset" style="width:auto">
              <option value="">— اختر —</option>
              <option value="contact">نموذج تواصل</option>
              <option value="quote">طلب عرض سعر</option>
              <option value="event">تسجيل في فعالية</option>
              <option value="job">طلب توظيف</option>
              <option value="survey">استبيان رضا</option>
            </select>
          </div>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div class="ojfb-list" id="ojfList" aria-live="polite"></div>
          <div class="ojfb-empty" id="ojfEmpty">
            <i class="mdi mdi-form-textbox"></i>
            <p>لا توجد حقول بعد — أضف حقلاً من الأزرار بالأسفل، أو اختر قالب بداية.</p>
          </div>
          <div class="ojfb-add">
            <span class="ojfb-add-title">إضافة حقل:</span>
            <?php
            $icons = ['text' => 'mdi-form-textbox', 'email' => 'mdi-email-outline', 'tel' => 'mdi-phone-outline', 'number' => 'mdi-numeric', 'url' => 'mdi-link-variant', 'textarea' => 'mdi-text-long', 'select' => 'mdi-form-dropdown', 'radio' => 'mdi-radiobox-marked', 'checkbox' => 'mdi-checkbox-marked-outline', 'date' => 'mdi-calendar-outline', 'file' => 'mdi-paperclip', 'consent' => 'mdi-check-decagram-outline', 'heading' => 'mdi-format-header-pound', 'step' => 'mdi-page-next-outline'];
            foreach ($types as $t => $info): ?>
              <button type="button" class="btn btn-sm btn-outline-secondary ojfb-type" data-type="<?php echo $t ?>"><i class="mdi <?php echo $icons[$t] ?? 'mdi-plus' ?>"></i> <?php echo $info[0] ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">بعد الإرسال</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[submit]" value="<?php echo $h($s['submit']) ?>" placeholder="إرسال">
                <label>نص زر الإرسال <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[submit_en]" value="<?php echo $h($s['submit_en']) ?>" placeholder="Submit" dir="ltr">
                <label>نص الزر <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[success]" style="height:80px" placeholder="تم استلام طلبك"><?php echo $h($s['success']) ?></textarea>
                <label>رسالة النجاح <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[success_en]" style="height:80px" placeholder="Thank you!" dir="ltr"><?php echo $h($s['success_en']) ?></textarea>
                <label>رسالة النجاح <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <div class="col-12">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[redirect]" value="<?php echo $h($s['redirect']) ?>" placeholder="https://" dir="ltr">
                <label>تحويل الزائر لرابط بعد الإرسال بدل الرسالة <sup>(اختياري)</sup></label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">الإغلاق والخطوات</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="number" min="0" class="form-control" name="settings[max_entries]" value="<?php echo $s['max_entries'] ? (int) $s['max_entries'] : '' ?>" placeholder="0">
                <label>أغلق النموذج بعد هذا العدد من الردود <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="datetime-local" class="form-control" name="settings[close_at]" value="<?php echo $h($s['close_at']) ?>">
                <label>أغلق النموذج في هذا الموعد <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[closed]" style="height:80px" placeholder="انتهى التسجيل"><?php echo $h($s['closed']) ?></textarea>
                <label>الرسالة بعد الإغلاق <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[closed_en]" style="height:80px" placeholder="Registration is closed" dir="ltr"><?php echo $h($s['closed_en']) ?></textarea>
                <label>رسالة الإغلاق <sup>(انجليزي)</sup></label>
              </div>
            </div>
            <?php if (!$isNew && ($reason = formClosedReason($f)) !== ''): ?>
            <div class="col-12"><div class="alert alert-warning mb-0"><i class="mdi mdi-lock-outline"></i> النموذج مغلق الآن <?php echo $reason === 'date' ? 'لأن موعد الإغلاق مرّ' : 'لأنه وصل للحد الأقصى من الردود' ?> — يرى الزوار رسالة الإغلاق بدلاً منه.</div></div>
            <?php endif; ?>
            <div class="col-12"><small class="text-muted"><i class="mdi mdi-page-next-outline"></i> لتقسيم النموذج إلى خطوات أضف حقل «فاصل خطوة» حيث تريد بدء خطوة جديدة، وعنوانه يظهر أعلى الخطوة.</small></div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[step_next]" value="<?php echo $h($s['step_next']) ?>" placeholder="التالي">
                <label>نص زر الانتقال للخطوة التالية <sup>(اختياري)</sup></label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[step_next_en]" value="<?php echo $h($s['step_next_en']) ?>" placeholder="Next" dir="ltr">
                <label>زر التالي <sup>(انجليزي)</sup></label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">الإشعارات والربط</h5>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-12">
              <div class="form-floating form-floating-outline">
                <input type="text" class="form-control" name="settings[notify]" value="<?php echo $h($s['notify']) ?>" placeholder="you@example.com" dir="ltr">
                <label>أرسل كل رد إلى هذا البريد <sup>(اختياري — افصل بين العناوين بفاصلة)</sup></label>
              </div>
              <?php if (empty($site['smtp_host'])): ?><small class="text-warning d-block mt-1"><i class="mdi mdi-alert-outline"></i> إعدادات البريد (SMTP) غير مضبوطة بعد من صفحة الإعدادات، فلن تُرسل الإشعارات.</small><?php endif; ?>
            </div>
            <div class="col-md-6">
              <label class="switch switch-primary">
                <input type="checkbox" class="switch-input" name="settings[notify_wa]" value="1" <?php echo $s['notify_wa'] ? 'checked' : '' ?>>
                <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
                <span class="switch-label">إشعار واتساب لرقم الموقع</span>
              </label>
            </div>
            <div class="col-md-6">
              <label class="switch switch-primary">
                <input type="checkbox" class="switch-input" name="settings[autoreply]" value="1" id="ojfAuto" <?php echo $s['autoreply'] ? 'checked' : '' ?>>
                <span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span>
                <span class="switch-label">رد تلقائي بالبريد للزائر</span>
              </label>
            </div>
            <div class="col-12 ojfb-auto" <?php echo $s['autoreply'] ? '' : 'hidden' ?>>
              <div class="form-floating form-floating-outline mb-3">
                <input type="text" class="form-control" name="settings[autoreply_subject]" value="<?php echo $h($s['autoreply_subject']) ?>" placeholder="شكراً لتواصلك">
                <label>عنوان الرد التلقائي</label>
              </div>
              <div class="form-floating form-floating-outline">
                <textarea class="form-control" name="settings[autoreply_body]" style="height:120px" placeholder="مرحباً {name}..."><?php echo $h($s['autoreply_body']) ?></textarea>
                <label>نص الرد التلقائي</label>
              </div>
              <small class="text-muted d-block mt-1">يُرسل لأول حقل «بريد إلكتروني» في النموذج. يمكنك إدراج قيمة أي حقل بكتابة معرّفه بين قوسين، مثل <code dir="ltr">{name}</code>.</small>
            </div>
            <?php if ($lists): ?>
            <div class="col-12">
              <div class="form-floating form-floating-outline">
                <select class="form-select" name="settings[list_id]">
                  <option value="0">— لا تُضِف —</option>
                  <?php foreach ($lists as $l): ?>
                    <option value="<?php echo (int) $l['id'] ?>" <?php echo (int) $s['list_id'] === (int) $l['id'] ? 'selected' : '' ?>><?php echo $h(unescapeSafe($l['name'])) ?></option>
                  <?php endforeach; ?>
                </select>
                <label>أضف بريد المرسل تلقائياً إلى قائمة بريدية</label>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <h5 class="card-header">النشر والتضمين</h5>
        <div class="card-body">
          <div class="row g-4">
          <div class="col-md-5">
          <div class="form-floating form-floating-outline mb-3">
            <select class="form-select" name="status">
              <option value="active" <?php echo $f['status'] === 'active' ? 'selected' : '' ?>>مفعّل</option>
              <option value="disabled" <?php echo $f['status'] === 'disabled' ? 'selected' : '' ?>>معطّل</option>
            </select>
            <label>الحالة</label>
          </div>
          <div class="form-floating form-floating-outline mb-1">
            <input type="text" class="form-control" name="slug" id="ojfSlug" value="<?php echo $h($f['slug']) ?>" placeholder="quote-request" dir="ltr" pattern="[a-z0-9-]*">
            <label>الرابط المختصر (slug)</label>
          </div>
          <small class="text-muted d-block mb-3">أحرف إنجليزية صغيرة وأرقام وشرطة. يُولَّد تلقائياً إن تركته فارغاً.</small>
          <?php if (!$isNew): ?>
            <a href="forms/<?php echo (int) $id ?>/entries" class="btn btn-outline-primary w-100"><i class="mdi mdi-inbox-arrow-down-outline"></i> عرض الردود</a>
          <?php endif; ?>
          </div>
          <div class="col-md-7">

          <div class="ojfb-embed" id="ojfEmbed">
            <div class="ojfb-embed-row">
              <span>داخل أي صفحة أو مقال</span>
              <button type="button" class="btn btn-sm btn-outline-primary oj-copy" data-copy-from="code1" dir="ltr"><i class="mdi mdi-content-copy"></i> <code id="code1">[form:<?php echo $h($f['slug'] ?: 'slug') ?>]</code></button>
            </div>
            <div class="ojfb-embed-row">
              <span>داخل ملف قالب Twig</span>
              <button type="button" class="btn btn-sm btn-outline-secondary oj-copy" data-copy-from="code2" dir="ltr"><i class="mdi mdi-content-copy"></i> <code id="code2">{{ form('<?php echo $h($f['slug'] ?: 'slug') ?>') }}</code></button>
            </div>
            <div class="ojfb-embed-row">
              <span>رابط مستقل</span>
              <?php if (!$isNew): ?>
                <a class="btn btn-sm btn-outline-secondary" href="../f/<?php echo $h($f['slug']) ?>" target="_blank" rel="noopener" dir="ltr"><i class="mdi mdi-open-in-new"></i> /f/<span class="ojfb-slug"><?php echo $h($f['slug']) ?></span></a>
              <?php else: ?>
                <span class="small text-muted" dir="ltr">/f/<span class="ojfb-slug">slug</span></span>
              <?php endif; ?>
            </div>
          </div>
          </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-5">
      <div class="card ojfb-pv-card" id="ojfPreviewCard">
        <div class="card-header ojfb-pv-head">
          <h5 class="mb-0"><i class="mdi mdi-eye-outline"></i> معاينة مباشرة</h5>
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
            <button type="button" class="ojfb-seg-btn" data-pv-theme title="خلفية فاتحة/داكنة" aria-label="تبديل خلفية المعاينة"><i class="mdi mdi-theme-light-dark"></i></button>
          </div>
        </div>
        <div class="ojfb-pv-stage" id="ojfPreviewStage">
          <div class="ojfb-pv-frame" id="ojfPreviewBox"><iframe id="ojfPreview" title="معاينة النموذج" tabindex="-1"></iframe></div>
        </div>
        <div class="ojfb-pv-foot"><i class="mdi mdi-gesture-tap"></i> اضغط أي حقل في المعاينة لتعديله. الشكل النهائي يأخذ خط وألوان قالب موقعك.</div>
      </div>
    </div>
  </div>

  <div class="mt-2">
    <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-content-save-outline"></i> حفظ النموذج</button>
    <a href="forms" class="btn btn-outline-secondary">إلغاء</a>
  </div>
</form>

<script>window.OJF_UI = <?php $ojfUi = []; foreach (['ar', 'en'] as $l) { foreach (['choose', 'files', 'submit', 'required'] as $k) { $ojfUi[$l][$k] = formsUiText($k, $l); } } echo json_encode($ojfUi, JSON_UNESCAPED_UNICODE) ?>;</script>
<script>window.OJF_TYPES = <?php echo json_encode(array_map(function ($v) { return ['label' => $v[0], 'options' => $v[2]]; }, $types), JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="js/forms.js?v=4"></script>
