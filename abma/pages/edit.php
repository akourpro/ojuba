<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
$id = numer($_GET['id']);
dbSelect("pages", "*", "WHERE id = ? LIMIT 1", [$id]);
if ($countrows == 0) {
    sweet("error", "خطأ", "الصفحة غير موجودة", "pages");
    die();
}
$page = $rows[0];
if (($page['status'] ?? '') === 'trash') {
    sweet("warning", "في سلة المحذوفات", "هذا العنصر في سلة المحذوفات. استعده أولاً لتعديله.", "trash");
    die();
}

if (isset($_POST['submit'])) {
    $csrf->verify();
    $name = safer($_POST['name']);
    $name_en = safer($_POST['name_en']);
    $description = $_POST['description'];
    $description_en = $_POST['description_en'];
    $slug = ojubaUniqueSlug('pages', $_POST['slug'] ?? '', [$_POST['name'] ?? '', $_POST['name_en'] ?? ''], $id, 'page');
    $status = safer($_POST['status']);
    if (!empty($status) and $status != "") {
        $countrows = 0;
        if ($countrows == 0) {
            $columns = "name = ?, name_en = ?, description = ?, description_en = ?, slug = ?, status = ?";
            $values = [$name, $name_en, $description, $description_en, $slug, $status, $id];
pagesEnsureUtf8();
            contentRevisionSave('pages', $page, ['name' => $name, 'name_en' => $name_en, 'description' => $description, 'description_en' => $description_en]);
            dbupdate("pages", $columns, $values, "WHERE id = ? LIMIT 1");
            contentSlugChanged('pages', $page['slug'] ?? '', $slug);
            sweet("success", "نجاح", "تم تعديل الصفحة بنجاح", "pages");
            die();
        } else {
            sweet("error", "خطأ", "اسم الرابط slug موجود مسبقاً");
        }
    }
}

?>
<title>تعديل الصفحة</title>
<link rel="stylesheet" href="../css/summernote-lite.min.css">
<script src="../js/summernote-lite.min.js"></script>
<script src="../js/summernote-ar-AR.min.js"></script>
<div class="card mb-4">
    <h5 class="card-header">تعديل الصفحة: <?php echo $page['name'] ?></h5>
    <form class="card-body" method="post" enctype="multipart/form-data" data-oj-content="pages" data-oj-item="<?php echo (int) $id ?>">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name" placeholder="اسم الصفحة بالعربية" value="<?php echo $page['name'] ?>">
                    <label>اسم الصفحة <sup>(عربي)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name_en" placeholder="اسم الصفحة بالانجليزية" value="<?php echo $page['name_en'] ?>">
                    <label>اسم الصفحة <sup>(English)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <p>محتوى الصفحة <sup>(عربي)</sup>:</p>
                    <textarea class="form-control contents" placeholder="محتوى الصفحة عربي" name="description"><?php echo $page['description'] ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <p>محتوى الصفحة <sup>(انجليزي)</sup>:</p>
                    <textarea class="form-control contents" placeholder="محتوى الصفحة انجليزي" name="description_en"><?php echo $page['description_en'] ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="slug" id="slug" data-id="<?php echo $id; ?>" placeholder="اتركه فارغاً ليُنشأ من العنوان" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')" value="<?php echo $page['slug'] ?>">
                    <label>اسم الرابط slug</label>
                    <div id="message"></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <select class="form-select" name="status" id="status">
                        <option value="active" <?php if ($page['status'] == "active") echo "selected" ?>>مفعل</option>
                        <option value="disabled" <?php if ($page['status'] == "disabled") echo "selected" ?>>مخفي</option>
                    </select>
                    <label>الحالة</label>
                </div>
            </div>
        </div>
        <div class="pt-4">
            <?php $csrf->input(); ?>
            <button type="submit" name="submit" class="btn btn-primary me-sm-3 me-1 waves-effect waves-light"><i class="mdi mdi-pen"></i> تحديث</button>
            <button type="submit" name="preview" class="btn btn-secondary" formaction="../preview-page" formtarget="_blank" formnovalidate> معاينة </button>
        </div>
    </form>
</div>

<script src="js/editor.js?v=4"></script>
<script src="js/pages.js?v=2"></script>
<script src="js/blog-tools.js?v=3"></script>
