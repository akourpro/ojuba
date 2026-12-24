<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
pluginStoreRequireModule();
pluginStoreEnsureTables();
global $con;
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$id = (int) ($_GET['id'] ?? 0);
$row = null;
if ($id) {
  $q = $con->prepare("SELECT * FROM store_plugins WHERE id = ?");
  $q->execute([$id]);
  $row = $q->fetch(PDO::FETCH_ASSOC);
  if (!$row) {
    sweet("error", "خطأ", "الإضافة غير موجودة", "pluginstore");
    exit;
  }
}
$cats = pluginStoreCategories();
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
    'homepage' => landingUrl($_POST['homepage'] ?? ''),
    'category' => array_key_exists($_POST['category'] ?? '', $cats) ? $_POST['category'] : ($row['category'] ?? 'other'),
    'min_script' => preg_replace('/[^0-9.]/', '', (string) ($_POST['min_script'] ?? '')),
    'min_php' => preg_replace('/[^0-9.]/', '', (string) ($_POST['min_php'] ?? '')),
    'changelog' => formClean($_POST['changelog'] ?? '', 3000),
    'featured' => !empty($_POST['featured']) ? 1 : 0,
    'ordering' => (int) ($_POST['ordering'] ?? 0),
    'status' => ($_POST['status'] ?? 'active') === 'hidden' ? 'hidden' : 'active',
  ];
  $slug = $row ? $row['slug'] : '';
  $zipInfo = null;
  $hasZip = !empty($_FILES['zipfile']['tmp_name']) && is_uploaded_file($_FILES['zipfile']['tmp_name']);

  if ($hasZip) {
    if (strtolower(pathinfo($_FILES['zipfile']['name'], PATHINFO_EXTENSION)) !== 'zip' || filesize($_FILES['zipfile']['tmp_name']) > 20 * 1024 * 1024) {
      $errors[] = 'يجب أن يكون الملف ZIP بحجم أقصى 20 ميجابايت';
    } else {
      $st = pluginZipStage($_FILES['zipfile']['tmp_name'], $slug);
      if (!$st['ok']) {
        $errors[] = $st['error'];
      } else {
        $j = $st['json'];
        $slug = $st['slug'];
        $version = preg_replace('/[^0-9a-zA-Z.-]/', '', (string) ($j['version'] ?? '')) ?: '1.0.0';
        if ($row && version_compare($version, $row['version'], '<=')) {
          $notes[] = 'رقم الإصدار (' . $version . ') ليس أعلى من المنشور (' . $row['version'] . ') — المواقع المثبَّت بها الإضافة لن ترى تحديثاً.';
        }
        $f['name'] = $f['name'] ?: formClean($j['name'] ?? $slug, 190);
        $f['name_en'] = $f['name_en'] ?: formClean($j['name_en'] ?? '', 190);
        $f['description'] = $f['description'] ?: formClean($j['description'] ?? '', 1000);
        $f['description_en'] = $f['description_en'] ?: formClean($j['description_en'] ?? '', 1000);
        $f['author'] = $f['author'] ?: formClean($j['author'] ?? '', 190);
        $f['author_url'] = $f['author_url'] ?: landingUrl($j['author_url'] ?? '');
        $f['homepage'] = $f['homepage'] ?: landingUrl($j['homepage'] ?? '');
        if (empty($_POST['category']) && isset($cats[$j['category'] ?? ''])) {
          $f['category'] = $j['category'];
        }
        $f['min_script'] = $f['min_script'] ?: preg_replace('/[^0-9.]/', '', (string) ($j['requires'] ?? ''));
        $f['min_php'] = $f['min_php'] ?: preg_replace('/[^0-9.]/', '', (string) ($j['requires_php'] ?? ''));
        $icon = '';
        $ip = (string) ($j['icon'] ?? '');
        if ($ip !== '' && !preg_match('/^mdi-/', $ip) && preg_match('/^[a-zA-Z0-9_\/.-]+\.(png|jpg|jpeg|webp)$/', $ip) && strpos($ip, '..') === false && is_file($st['root'] . '/' . $ip) && @getimagesize($st['root'] . '/' . $ip)) {
          $icon = $slug . '-' . substr(md5_file($st['root'] . '/' . $ip), 0, 10) . '.' . strtolower(pathinfo($ip, PATHINFO_EXTENSION));
          @copy($st['root'] . '/' . $ip, pluginStoreFilesDir('icons') . $icon);
        }
        $build = pluginStoreBuildZip($st['root'], $slug, $version);
        themeRrmdir($st['staging']);
        if (!$build['ok']) {
          $errors[] = $build['error'];
        } else {
          $zipInfo = ['version' => $version, 'zip_file' => $build['file'], 'zip_sha256' => $build['sha256'], 'zip_size' => $build['size']];
          if ($icon !== '') {
            $zipInfo['icon'] = $icon;
          }
          foreach ($st['warnings'] as $w) {
            $notes[] = $w;
          }
        }
      }
    }
  } elseif (!$row) {
    $errors[] = 'ارفع ملف ZIP للإضافة';
  }

  if (!$errors && !empty($_FILES['iconfile']['tmp_name']) && is_uploaded_file($_FILES['iconfile']['tmp_name'])) {
    $info = @getimagesize($_FILES['iconfile']['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? '';
    if ($ext === '' || filesize($_FILES['iconfile']['tmp_name']) > 2 * 1024 * 1024) {
      $errors[] = 'الأيقونة يجب أن تكون PNG أو JPG أو WebP بحجم أقصى 2 ميجابايت';
    } else {
      $name = $slug . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
      move_uploaded_file($_FILES['iconfile']['tmp_name'], pluginStoreFilesDir('icons') . $name);
      $zipInfo = $zipInfo ?? [];
      $zipInfo['icon'] = $name;
    }
  }

  if (!$errors && !$row) {
    $q = $con->prepare("SELECT id FROM store_plugins WHERE slug = ?");
    $q->execute([$slug]);
    if ($q->fetch()) {
      $errors[] = 'توجد إضافة بنفس المعرّف (' . $slug . ') — افتحها وارفع إصداراً جديداً بدل إنشاء إضافة أخرى.';
    }
  }
  if (!$errors && $f['name'] === '') {
    $errors[] = 'اسم الإضافة مطلوب';
  }

  if (!$errors) {
    $now = date('Y-m-d H:i:s');
    $cols = $f + ($zipInfo ?: []);
    if (isset($zipInfo['zip_file']) && $row && $row['zip_file'] && $row['zip_file'] !== $zipInfo['zip_file']) {
      @unlink(getpath() . 'files/pluginstore/zips/' . basename($row['zip_file']));
    }
    if ($row) {
      $cols['updated_at'] = $now;
      $set = implode(', ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($cols)));
      $con->prepare("UPDATE store_plugins SET $set WHERE id = ?")->execute(array_merge(array_values($cols), [$id]));
    } else {
      $cols['slug'] = $slug;
      $cols['created_at'] = $now;
      $cols['updated_at'] = $now;
      $con->prepare("INSERT INTO store_plugins (`" . implode('`, `', array_keys($cols)) . "`) VALUES (" . rtrim(str_repeat('?, ', count($cols)), ', ') . ")")->execute(array_values($cols));
      $id = (int) $con->lastInsertId();
    }
    logAction('pluginstore_save', ($row ? 'تحديث إضافة بالسجل: ' : 'نشر إضافة بالسجل: ') . $slug . ' ' . ($zipInfo['version'] ?? ''));
    if ($notes) {
      sweet("warning", "تم الحفظ مع ملاحظات", implode("\n", $notes), "pluginstore");
    } else {
      sweet("success", "تم", isset($zipInfo['version']) ? "تم نشر الإصدار " . $zipInfo['version'] . " بنجاح" : "تم الحفظ", "pluginstore");
    }
    exit;
  }
  $row = array_merge($row ?: [], $f, ['slug' => $slug]);
}
$v = function ($k, $d = '') use ($row, $h) { return $h($row[$k] ?? $d); };
?>
<title><?php echo $id ? 'تعديل إضافة: ' . $h($row['name'] ?? '') : 'نشر إضافة جديدة' ?></title>
<?php if ($errors): ?><div class="alert alert-danger"><?php echo implode('<br>', array_map($h, $errors)) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <?php $csrf->input(); ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card mb-4">
        <h5 class="card-header"><?php echo $id ? 'تعديل إضافة' : 'نشر إضافة جديدة' ?></h5>
        <div class="card-body">
          <div class="alert alert-warning small"><i class="mdi mdi-shield-alert-outline"></i> الإضافة كود PHP سيعمل بكامل الصلاحيات على كل موقع يثبّتها. <b>راجع الكود سطراً سطراً قبل النشر</b>، ولا تنشر إضافة لا تثق بمطوّرها.</div>
          <div class="mb-4">
            <label class="form-label"><?php echo $id ? 'إصدار جديد (ZIP) — اختياري' : 'ملف الإضافة (ZIP)' ?></label>
            <input type="file" class="form-control" name="zipfile" accept=".zip,application/zip" <?php echo $id ? '' : 'required' ?>>
            <small class="text-muted">يُفحص (plugin.json، الملف الرئيسي، سطر OJUBA_BOOT بكل ملف PHP، أنواع الملفات). الاسم والوصف والإصدار والمتطلبات تُقرأ من <code>plugin.json</code> إن تُركت الحقول فارغة.</small>
          </div>
          <div class="row g-3">
            <div class="col-md-6"><div class="form-floating form-floating-outline">
              <input type="text" class="form-control" dir="ltr" value="<?php echo $v('slug') ?>" placeholder="slug" readonly>
              <label>المعرّف (slug)</label></div>
              <small class="text-muted">يُؤخذ من plugin.json ولا يتغيّر بعد النشر.</small></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline">
              <select class="form-select" name="category"><option value="">تلقائي (من plugin.json)</option><?php foreach ($cats as $k => $l): ?><option value="<?php echo $k ?>" <?php echo ($row['category'] ?? '') === $k ? 'selected' : '' ?>><?php echo $l ?></option><?php endforeach; ?></select>
              <label>التصنيف</label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="name" value="<?php echo $v('name') ?>" placeholder="الاسم"><label>اسم الإضافة <sup>(عربي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="name_en" value="<?php echo $v('name_en') ?>" placeholder="Name"><label>اسم الإضافة <sup>(انجليزي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><textarea class="form-control" name="description" style="height:110px" placeholder="الوصف"><?php echo $v('description') ?></textarea><label>الوصف <sup>(عربي)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><textarea class="form-control" name="description_en" style="height:110px" placeholder="Description"><?php echo $v('description_en') ?></textarea><label>الوصف <sup>(انجليزي)</sup></label></div></div>
            <div class="col-md-4"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="min_script" dir="ltr" value="<?php echo $v('min_script') ?>" placeholder="1.3.1"><label>أقل إصدار أُعجوبة</label></div></div>
            <div class="col-md-4"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="min_php" dir="ltr" value="<?php echo $v('min_php') ?>" placeholder="8.1"><label>أقل إصدار PHP</label></div></div>
            <div class="col-md-4"><div class="form-floating form-floating-outline"><input type="url" class="form-control" name="homepage" dir="ltr" value="<?php echo $v('homepage') ?>" placeholder="https://"><label>صفحة الإضافة <sup>(اختياري)</sup></label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="text" class="form-control" name="author" value="<?php echo $v('author') ?>" placeholder="المطوّر"><label>المطوّر</label></div></div>
            <div class="col-md-6"><div class="form-floating form-floating-outline"><input type="url" class="form-control" name="author_url" dir="ltr" value="<?php echo $v('author_url') ?>" placeholder="https://"><label>موقع المطوّر <sup>(اختياري)</sup></label></div></div>
            <div class="col-12"><div class="form-floating form-floating-outline"><textarea class="form-control" name="changelog" style="height:100px" placeholder="ما الجديد"><?php echo $v('changelog') ?></textarea><label>ما الجديد في هذا الإصدار <sup>(اختياري)</sup></label></div></div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card mb-4"><div class="card-body">
        <h6>النشر</h6>
        <?php if ($id): ?><p class="mb-2">الإصدار المنشور: <b dir="ltr"><?php echo $v('version') ?></b> · <?php echo number_format((int) ($row['downloads'] ?? 0)) ?> تنزيل</p><?php endif; ?>
        <div class="form-floating form-floating-outline mb-3"><select class="form-select" name="status"><option value="active">منشورة في الفهرس</option><option value="hidden" <?php echo ($row['status'] ?? '') === 'hidden' ? 'selected' : '' ?>>مخفية</option></select><label>الحالة</label></div>
        <div class="form-floating form-floating-outline mb-3"><input type="number" class="form-control" name="ordering" value="<?php echo $v('ordering', '0') ?>"><label>الترتيب</label></div>
        <label class="switch"><input type="checkbox" class="switch-input" name="featured" value="1" <?php echo !empty($row['featured']) ? 'checked' : '' ?>><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label">إضافة مميّزة (تظهر أولاً)</span></label>
      </div></div>
      <div class="card mb-4"><div class="card-body">
        <h6>الأيقونة</h6>
        <?php if (!empty($row['icon'])): ?><img src="<?php echo $h(rtrim($site['site_url'], '/') . '/files/pluginstore/icons/' . $row['icon']) ?>" alt="" class="mb-3" style="width:80px;height:80px;border-radius:18px;object-fit:cover"><?php endif; ?>
        <input type="file" class="form-control" name="iconfile" accept="image/png,image/jpeg,image/webp">
        <small class="text-muted">اختياري — مربعة (256×256 مثلاً). تُستخدم أيقونة الإضافة من plugin.json تلقائياً إن كانت صورة.</small>
      </div></div>
    </div>
  </div>
  <div class="d-flex gap-2">
    <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-cloud-upload-outline"></i> <?php echo $id ? 'حفظ' : 'نشر الإضافة' ?></button>
    <a href="pluginstore" class="btn btn-outline-secondary">رجوع</a>
  </div>
</form>
