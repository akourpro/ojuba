<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 function h($v)
{
  return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
} ?>
<?php
$id = numer($_GET['id'] ?? 0);
dbSelect("portfolio", "*", "WHERE id = ? LIMIT 1", [$id]);
if ($countrows === 0) {
  sweet("error", "خطأ", "السجل غير موجود", "portfolio");
  exit;
}
$row = $rows[0];
if (($row['status'] ?? '') === 'trash') {
    sweet("warning", "في سلة المحذوفات", "هذا العنصر في سلة المحذوفات. استعده أولاً لتعديله.", "trash");
    die();
}

if (isset($_POST['submit'])) {
  $csrf->verify();
  $name = safer($_POST['name'] ?? '');
  $name_en = safer($_POST['name_en'] ?? '');
  $description = $_POST['description'] ?? '';
  $description_en = $_POST['description_en'] ?? '';
  $slug = ojubaUniqueSlug('portfolio', $_POST['slug'] ?? '', [$_POST['name'] ?? '', $_POST['name_en'] ?? ''], $id, 'work');
  $image = $row['image'] ?? null;
  $countrows = 0;
  if ($countrows == 0) {
    if (!empty($_FILES['image']['name'])) {
      unlink('../../files/portfolio/' . $row['image']);
      up(genCode('portfolio', 'image', 'id', 12), 'image', '../../files/portfolio', 20);
      $image = $filename;
    }
    $url = safer($_POST['url'] ?? '');
    $icon = safer($_POST['icon'] ?? '');
    if (!empty($_POST['completion_date'])) {
      $completion_date = safer($_POST['completion_date'] ?? '');
    } else {
      $completion_date = null;
    }
    if (!empty($_POST['category']) and $_POST['category'] != "") {
      dbSelect("categories", "id", "WHERE id = ? LIMIT 1", [$_POST['category']]);
      if ($countrows == 1) {
        $category = safer($_POST['category']);
      } else {
        $category = null;
      }
    } else {
      $category = null;
    }
    $status = safer($_POST['status'] ?? '');

    $columns = "name = ?, name_en = ?, description = ?, description_en = ?, slug = ?, image = ?, url = ?, completion_date = ?, status = ?, category = ?";
    $values = [$name, $name_en, $description, $description_en, $slug, $image, $url, $completion_date, $status, $category, $id];
    if (portfolioIconColumnExists()) {
      $columns .= ", icon = ?";
      array_splice($values, count($values) - 1, 0, [$icon]);
    }
    if (portfolioGalleryColumnExists()) {
      // لقطات الشاشة: الإبقاء على المحفوظ ما عدا المحدد للحذف، ثم إلحاق المرفوع الجديد
      $gallery = portfolioGalleryList($row['gallery'] ?? '');
      $removeShots = array_map('basename', (array)($_POST['gallery_remove'] ?? []));
      foreach ($gallery as $k => $shot) {
        if (in_array($shot, $removeShots, true)) {
          @unlink('../../files/portfolio/' . $shot);
          unset($gallery[$k]);
        }
      }
      $gallery = array_values(array_merge($gallery, portfolioGalleryUpload('gallery', '../../files/portfolio')));
      $columns .= ", gallery = ?";
      array_splice($values, count($values) - 1, 0, [json_encode($gallery)]);
    }
    if (portfolioGalleryEnColumnExists()) {
      $galleryEn = portfolioGalleryList($row['gallery_en'] ?? '');
      $removeShotsEn = array_map('basename', (array)($_POST['gallery_en_remove'] ?? []));
      foreach ($galleryEn as $k => $shot) {
        if (in_array($shot, $removeShotsEn, true)) {
          @unlink('../../files/portfolio/' . $shot);
          unset($galleryEn[$k]);
        }
      }
      $galleryEn = array_values(array_merge($galleryEn, portfolioGalleryUpload('gallery_en', '../../files/portfolio')));
      $columns .= ", gallery_en = ?";
      array_splice($values, count($values) - 1, 0, [json_encode($galleryEn)]);
    }
    contentRevisionSave('portfolio', $row, ['name' => $name, 'name_en' => $name_en, 'description' => $description, 'description_en' => $description_en]);
    dbUpdate("portfolio", $columns, $values, "WHERE id = ? LIMIT 1");
    contentSlugChanged('portfolio', $row['slug'] ?? '', $slug);
    sweet("success", "تم", "تم التحديث بنجاح", "portfolio");
    exit;
  } else {
    sweet("error", "خطأ", "الرابط (slug) موجود مسبقاً");
  }
}
?>
<title>تعديل العمل</title>

<link rel="stylesheet" href="../css/summernote-lite.min.css">
<script src="../js/summernote-lite.min.js"></script>
<script src="../js/summernote-ar-AR.min.js"></script>
<link rel="stylesheet" href="../js/select2.css">
<script src="../js/select2.min.js"></script>


<div class="card mb-4">
  <h5 class="card-header">تعديل</h5>
  <form class="card-body" method="post" enctype="multipart/form-data" data-oj-content="portfolio" data-oj-item="<?php echo (int) $id ?>">
    <div class="row g-4">
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="name" value="<?php echo htmlspecialchars($row['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <label>اسم العمل</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="name_en" value="<?php echo htmlspecialchars($row['name_en'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <label>اسم العمل (انجليزي)</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <textarea class="form-control contents" name="description"><?php echo htmlspecialchars($row['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
          <label>وصف العمل</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <textarea class="form-control contents" name="description_en"><?php echo htmlspecialchars($row['description_en'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
          <label>وصف العمل (انجليزي)</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline text-center">
          <div class="position-relative d-inline-block">
            <img src="<?php echo !empty($row['image']) ? "../files/portfolio/" . htmlspecialchars($row['image'], ENT_QUOTES, 'UTF-8') : $site['site_url'] . 'files/images/placeholder.png'; ?>" alt="الصورة الحالية" class="img-thumbnail rounded" style="width: 180px; height: 180px; object-fit: cover;" id="preview-image">
            <label for="imageInput"
              class="btn btn-sm btn-primary position-absolute bottom-0 start-50 translate-middle-x mb-2">
              تغيير الصورة
            </label>
          </div>
          <input type="file" class="form-control d-none" id="imageInput" name="image" accept="image/*" onchange="previewSelectedImage(event)">
          <div class="mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary media-picker-btn" data-target="#imageInput" data-preview="#preview-image">
              <i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة
            </button>
          </div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="url" value="<?php echo htmlspecialchars($row['url'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <label>رابط المعاينة</label>
        </div>
      </div>
      <?php if (portfolioGalleryColumnExists()): $__shots = portfolioGalleryList($row['gallery'] ?? ''); ?>
      <div class="col-12">
        <label class="form-label fw-semibold">لقطات الشاشة <small class="text-muted">(صور من داخل النظام/العمل — تُعرض بصفحة العمل، شاشات الكمبيوتر: عرض 1920 × ارتفاع 1200 بكسل (وكحد أدنى 1440 × 900). تطبيق الجوال: عرض 1080 × ارتفاع 2340 بكسل، أو لقطة الشاشة الأصلية من الجوال — تُعرض تلقائياً داخل إطار هاتف)</small></label>
        <?php if ($__shots): ?>
        <div class="d-flex flex-wrap gap-3 mb-2">
          <?php foreach ($__shots as $__s): ?>
          <label class="border rounded p-1 text-center" style="width:170px;cursor:pointer">
            <img src="../files/portfolio/<?php echo h($__s) ?>" class="rounded" style="width:100%;height:100px;object-fit:cover" alt="">
            <span class="d-block small mt-1"><input type="checkbox" class="form-check-input me-1" name="gallery_remove[]" value="<?php echo h($__s) ?>"> حذف</span>
          </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <input type="file" class="form-control" name="gallery[]" accept="image/*" multiple>
        <div class="form-text">يمكنك اختيار أكثر من صورة دفعة واحدة؛ تُضاف بعد الصور الحالية.</div>
      </div>
      <?php if (portfolioGalleryEnColumnExists()): $__shotsEn = portfolioGalleryList($row['gallery_en'] ?? ''); ?>
      <div class="col-12">
        <label class="form-label fw-semibold">لقطات الشاشة (انجليزي) <small class="text-muted">(اختياري — لقطات من النسخة الإنجليزية للنظام. إن تُركت فارغة تعرض النسخة الإنجليزية من الموقع اللقطات العربية)</small></label>
        <?php if ($__shotsEn): ?>
        <div class="d-flex flex-wrap gap-3 mb-2">
          <?php foreach ($__shotsEn as $__s): ?>
          <label class="border rounded p-1 text-center" style="width:170px;cursor:pointer">
            <img src="../files/portfolio/<?php echo h($__s) ?>" class="rounded" style="width:100%;height:100px;object-fit:cover" alt="">
            <span class="d-block small mt-1"><input type="checkbox" class="form-check-input me-1" name="gallery_en_remove[]" value="<?php echo h($__s) ?>"> حذف</span>
          </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <input type="file" class="form-control" name="gallery_en[]" accept="image/*" multiple>
      </div>
      <?php endif; ?>
      <?php elseif (isOwner()): ?>
      <div class="col-12"><div class="alert alert-warning mb-0">لإضافة لقطات شاشة للأعمال شغّل ترحيل قاعدة البيانات مرة واحدة: <a href="<?php echo h($site['site_url']) ?>abma/portfolio/migrate">تجهيز الآن</a></div></div>
      <?php endif; ?>
      <?php if (portfolioIconColumnExists()): ?>
      <div class="col-md-6">
        <div class="input-group">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" name="icon" id="portfolioIcon" dir="ltr" value="<?php echo htmlspecialchars($row['icon'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="#704cf7">
            <label>الأيقونة <small class="text-muted">(أو كود لون مثل #704cf7)</small></label>
          </div>
          <input type="color" class="form-control form-control-color" style="max-width:56px;height:auto" id="portfolioIconPicker" title="اختر لوناً" oninput="document.getElementById('portfolioIcon').value=this.value">
        </div>
      </div>
      <?php endif; ?>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="slug" value="<?php echo $row['slug'] ?? ''; ?>" id="slug" data-id="<?php echo $id; ?>" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')" placeholder="اتركه فارغاً ليُنشأ من العنوان">
          <label>رابط العمل <sup class="text-primary">(slug)</sup></label>
          <div id="message"></div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="date" class="form-control" name="completion_date" value="<?php echo htmlspecialchars($row['completion_date'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
          <label>تاريخ الانجاز</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select select2" name="category"><?php $__cur = ($row['category'] ?? ''); ?>
            <option value="">بدون تصنيف</option>
            <?php
            dbSelect("categories", "*", "ORDER BY id DESC");
            foreach ($rows as $category) {
              $selected = ((string)$__cur === (string)$category['id']) ? 'selected' : '';
              echo '<option value="' . htmlspecialchars($category['id'], ENT_QUOTES, 'UTF-8') . '" ' . $selected . '>' . htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') . ' - ' . htmlspecialchars($category['name_en'], ENT_QUOTES, 'UTF-8') . '</option>';
            }
            ?>
          </select><label>التصنيف</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select" name="status"><?php $__cur = ($row['status'] ?? ''); ?>
            <option value="active" <?php if ((string)$__cur === 'active') echo 'selected'; ?>>ظاهر</option>
            <option value="disabled" <?php if ((string)$__cur === 'disabled') echo 'selected'; ?>>مخفي</option>
          </select><label>الحالة</label>
        </div>
      </div>

    </div>
    <div class="pt-4">
      <?php $csrf->input(); ?>
      <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-pen"></i> تحديث</button>
      <button type="submit" name="preview" class="btn btn-secondary" formaction="../preview-portfolio" formtarget="_blank" formnovalidate> معاينة </button>
    </div>
  </form>
</div>

<script>
  $('.select2').select2();
</script>
<script src="js/editor.js?v=4"></script>
<script src="js/portfolio.js?v=2"></script>
<script>
  function previewSelectedImage(event) {
    const file = event.target.files[0];
    const preview = document.getElementById('preview-image');
    if (file) {
      const reader = new FileReader();
      reader.onload = e => preview.src = e.target.result;
      reader.readAsDataURL(file);
    }
  }
</script>
<script>
  (function () {
    var t = document.getElementById('portfolioIcon'), p = document.getElementById('portfolioIconPicker');
    if (t && p && /^#[0-9a-f]{6}$/i.test(t.value.trim())) p.value = t.value.trim();
  })();
</script>
<script src="js/blog-tools.js?v=2"></script>
