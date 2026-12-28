<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
$id = numer($_GET['id']);
dbSelect("blogs", "*", "WHERE id = ? LIMIT 1", [$id]);
if ($countrows == 0) {
    sweet("error", "خطأ", "المقالة غير موجودة", "blogs");
    die();
}
$page = $rows[0];

if (isset($_POST['submit'])) {
    $csrf->verify();
    $name = safer($_POST['name']);
    $name_en = safer($_POST['name_en']);
    $description = $_POST['description'];
    $description_en = $_POST['description_en'];
    $slug = safer($_POST['slug']);
    $tags = safer($_POST['tags']);
    $tags_en = safer($_POST['tags_en']);
    $status = safer($_POST['status']);
    if (!empty($_POST['category']) and $_POST['category'] != "") {
        dbSelect("blog_categories", "id", "WHERE id = ? LIMIT 1", [$_POST['category']]);
        if ($countrows == 1) {
            $category = safer($_POST['category']);
        } else {
            $category = null;
        }
    } else {
        $category = null;
    }
    if (!empty($slug) and !empty($status) and $status != "") {
        $slug = ojubaSlug($slug);
        dbSelect("blogs", "slug", "WHERE slug = ? AND id != ? LIMIT 1", [$slug, $id]);
        if ($countrows == 0) {
            $columns = "name = ?, name_en = ?, description = ?, description_en = ?, slug = ?, status = ?, tags = ?, tags_en = ?, category = ?";
            $values = [$name, $name_en, $description, $description_en, $slug, $status, $tags, $tags_en, $category];
            if (blogsFeaturedColumnExists()) {
                $featured = isset($_POST['featured']) ? 1 : 0;
                $columns .= ", featured = ?";
                $values[] = $featured;
            }
            if (blogsRelatedMatchColumnExists()) {
                $related_match_id = null;
                if (!empty($_POST['related_match_id'])) {
                    dbSelect("sport_matches", "id", "WHERE id = ? LIMIT 1", [$_POST['related_match_id']]);
                    if ($countrows == 1) {
                        $related_match_id = (int) $_POST['related_match_id'];
                    }
                }
                $columns .= ", related_match_id = ?";
                $values[] = $related_match_id;
            }
            $values[] = $id;
            dbupdate("blogs", $columns, $values, "WHERE id = ? LIMIT 1");
            if (!empty($_FILES['image']['name'])) { // التحقق من وجود صورة جديدة
                unlink("../../files/blogs/" . $page['image']); // حذف الصورة القديمة
                $image =  "post-" . $id;
                $up = up($image, "image", "../../files/blogs", 20);
                if ($up) {
                    dbUpdate("blogs", "image = ?", [$filename, $id], "WHERE id = ? LIMIT 1");
                }
            }
            if (blogsImageEnColumnExists()) {
                // صورة المقال الإنجليزية (اختيارية): رفع جديدة، أو إزالة الحالية للرجوع للصورة العربية
                if (!empty($_FILES['image_en']['name'])) {
                    if (!empty($page['image_en'])) {
                        @unlink("../../files/blogs/" . basename($page['image_en']));
                    }
                    $filename = null;
                    up("post-" . $id . "-en", "image_en", "../../files/blogs", 20);
                    if (!empty($filename)) {
                        dbUpdate("blogs", "image_en = ?", [$filename, $id], "WHERE id = ? LIMIT 1");
                    }
                } elseif (!empty($_POST['image_en_remove']) && !empty($page['image_en'])) {
                    @unlink("../../files/blogs/" . basename($page['image_en']));
                    dbUpdate("blogs", "image_en = ?", [null, $id], "WHERE id = ? LIMIT 1");
                }
            }
            if (function_exists('do_action')) {
                do_action('ojuba_blog_saved', $id, false);
            }
            sweet("success", "نجاح", "تم تعديل المقالة بنجاح", "blogs");
            die();
        } else {
            sweet("error", "خطأ", "اسم الرابط slug موجود مسبقاً");
        }
    }
}

?>
<title>تعديل المقالة</title>
<?php if (!blogsFeaturedColumnExists()): ?>
<div class="alert alert-warning">
  خاصية "مقال مميّز/عاجل" غير مُجهَّزة بعد بقاعدة البيانات. <a href="blogs/migrate">اضغط هنا لتشغيل الترحيل مرة واحدة</a> لتفعيلها.
</div>
<?php endif; ?>
<link rel="stylesheet" href="../css/summernote-lite.min.css">
<script src="../js/summernote-lite.min.js"></script>
<script src="../js/summernote-ar-AR.min.js"></script>
<link rel="stylesheet" href="../js/select2.css">
<script src="../js/select2.min.js"></script>
<div class="card mb-4">
    <h5 class="card-header">تعديل المقالة: <?php echo $page['name'] ?></h5>
    <form class="card-body" method="post" enctype="multipart/form-data">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name" placeholder="اسم المقالة بالعربية" value="<?php echo $page['name'] ?>">
                    <label>اسم المقالة <sup>(عربي)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name_en" placeholder="اسم المقالة بالانجليزية" value="<?php echo $page['name_en'] ?>">
                    <label>اسم المقالة <sup>(English)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <p>محتوى المقالة <sup>(عربي)</sup>:</p>
                    <textarea class="form-control contents" placeholder="محتوى المقالة عربي" name="description"><?php echo $page['description'] ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <p>محتوى المقالة <sup>(انجليزي)</sup>:</p>
                    <textarea class="form-control contents" placeholder="محتوى المقالة انجليزي" name="description_en"><?php echo $page['description_en'] ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="tags" placeholder="أدخل الكلمات الدلالية" value="<?php echo $page['tags'] ?? '' ?>">
                    <label>الكلمات الدلالية (عربي) <sup class="text-success">(اختياري)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="tags_en" placeholder="أدخل الكلمات الدلالية" value="<?php echo $page['tags_en'] ?? '' ?>">
                    <label>الكلمات الدلالية (انجليزي) <sup class="text-success">(اختياري)</sup></label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control slug" name="slug" id="slug" data-id="<?php echo $id ?>" placeholder="أدخل اسم رابط المقالة" value="<?php echo $page['slug'] ?? '' ?>" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')" required>
                    <label>اسم الرابط slug</label>
                    <div id="message"></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <select class="form-select select2" name="category"><?php $__cur = ($page['category'] ?? ''); ?>
                        <option value="">بدون تصنيف</option>
                        <?php
                        dbSelect("blog_categories", "*", "ORDER BY id DESC");
                        foreach ($rows as $category_row) {
                            $selected = ((string)$__cur === (string)$category_row['id']) ? 'selected' : '';
                            echo '<option value="' . $category_row['id'] . '" ' . $selected . '>' . $category_row['name'] . ' - ' . $category_row['name_en'] . '</option>';
                        }
                        ?>
                    </select>
                    <label>تصنيف المقالة</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-oj-newcat data-lang-mode="<?php echo htmlspecialchars($site['language_mode'] ?? 'both', ENT_QUOTES, 'UTF-8'); ?>"><i class="mdi mdi-plus me-1"></i>تصنيف جديد</button>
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
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="file" class="form-control" id="imageInputNew" name="image" accept="image/*">
                    <label>صورة المقالة <sup class="text-warning">(اتركه فارغ لعدم التغيير)</sup></label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputNew"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <img src="../files/blogs/<?php echo $page['image'] ?>" alt="<?php echo $page['name'] ?>" class="img-fluid" style="max-width: 100%; height: auto;">
                    <label>صورة المقالة الحالية</label>
                </div>
            </div>
            <?php if (blogsImageEnColumnExists()): ?>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="file" class="form-control" id="imageInputEn" name="image_en" accept="image/*">
                    <label>صورة المقالة (انجليزي) <sup class="text-warning">(اختياري — إن تُركت فارغة تُستخدم الصورة العربية)</sup></label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputEn"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
            </div>
            <div class="col-md-6">
                <?php if (!empty($page['image_en'])): ?>
                <img src="../files/blogs/<?php echo htmlspecialchars($page['image_en'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="img-fluid rounded" style="max-width:100%;height:auto">
                <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="image_en_remove" value="1" id="imageEnRemove"><label class="form-check-label" for="imageEnRemove">إزالة الصورة الإنجليزية واستخدام العربية</label></div>
                <?php else: ?>
                <div class="text-muted small pt-3">لا توجد صورة إنجليزية — النسخة الإنجليزية تعرض الصورة العربية.</div>
                <?php endif; ?>
            </div>
            <?php elseif (isOwner()): ?>
            <div class="col-12"><div class="alert alert-warning mb-0">لتخصيص صورة مختلفة للنسخة الإنجليزية شغّل ترحيل المقالات مرة واحدة: <a href="<?php echo htmlspecialchars($site['site_url'], ENT_QUOTES, 'UTF-8') ?>abma/blogs/migrate">تجهيز الآن</a></div></div>
            <?php endif; ?>
            <?php if (blogsFeaturedColumnExists()): ?>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2">
                    <input class="form-check-input" type="checkbox" role="switch" name="featured" id="featuredSwitch" <?php if (!empty($page['featured'])) echo 'checked'; ?>>
                    <label class="form-check-label" for="featuredSwitch">مقال مميّز / عاجل</label>
                </div>
                <small class="form-text text-muted">يظهر بأولوية في شريط الأخبار العاجلة والمقال الرئيسي بقوالب الأخبار.</small>
            </div>
            <?php endif; ?>
            <?php if (blogsRelatedMatchColumnExists() && moduleEnabled('matches') && matchesTableExists()): ?>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <select class="form-select select2" name="related_match_id"><?php $__curMatch = ($page['related_match_id'] ?? ''); ?>
                        <option value="">بدون ربط بمباراة</option>
                        <?php
                        dbSelect("sport_matches", "id, competition, team_home, team_away, match_date", "WHERE status = ? ORDER BY match_date DESC", ["active"]);
                        if ($countrows >= 1) {
                            foreach ($rows as $match_row) {
                                $selected = ((string) $__curMatch === (string) $match_row['id']) ? 'selected' : '';
                                echo '<option value="' . $match_row['id'] . '" ' . $selected . '>' . $match_row['team_home'] . ' × ' . $match_row['team_away'] . ' — ' . htmlspecialchars($match_row['competition'], ENT_QUOTES, 'UTF-8') . ' (' . date('Y-m-d', strtotime($match_row['match_date'])) . ')</option>';
                            }
                        }
                        ?>
                    </select>
                    <label>المباراة المرتبطة <sup class="text-success">(اختياري)</sup></label>
                </div>
                <small class="form-text text-muted">إن اخترت مباراة، يعرض القالب صندوق ملخص المباراة أعلى صفحة المقال (يدعمه قالب OjubaSport حالياً).</small>
            </div>
            <?php endif; ?>
        </div>
        <?php if (function_exists('do_action')) { do_action('ojuba_blog_form_fields', (int) $id); } ?>
        <div class="pt-4">
            <?php $csrf->input(); ?>
            <button type="submit" name="submit" class="btn btn-primary me-sm-3 me-1 waves-effect waves-light"><i class="mdi mdi-pen"></i> تحديث</button>
            <button type="submit" name="preview" class="btn btn-secondary" formaction="../preview-post" formtarget="_blank"> معاينة </button>
        </div>
    </form>
</div>
<script>
    $('.select2').select2();
</script>
<script src="js/editor.js?v=3"></script>
<script src="js/blogs.js"></script>
<script src="js/quick-category.js?v=1"></script>