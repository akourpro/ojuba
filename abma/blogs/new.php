<?php defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini) ?>
<title>انشاء مقالة جديدة</title>
<?php
blogToolsEnsure();
$status = '';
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
    if (!empty($status) and $status != "") {
        $slug = blogUniqueSlug($slug, [$name, $name_en], 0);
        [$status, $publishAt] = blogsResolveSchedule($status, $_POST['publish_at'] ?? '', $_POST['publish_tz'] ?? null);
        if (function_exists('adminNeedsReview') && adminNeedsReview() && in_array($status, ['active', 'scheduled'], true)) {
            $status = 'pending'; // محرّر يحتاج موافقة: يُرسل للمراجعة بدل النشر
            $publishAt = null;
        }
        {
            $columns = "name, name_en, description, description_en, slug, tags, tags_en, status, category, date";
            $values = [$name, $name_en, $description, $description_en, $slug, $tags, $tags_en, $status, $category, $publishAt ?: date("Y-m-d H:i:s")];
            if (blogsPublishAtColumnExists()) {
                $columns .= ", publish_at";
                $values[] = $publishAt;
            }
            if (blogsFeaturedColumnExists()) {
                $featured = isset($_POST['featured']) ? 1 : 0;
                $columns .= ", featured";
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
                $columns .= ", related_match_id";
                $values[] = $related_match_id;
            }
            $id = dbInsert("blogs", $columns, $values);

            if (!empty($_FILES['image']['name'])) { // التحقق من وجود صورة جديدة
                $image =  "post-" . $id;
                $up = up($image, "image", "../../files/blogs", 20);
                if ($up) {
                    dbUpdate("blogs", "image = ?", [$filename, $id], "WHERE id = ? LIMIT 1");
                }
            }

            if (blogsImageEnColumnExists() && !empty($_FILES['image_en']['name'])) {
                $filename = null;
                up("post-" . $id . "-en", "image_en", "../../files/blogs", 20);
                if (!empty($filename)) {
                    dbUpdate("blogs", "image_en = ?", [$filename, $id], "WHERE id = ? LIMIT 1");
                }
            }
            blogsScheduleRefresh();
            if (function_exists('do_action')) {
                do_action('ojuba_blog_saved', $id, true);
            }

            sweet("success", "نجاح", $status === 'pending' ? 'أُرسلت المقالة للمراجعة، وستُنشر بعد موافقة المالك' : ($status === 'scheduled' ? ('تمت جدولة المقالة للنشر ' . blogsScheduleIn($publishAt)) : "تم انشاء المقالة بنجاح"), "blogs");
            die();
        }
    }
}

?>
<link rel="stylesheet" href="../css/summernote-lite.min.css">
<script src="../js/summernote-lite.min.js"></script>
<script src="../js/summernote-ar-AR.min.js"></script>
<link rel="stylesheet" href="../js/select2.css">
<script src="../js/select2.min.js"></script>
<?php if (!blogsFeaturedColumnExists()): ?>
<div class="alert alert-warning">
  خاصية "مقال مميّز/عاجل" غير مُجهَّزة بعد بقاعدة البيانات. <a href="blogs/migrate">اضغط هنا لتشغيل الترحيل مرة واحدة</a> لتفعيلها.
</div>
<?php endif; ?>
<div class="card mb-4">
    <h5 class="card-header">انشاء مقالة جديدة</h5>
    <form class="card-body oj-post" method="post" enctype="multipart/form-data" data-oj-content="blogs" data-oj-item="0">
        <div class="row g-4">
            <div class="col-lg-8 oj-post-main">
                <div class="row g-4">
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control oj-post-title" name="name" placeholder="اسم المقالة بالعربية" value="<?php echo $name ?? '' ?>">
                            <label>عنوان المقالة <sup>(عربي)</sup></label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <p>محتوى المقالة <sup>(عربي)</sup>:</p>
                            <textarea class="form-control contents" placeholder="محتوى المقالة عربي" name="description"><?php echo $description ?? '' ?></textarea>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control oj-post-title" name="name_en" placeholder="اسم المقالة بالانجليزية" value="<?php echo $name_en ?? '' ?>" dir="auto">
                            <label>عنوان المقالة <sup>(انجليزي)</sup></label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <p>محتوى المقالة <sup>(انجليزي)</sup>:</p>
                            <textarea class="form-control contents" placeholder="محتوى المقالة انجليزي" name="description_en"><?php echo $description_en ?? '' ?></textarea>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control" name="tags" placeholder="أدخل الكلمات الدلالية" value="<?php echo $tags ?? '' ?>">
                            <label>الكلمات الدلالية (عربي) <sup class="text-success">(اختياري)</sup></label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control" name="tags_en" placeholder="أدخل الكلمات الدلالية" value="<?php echo $tags_en ?? '' ?>">
                            <label>الكلمات الدلالية (انجليزي) <sup class="text-success">(اختياري)</sup></label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 oj-post-side">
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-send-outline"></i> النشر</div>
                    <div class="form-floating form-floating-outline">
                        <select class="form-select" name="status" id="status">
                            <?php $__rev = function_exists('adminNeedsReview') && adminNeedsReview(); ?>
                            <option value="active" <?php if ($status == "active") echo "selected" ?>><?php echo $__rev ? 'إرسال للمراجعة' : 'منشور'; ?></option>
                            <?php if ($status == "pending"): ?><option value="pending" selected>بانتظار المراجعة</option><?php endif; ?>
                            <option value="disabled" <?php if ($status == "disabled") echo "selected" ?>>مسودة (مخفي)</option>
                            <?php if (blogsPublishAtColumnExists() && !$__rev): ?><option value="scheduled" <?php if ($status == "scheduled") echo "selected" ?>>مجدول</option><?php endif; ?>
                        </select>
                        <label>الحالة</label>
                    </div>
                    <?php if ($__rev): ?><small class="form-text text-warning d-block mt-2"><i class="mdi mdi-account-clock-outline"></i> مقالاتك تُنشر بعد موافقة المالك. تعديل مقال منشور يعيده للمراجعة.</small><?php endif; ?>
                    <?php if (blogsPublishAtColumnExists() && !$__rev): ?>
                    <div class="form-floating form-floating-outline mt-3 oj-schedule" data-oj-schedule>
                        <input type="datetime-local" class="form-control" name="publish_at" id="publishAt" value="<?php echo htmlspecialchars($_POST['publish_at'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="publish_tz" value="">
                        <label>موعد النشر</label>
                    </div>
                    <?php endif; ?>
                    <?php if (blogsFeaturedColumnExists()): ?>
                    <div class="form-check form-switch mt-3 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" name="featured" id="featuredSwitch">
                        <label class="form-check-label" for="featuredSwitch">مقال مميّز / عاجل</label>
                    </div>
                    <small class="form-text text-muted">يظهر بأولوية في شريط الأخبار العاجلة والمقال الرئيسي بقوالب الأخبار.</small>
                    <?php endif; ?>
                    <div class="oj-pbox-actions">
                        <?php $csrf->input(); ?>
                        <button type="submit" name="preview" class="btn btn-outline-secondary" formaction="../preview-post" formtarget="_blank" formnovalidate><i class="mdi mdi-eye-outline"></i> معاينة</button>
                        <button type="submit" name="submit" class="btn btn-primary waves-effect waves-light"><i class="mdi mdi-plus"></i> نشر المقالة</button>
                    </div>
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-shape-outline"></i> التصنيف</div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <select class="form-select select2" name="category">
                                <option value="">بدون تصنيف</option>
                                <?php
                                dbSelect("blog_categories", "*", "ORDER BY id DESC");
                                if ($countrows >= 1) {
                                    foreach ($rows as $category_row) {
                                        echo '<option value="' . $category_row['id'] . '">' . $category_row['name'] . ' - ' . $category_row['name_en'] . '</option>';
                                    }
                                }
                                ?>
                            </select>
                            <label>تصنيف المقالة</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-oj-newcat data-lang-mode="<?php echo htmlspecialchars($site['language_mode'] ?? 'both', ENT_QUOTES, 'UTF-8'); ?>"><i class="mdi mdi-plus me-1"></i>تصنيف جديد</button>
                    </div>
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-link-variant"></i> رابط المقالة</div>
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control slug" name="slug" id="slug" data-id="" placeholder="اتركه فارغاً ليُنشأ من العنوان" value="<?php echo $slug ?? '' ?>" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')">
                        <label>اسم الرابط slug</label>
                        <div id="message"></div>
                    </div>
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-image-outline"></i> الصورة البارزة</div>
                    <div class="form-floating form-floating-outline">
                        <input type="file" class="form-control" id="imageInputNew" name="image" accept="image/*" required>
                        <label>صورة المقالة</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputNew"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
                    <?php if (blogsImageEnColumnExists()): ?>
                    <div class="mt-3">
                        <div class="form-floating form-floating-outline">
                            <input type="file" class="form-control" id="imageInputEn" name="image_en" accept="image/*">
                            <label>صورة المقالة (انجليزي) <sup class="text-warning">(اختياري — إن تُركت فارغة تُستخدم الصورة العربية)</sup></label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputEn"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if (blogsRelatedMatchColumnExists() && moduleEnabled('matches') && matchesTableExists()): ?>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-soccer"></i> المباراة المرتبطة</div>
                    <div class="form-floating form-floating-outline">
                        <select class="form-select select2" name="related_match_id">
                            <option value="">بدون ربط بمباراة</option>
                            <?php
                            dbSelect("sport_matches", "id, competition, team_home, team_away, match_date", "WHERE status = ? ORDER BY match_date DESC", ["active"]);
                            if ($countrows >= 1) {
                                foreach ($rows as $match_row) {
                                    echo '<option value="' . $match_row['id'] . '">' . $match_row['team_home'] . ' × ' . $match_row['team_away'] . ' — ' . htmlspecialchars($match_row['competition'], ENT_QUOTES, 'UTF-8') . ' (' . date('Y-m-d', strtotime($match_row['match_date'])) . ')</option>';
                                }
                            }
                            ?>
                        </select>
                        <label>المباراة <sup class="text-success">(اختياري)</sup></label>
                    </div>
                    <small class="form-text text-muted">يعرض القالب صندوق ملخص المباراة أعلى صفحة المقال (يدعمه قالب OjubaSport حالياً).</small>
                </div>
                <?php endif; ?>
                <?php
                ob_start();
                if (function_exists('do_action')) { do_action('ojuba_blog_form_fields', 0); }
                $__pluginFields = trim(ob_get_clean());
                if ($__pluginFields !== '') {
                    echo '<div class="oj-pbox"><div class="oj-pbox-h"><i class="mdi mdi-puzzle-outline"></i> إعدادات إضافية</div>' . $__pluginFields . '</div>';
                }
                ?>
            </div>
        </div>
    </form>
</div>
<script>
    $('.select2').select2();
</script>
<script src="js/editor.js?v=3"></script>
<script src="js/blogs.js?v=2"></script>
<script src="js/quick-category.js?v=1"></script>
<script src="js/blog-tools.js?v=2"></script>
<script src="js/seo-box.js?v=1"></script>