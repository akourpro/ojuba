<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
storeRequireModule();
storeEnsureTables();
global $con;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$id = (int) ($_GET['id'] ?? 0);
$row = null;
if ($id) {
  $q = $con->prepare("SELECT * FROM store_themes WHERE id = ?");
  $q->execute([$id]);
  $row = $q->fetch(PDO::FETCH_ASSOC);
  if (!$row) {
    sweet("error", "خطأ", "القالب غير موجود", "themestore");
    exit;
  }
}
$activities = ['company' => 'شركة / مؤسسة', 'tech_company' => 'شركة تقنية / منتج', 'consulting_company' => 'استشارات / خدمات مهنية',
  'blog' => 'مدونة / أخبار', 'personal_portfolio' => 'معرض أعمال شخصي', 'other' => 'أخرى'];
$errors = [];
$notes = [];

if (isset($_POST['submit'])) {
  $csrf->verify();
  $f = [
    'name' => formClean($_POST['name'] ?? '', 190),
    'name_en' => formClean($_POST['name_en'] ?? '', 190),
    'description' => formClean($_POST['description'] ?? '', 1000),
    'description_en' => formClean($_POST['description_en'] ?? '', 1000),
    'author' => formClean($_POST['author'] ?? '', 190),
    'author_url' => landingUrl($_POST['author_url'] ?? ''),
    'demo_url' => landingUrl($_POST['demo_url'] ?? ''),
    'activity_type' => array_key_exists($_POST['activity_type'] ?? '', $activities) ? $_POST['activity_type'] : ($row['activity_type'] ?? 'other'),
    'min_script' => preg_replace('/[^0-9.]/', '', (string) ($_POST['min_script'] ?? '')),
    'changelog' => formClean($_POST['changelog'] ?? '', 3000),
    'featured' => !empty($_POST['featured']) ? 1 : 0,
    'ordering' => (int) ($_POST['ordering'] ?? 0),
    'status' => ($_POST['status'] ?? 'active') === 'hidden' ? 'hidden' : 'active',
  ];
  $slug = $row ? $row['slug'] : themeSlugify($_POST['slug'] ?? '');
  $zipInfo = null;
  $hasZip = !empty($_FILES['zipfile']['tmp_name']) && is_uploaded_file($_FILES['zipfile']['tmp_name']);

  if ($hasZip) {
    if (strtolower(pathinfo($_FILES['zipfile']['name'], PATHINFO_EXTENSION)) !== 'zip' || filesize($_FILES['zipfile']['tmp_name']) > 20 * 1024 * 1024) {
      $errors[] = 'يجب أن يكون الملف ZIP بحجم أقصى 20 ميجابايت';
    } else {
      $st = themeZipStage($_FILES['zipfile']['tmp_name'], $_FILES['zipfile']['name'], $slug);
      if (!$st['ok']) {
        $errors[] = $st['error'];
      } else {
        $j = $st['json'];
        if ($slug === '') {
          $slug = $st['slug'];
        }
        $data = is_array($j['data'] ?? null) ? $j['data'] : [];
        $version = preg_replace('/[^0-9a-zA-Z.-]/', '', (string) ($j['version'] ?? ''));
        if ($version === '') {
          $version = $row ? $row['version'] : '1.0.0';
          $notes[] = 'لا يوجد مفتاح "version" في theme.json — استُخدم ' . $version . '. أضفه للقالب حتى تكتشف المواقع التحديثات.';
        } elseif ($row && version_compare($version, $row['version'], '<=')) {
          $notes[] = 'رقم الإصدار (' . $version . ') ليس أعلى من المنشور (' . $row['version'] . ') — المواقع المثبَّت بها القالب لن ترى تحديثاً.';
        }
        // الحقول الفارغة تأخذ قيمها من theme.json
        $f['name'] = $f['name'] ?: formClean($data['name'] ?? ($j['name'] ?? $slug), 190);
        $f['description'] = $f['description'] ?: formClean($data['description'] ?? '', 1000);
        $f['author'] = $f['author'] ?: formClean($data['design'] ?? '', 190);
        $f['author_url'] = $f['author_url'] ?: landingUrl($data['url'] ?? '');
        if (empty($_POST['activity_type']) && !empty($j['activity_type']) && isset($activities[$j['activity_type']])) {
          $f['activity_type'] = $j['activity_type'];
        }
        $f['min_script'] = $f['min_script'] ?: preg_replace('/[^0-9.]/', '', (string) ($j['requires'] ?? ''));
        $langs = is_array($j['languages'] ?? null) ? array_values(array_intersect(['ar', 'en'], $j['languages'])) : ['ar', 'en'];
        $mods = is_array($j['modules'] ?? null) ? array_map('boolval', $j['modules']) : [];
        $build = storeBuildZip($st['root'], $slug, $version);
        $shot = '';
        $sp = $st['root'] . '/screenshot.png';
        if (is_file($sp) && filesize($sp) > 1024) {
          $shot = $slug . '-' . $version . '-' . substr(md5_file($sp), 0, 8) . '.png';
          @copy($sp, storeFilesDir('shots') . $shot);
        }
        themeRrmdir($st['staging']);
        if (!$build['ok']) {
          $errors[] = $build['error'];
        } else {
          $zipInfo = ['version' => $version, 'languages' => implode(',', $langs ?: ['ar', 'en']), 'modules' => json_encode($mods),
            'zip_file' => $build['file'], 'zip_sha256' => $build['sha256'], 'zip_size' => $build['size'], 'screenshot' => $shot];
          foreach ($st['warnings'] as $w) {
            $notes[] = $w;
          }
        }
      }
    }
  } elseif (!$row) {
    $errors[] = 'ارفع ملف ZIP للقالب';
  }

  // صورة عرض مخصّصة (اختيارية) تتقدّم على screenshot.png
  if (!$errors && !empty($_FILES['shot']['tmp_name']) && is_uploaded_file($_FILES['shot']['tmp_name'])) {
    $info = @getimagesize($_FILES['shot']['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? '';
    if ($ext === '' || filesize($_FILES['shot']['tmp_name']) > 5 * 1024 * 1024) {
      $errors[] = 'صورة العرض يجب أن تكون PNG أو JPG أو WebP بحجم أقصى 5 ميجابايت';
    } else {
      $name = $slug . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
      move_uploaded_file($_FILES['shot']['tmp_name'], storeFilesDir('shots') . $name);
      $zipInfo = ($zipInfo ?? []) + [];
      $zipInfo['screenshot'] = $name;
    }
  }

  if (!$errors && $slug === '') {
    $errors[] = 'المعرّف (slug) مطلوب — أحرف إنجليزية وأرقام وشرطة';
  }
  if (!$errors && !$row) {
    $q = $con->prepare("SELECT id FROM store_themes WHERE slug = ?");
    $q->execute([$slug]);
    if ($q->fetch()) {
      $errors[] = 'يوجد قالب بنفس المعرّف (' . $slug . ') — افتحه وارفع إصداراً جديداً بدل إنشاء قالب آخر.';
    }
  }
  if (!$errors && $f['name'] === '') {
    $errors[] = 'اسم القالب مطلوب';
  }

  if (!$errors) {
    $now = date('Y-m-d H:i:s');
    $cols = $f + ($zipInfo ?: []);
    if (isset($zipInfo['zip_file']) && $row && $row['zip_file'] && $row['zip_file'] !== $zipInfo['zip_file']) {
      @unlink(getpath() . 'files/themestore/zips/' . basename($row['zip_file']));
    }
    if (isset($zipInfo['screenshot']) && $zipInfo['screenshot'] === '' && $row) {
      unset($cols['screenshot']); // ZIP بلا صورة حقيقية: نُبقي الصورة السابقة
    }
    if ($row) {
      $cols['updated_at'] = $now;
      $set = implode(', ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($cols)));
      $con->prepare("UPDATE store_themes SET $set WHERE id = ?")->execute(array_merge(array_values($cols), [$id]));
    } else {
      $cols['slug'] = $slug;
      $cols['created_at'] = $now;
      $cols['updated_at'] = $now;
      $con->prepare("INSERT INTO store_themes (`" . implode('`, `', array_keys($cols)) . "`) VALUES (" . rtrim(str_repeat('?, ', count($cols)), ', ') . ")")->execute(array_values($cols));
      $id = (int) $con->lastInsertId();
    }
    logAction('themestore_save', ($row ? 'تحديث قالب بالسجل: ' : 'نشر قالب بالسجل: ') . $slug . ($zipInfo['version'] ?? ''));
    if ($notes) {
      sweet("warning", "تم الحفظ مع ملاحظات", implode("\n", $notes), "themestore");
    } else {
      sweet("success", "تم", $zipInfo ? "تم نشر الإصدار " . $zipInfo['version'] . " بنجاح" : "تم الحفظ", "themestore");
    }
    exit;
  }
  $row = array_merge($row ?: [], $f, ['slug' => $slug]);
}
$v = function ($k, $d = '') use ($row, $h) { return $h($row[$k] ?? $d); };
?>
<title><?php echo $id ? 'تعديل قالب: ' . $h($row['name'] ?? '') : 'نشر قالب جديد' ?></title>
<?php if ($errors): ?><div class="alert alert-danger"><?php echo implode('<br>', array_map($h, $errors)) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <?php $csrf->input(); ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card mb-4">
        <h5 class="card-header"><?php echo $id ? 'تعديل قالب' : 'نشر قالب جديد' ?></h5>
        <div class="card-body">
          <div class="mb-4">
            <label class="form-label"><?php echo $id ? 'إصدار جديد (ZIP) — اختياري' : 'ملف القالب (ZIP)' ?></label>
            <input type="file" class="form-control" name="zipfile" accept=".zip,application/zip" <?php echo $id ? '' : 'required' ?>>
            <small class="text-muted">يُفحص بنفس فحوصات استيراد القوالب (لا PHP، لا ملفات خادم). الاسم والوصف والإصدار والوحدات تُقرأ من <code>theme.json</code> إن تُركت الحقول فارغة.</small>
          </div>
          <div class="row g-3">
            <div class="col-md-6"><div class="form-floating form-floating-outline">
              <input type="text" class="form-control" name="slug" dir="ltr" value="<?php echo $v('slug') ?>" placeholder="slug" <?php echo $id ? 'readonly' : '' ?> pattern="[a-zA-Z0-9_-]*">
              <label>المعرّف (slug) <sup>(اختياري)</sup></label></div>
              <small class="text-muted"><?php echo $id ? 'ثابت — هو اسم مجلد القالب في المواقع' : 'يصبح اسم مجلد القالب بالمواقع. يُؤخذ من اسم المجلد داخل ZIP إن تُرك فارغاً.' ?></small></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline">
              <select class="form-select" name="activity_type"><option value="">تلقائي (من theme.json)</option><?php foreach ($activities as $k => $l): ?><option value="<?php echo $k ?>" <?php echo ($row['activity_type'] ?? '') === $k ? 'selected' : '' ?>><?php echo $l ?></option><?php endforeach; ?></select>
              <label>نوع النشاط</label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="name" value="<?php echo $v('name') ?>" placeholder="الاسم"><label>اسم القالب <sup>(عربي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="name_en" value="<?php echo $v('name_en') ?>" placeholder="Name"><label>اسم القالب <sup>(انجليزي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><textarea class="form-control" name="description" style="height:110px" placeholder="الوصف"><?php echo $v('description') ?></textarea><label>الوصف <sup>(عربي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><textarea class="form-control" name="description_en" style="height:110px" placeholder="Description"><?php echo $v('description_en') ?></textarea><label>الوصف <sup>(انجليزي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="url" class="form-control" name="demo_url" dir="ltr" value="<?php echo $v('demo_url') ?>" placeholder="https://"><label>رابط التجربة الحيّة <sup>(اختياري)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="min_script" dir="ltr" value="<?php echo $v('min_script') ?>" placeholder="1.2.0"><label>أقل إصدار سكربت <sup>(اختياري)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="author" value="<?php echo $v('author') ?>" placeholder="المصمم"><label>المصمم <sup>(اختياري)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="url" class="form-control" name="author_url" dir="ltr" value="<?php echo $v('author_url') ?>" placeholder="https://"><label>موقع المصمم <sup>(اختياري)</sup></label></div></div>
            <div class="col-12"><div class="form-floating form-floating-outline"><textarea class="form-control" name="changelog" style="height:100px" placeholder="ما الجديد"><?php echo $v('changelog') ?></textarea><label>ما الجديد في هذا الإصدار <sup>(اختياري)</sup></label></div></div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card mb-4"><div class="card-body">
        <h6>النشر</h6>
        <?php if ($id): ?><p class="mb-2">الإصدار المنشور: <b dir="ltr"><?php echo $v('version') ?></b> · <?php echo number_format((int) ($row['downloads'] ?? 0)) ?> تنزيل</p><?php endif; ?>
        <div class="form-floating form-floating-outline mb-3"><select class="form-select" name="status"><option value="active">منشور في الفهرس</option><option value="hidden" <?php echo ($row['status'] ?? '') === 'hidden' ? 'selected' : '' ?>>مخفي</option></select><label>الحالة</label></div>
        <div class="form-floating form-floating-outline mb-3"><input type="number" class="form-control" name="ordering" value="<?php echo $v('ordering', '0') ?>"><label>الترتيب</label></div>
        <label class="switch"><input type="checkbox" class="switch-input" name="featured" value="1" <?php echo !empty($row['featured']) ? 'checked' : '' ?>><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label">قالب مميّز (يظهر أولاً)</span></label>
      </div></div>
      <div class="card mb-4"><div class="card-body">
        <h6>صورة العرض</h6>
        <?php if (!empty($row['screenshot'])): ?><img src="<?php echo $h(rtrim($site['site_url'], '/') . '/files/themestore/shots/' . $row['screenshot']) ?>" alt="" class="w-100 mb-3" style="border-radius:10px;border:1px solid rgba(0,0,0,.08)"><?php endif; ?>
        <input type="file" class="form-control" name="shot" accept="image/png,image/jpeg,image/webp">
        <small class="text-muted">اختياري — يُستخدم <code>screenshot.png</code> من داخل القالب تلقائياً.</small>
      </div></div>
    </div>
  </div>
  <div class="d-flex gap-2">
    <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-cloud-upload-outline"></i> <?php echo $id ? 'حفظ' : 'نشر القالب' ?></button>
    <a href="themestore" class="btn btn-outline-secondary">رجوع</a>
  </div>
</form>
