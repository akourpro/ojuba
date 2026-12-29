<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 function h($v)
{
  return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
} ?>
<title>إضافة عمل جديد</title>
<?php
$status = '';
if (isset($_POST['submit'])) {
  $csrf->verify();
  $name = safer($_POST['name'] ?? '');
  $name_en = safer($_POST['name_en'] ?? '');
  $description = $_POST['description'] ?? '';
  $description_en = $_POST['description_en'] ?? '';
  $slug = ojubaUniqueSlug('portfolio', $_POST['slug'] ?? '', [$_POST['name'] ?? '', $_POST['name_en'] ?? ''], 0, 'work');
  $image = null;
  $countrows = 0;
  if ($countrows == 0) {
    if (!empty($_FILES['image']['name'])) {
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
    $category = null;
    if (!empty($_POST['category'])) {
      dbSelect("categories", "id", "WHERE id = ? LIMIT 1", [$_POST['category']]);
      if ($countrows == 1) {
        $category = (int) $_POST['category'];
      }
    }
    $status = safer($_POST['status'] ?? '');
    $date = date('Y-m-d H:i:s');

    $columns = "name, name_en, description, description_en, slug, image, url, completion_date, category, status, date";
    $values = [$name, $name_en, $description, $description_en, $slug, $image, $url, $completion_date, $category, $status, $date];
    if (portfolioIconColumnExists()) {
      $columns .= ", icon";
      $values[] = $icon;
    }
    if (portfolioGalleryColumnExists()) {
      $columns .= ", gallery";
      $values[] = json_encode(portfolioGalleryUpload('gallery', '../../files/portfolio'));
    }
    if (portfolioGalleryEnColumnExists()) {
      $columns .= ", gallery_en";
      $values[] = json_encode(portfolioGalleryUpload('gallery_en', '../../files/portfolio'));
    }
    dbInsert("portfolio", $columns, $values);
    sweet("success", "تم", "تمت الإضافة بنجاح", "portfolio");
    die();
  } else {
    sweet("error", "خطأ", "الرابط (slug) موجود مسبقاً");
  }
}
?>

<link rel="stylesheet" href="../css/summernote-lite.min.css">
<script src="../js/summernote-lite.min.js"></script>
<script src="../js/summernote-ar-AR.min.js"></script>
<link rel="stylesheet" href="../js/select2.css">
<script src="../js/select2.min.js"></script>


<div class="card mb-4">
  <h5 class="card-header">إضافة جديد</h5>
  <form class="card-body" method="post" enctype="multipart/form-data" data-oj-content="portfolio" data-oj-item="0">
    <div class="row g-4">
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="name" value="<?php echo $name ?? ''; ?>" placeholder="اسم العمل" required>
          <label>اسم العمل</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="name_en" value="<?php echo $name_en ?? ''; ?>" placeholder="اسم العمل (انجليزي)">
          <label>اسم العمل (انجليزي)</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <textarea class="form-control contents" name="description" placeholder="وصف العمل"><?php echo $description ?? ''; ?></textarea>
          <label>وصف العمل</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <textarea class="form-control contents" name="description_en" placeholder="وصف العمل (انجليزي)"><?php echo $description_en ?? ''; ?></textarea>
          <label>وصف العمل (انجليزي)</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="file" class="form-control" id="imageInputNew" name="image" accept="image/*">
          <label>صورة العمل</label>
        </div>
          <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputNew"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="url" value="<?php echo $url ?? ''; ?>" placeholder="رابط العمل">
          <label>رابط المعاينة</label>
        </div>
      </div>
      <?php if (portfolioGalleryColumnExists()): ?>
      <div class="col-12">
        <label class="form-label fw-semibold">لقطات الشاشة <small class="text-muted">(صور من داخل النظام/العمل — تُعرض بصفحة العمل، شاشات الكمبيوتر: عرض 1920 × ارتفاع 1200 بكسل (وكحد أدنى 1440 × 900). تطبيق الجوال: عرض 1080 × ارتفاع 2340 بكسل، أو لقطة الشاشة الأصلية من الجوال — تُعرض تلقائياً داخل إطار هاتف)</small></label>
        <input type="file" class="form-control" name="gallery[]" accept="image/*" multiple>
      </div>
      <?php endif; ?>
      <?php if (portfolioGalleryEnColumnExists()): ?>
      <div class="col-12">
        <label class="form-label fw-semibold">لقطات الشاشة (انجليزي) <small class="text-muted">(اختياري — إن تُركت فارغة تعرض النسخة الإنجليزية اللقطات العربية)</small></label>
        <input type="file" class="form-control" name="gallery_en[]" accept="image/*" multiple>
      </div>
      <?php endif; ?>
      <?php if (portfolioIconColumnExists()): ?>
      <div class="col-md-6">
        <div class="input-group">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" name="icon" id="portfolioIcon" dir="ltr" value="<?php echo htmlspecialchars($icon ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="#704cf7">
            <label>الأيقونة <small class="text-muted">(أو كود لون مثل #704cf7)</small></label>
          </div>
          <input type="color" class="form-control form-control-color" style="max-width:56px;height:auto" id="portfolioIconPicker" title="اختر لوناً" oninput="document.getElementById('portfolioIcon').value=this.value">
        </div>
      </div>
      <?php endif; ?>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="slug" value="<?php echo $slug ?? ''; ?>" id="slug" data-id="" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')" placeholder="اتركه فارغاً ليُنشأ من العنوان">
          <label>رابط العمل <sup class="text-primary">(slug)</sup></label>
          <div id="message"></div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="date" class="form-control" name="completion_date" value="<?php echo $completion_date ?? ''; ?>" placeholder="تاريخ الانجاز">
          <label>تاريخ الانجاز</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select select2" name="category">
            <option value="">بدون تصنيف</option>
            <?php
            dbSelect("categories", "*", "ORDER BY id DESC");
            if ($countrows >= 1) {
              foreach ($rows as $category) {
                echo '<option value="' . $category['id'] . '">' . $category['name'] . ' - ' . $category['name_en'] . '</option>';
              }
            }
            ?>
          </select>
          <label>التصنيف</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select" name="status">
            <option value="active" <?php if ($status == "active") echo "selected" ?>>ظاهر</option>
            <option value="disabled" <?php if ($status == "disabled") echo "selected" ?>>مخفي</option>
          </select><label>الحالة</label>
        </div>
      </div>

    </div>
    <div class="pt-4">
      <?php $csrf->input(); ?>
      <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-plus"></i> حفظ</button>
      <button type="submit" name="preview" class="btn btn-secondary" formaction="../preview-portfolio" formtarget="_blank" formnovalidate> معاينة </button>
    </div>
  </form>
</div>
<script>
  $('.select2').select2();
</script>
<script src="js/editor.js?v=3"></script>
<script src="js/portfolio.js?v=2"></script>
<script>
  (function () {
    var t = document.getElementById('portfolioIcon'), p = document.getElementById('portfolioIconPicker');
    if (t && p && /^#[0-9a-f]{6}$/i.test(t.value.trim())) p.value = t.value.trim();
  })();
</script>
<script src="js/blog-tools.js?v=2"></script>
