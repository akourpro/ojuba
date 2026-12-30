<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
$id = numer($_GET['id']);
blogToolsEnsure();
dbSelect("blogs", "*", "WHERE id = ? LIMIT 1", [$id]);
if ($countrows == 0) {
    sweet("error", "خطأ", "المقالة غير موجودة", "blogs");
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
        $slug = blogUniqueSlug($slug, [$name, $name_en], $id);
        [$status, $publishAt] = blogsResolveSchedule($status, $_POST['publish_at'] ?? '', $_POST['publish_tz'] ?? null);
        if (function_exists('adminNeedsReview') && adminNeedsReview() && in_array($status, ['active', 'scheduled'], true)) {
            $status = 'pending'; // محرّر يحتاج موافقة: يُرسل للمراجعة بدل النشر
            $publishAt = null;
        }
        blogRevisionSave($page, ['name' => $name, 'name_en' => $name_en, 'description' => $description, 'description_en' => $description_en, 'tags' => $tags, 'tags_en' => $tags_en]);
        {
            $columns = "name = ?, name_en = ?, description = ?, description_en = ?, slug = ?, status = ?, tags = ?, tags_en = ?, category = ?, last_update = ?";
            $values = [$name, $name_en, $description, $description_en, $slug, $status, $tags, $tags_en, $category, date('Y-m-d H:i:s')];
            if (blogsPublishAtColumnExists()) {
                $columns .= ", publish_at = ?";
                $values[] = $publishAt;
                // نشر مقال كان مجدولاً يدوياً قبل موعده: تاريخه = الآن
                if ($status === 'active' && in_array($page['status'] ?? '', ['scheduled', 'pending'], true)) {
                    $columns .= ", date = ?";
                    $values[] = date('Y-m-d H:i:s');
                }
            }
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
            contentSlugChanged('blogs', $page['slug'] ?? '', $slug);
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
            blogsScheduleRefresh();
            if (function_exists('do_action')) {
                do_action('ojuba_blog_saved', $id, false);
            }
            sweet("success", "نجاح", $status === 'pending' ? 'أُرسلت المقالة للمراجعة، وستُنشر بعد موافقة المالك' : ($status === 'scheduled' ? ('تمت جدولة المقالة للنشر ' . blogsScheduleIn($publishAt)) : "تم تعديل المقالة بنجاح"), "blogs");
            die();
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
    <form class="card-body oj-post" method="post" enctype="multipart/form-data" data-oj-content="blogs" data-oj-item="<?php echo (int) $id ?>">
        <div class="row g-4">
            <div class="col-lg-8 oj-post-main">
                <div class="row g-4">
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control oj-post-title" name="name" placeholder="اسم المقالة بالعربية" value="<?php echo $page['name'] ?>">
                            <label>عنوان المقالة <sup>(عربي)</sup></label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <p>محتوى المقالة <sup>(عربي)</sup>:</p>
                            <textarea class="form-control contents" placeholder="محتوى المقالة عربي" name="description"><?php echo $page['description'] ?></textarea>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-floating form-floating-outline">
                            <input type="text" class="form-control oj-post-title" name="name_en" placeholder="اسم المقالة بالانجليزية" value="<?php echo $page['name_en'] ?>" dir="auto">
                            <label>عنوان المقالة <sup>(انجليزي)</sup></label>
                        </div>
                    </div>
                    <div class="col-12">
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
                </div>
            </div>
            <div class="col-lg-4 oj-post-side">
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-send-outline"></i> النشر</div>
                    <div class="form-floating form-floating-outline">
                        <select class="form-select" name="status" id="status">
                            <?php $__rev = function_exists('adminNeedsReview') && adminNeedsReview(); ?>
                            <option value="active" <?php if ($page['status'] == "active") echo "selected" ?>><?php echo $__rev ? 'إرسال للمراجعة' : 'منشور'; ?></option>
                            <?php if ($page['status'] == "pending"): ?><option value="pending" selected>بانتظار المراجعة</option><?php endif; ?>
                            <option value="disabled" <?php if ($page['status'] == "disabled") echo "selected" ?>>مسودة (مخفي)</option>
                            <?php if (blogsPublishAtColumnExists() && !$__rev): ?><option value="scheduled" <?php if ($page['status'] == "scheduled") echo "selected" ?>>مجدول</option><?php endif; ?>
                        </select>
                        <label>الحالة</label>
                    </div>
                    <?php if ($__rev): ?><small class="form-text text-warning d-block mt-2"><i class="mdi mdi-account-clock-outline"></i> مقالاتك تُنشر بعد موافقة المالك. تعديل مقال منشور يعيده للمراجعة.</small><?php endif; ?>
                    <?php if (blogsPublishAtColumnExists() && !$__rev): ?>
                    <div class="form-floating form-floating-outline mt-3 oj-schedule" data-oj-schedule>
                        <input type="datetime-local" class="form-control" name="publish_at" id="publishAt" value="" data-ts="<?php echo !empty($page['publish_at']) ? (int) strtotime($page['publish_at']) : '' ?>">
                        <input type="hidden" name="publish_tz" value="">
                        <label>موعد النشر</label>
                    </div>
                    <?php endif; ?>
                    <?php if (blogsFeaturedColumnExists()): ?>
                    <div class="form-check form-switch mt-3 mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" name="featured" id="featuredSwitch" <?php if (!empty($page['featured'])) echo 'checked'; ?>>
                        <label class="form-check-label" for="featuredSwitch">مقال مميّز / عاجل</label>
                    </div>
                    <small class="form-text text-muted">يظهر بأولوية في شريط الأخبار العاجلة والمقال الرئيسي بقوالب الأخبار.</small>
                    <?php endif; ?>
                    <div class="oj-pbox-actions">
                        <?php $csrf->input(); ?>
                        <button type="submit" name="preview" class="btn btn-outline-secondary" formaction="../preview-post" formtarget="_blank" formnovalidate><i class="mdi mdi-eye-outline"></i> معاينة</button>
                        <button type="submit" name="submit" class="btn btn-primary waves-effect waves-light"><i class="mdi mdi-content-save-outline"></i> تحديث المقالة</button>
                    </div>
                </div>
                <div class="oj-pbox" id="ojRevBox" data-blog="<?php echo (int) $id ?>">
                    <div class="oj-pbox-h"><i class="mdi mdi-history"></i> المراجعات</div>
                    <div class="oj-rev-list small text-muted">تُحفظ نسخة من المقال قبل كل تعديل.</div>
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-shape-outline"></i> التصنيف</div>
                    <div class="col-12">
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
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-link-variant"></i> رابط المقالة</div>
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control slug" name="slug" id="slug" data-id="<?php echo $id ?>" placeholder="اتركه فارغاً ليُنشأ من العنوان" value="<?php echo $page['slug'] ?? '' ?>" onkeyup="this.value = this.value.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9\u0621-\u063A\u0641-\u064A\u0660-\u0669\u0671-\u06D3_-]/g, '')">
                        <label>اسم الرابط slug</label>
                        <div id="message"></div>
                    </div>
                </div>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-image-outline"></i> الصورة البارزة</div>
                    <?php if (!empty($page['image'])): ?>
                    <img src="../files/blogs/<?php echo htmlspecialchars($page['image'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="oj-pbox-img">
                    <?php endif; ?>
                    <div class="form-floating form-floating-outline">
                        <input type="file" class="form-control" id="imageInputNew" name="image" accept="image/*">
                        <label>تغيير الصورة <sup class="text-warning">(اتركه فارغ لعدم التغيير)</sup></label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputNew"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
                    <?php if (blogsImageEnColumnExists()): ?>
                    <div class="mt-3 pt-3 border-top">
                        <div class="small fw-semibold mb-2">صورة النسخة الإنجليزية</div>
                        <?php if (!empty($page['image_en'])): ?>
                        <img src="../files/blogs/<?php echo htmlspecialchars($page['image_en'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="oj-pbox-img">
                        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="image_en_remove" value="1" id="imageEnRemove"><label class="form-check-label" for="imageEnRemove">إزالة الصورة الإنجليزية واستخدام العربية</label></div>
                        <?php else: ?>
                        <div class="text-muted small mb-2">لا توجد صورة إنجليزية — النسخة الإنجليزية تعرض الصورة العربية.</div>
                        <?php endif; ?>
                        <div class="form-floating form-floating-outline">
                            <input type="file" class="form-control" id="imageInputEn" name="image_en" accept="image/*">
                            <label>صورة المقالة (انجليزي) <sup class="text-warning">(اختياري)</sup></label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputEn"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
                    </div>
                    <?php elseif (isOwner()): ?>
                    <div class="alert alert-warning mt-3 mb-0 small">لتخصيص صورة مختلفة للنسخة الإنجليزية شغّل ترحيل المقالات مرة واحدة: <a href="<?php echo htmlspecialchars($site['site_url'], ENT_QUOTES, 'UTF-8') ?>abma/blogs/migrate">تجهيز الآن</a></div>
                    <?php endif; ?>
                </div>
                <?php if (blogsRelatedMatchColumnExists() && moduleEnabled('matches') && matchesTableExists()): ?>
                <div class="oj-pbox">
                    <div class="oj-pbox-h"><i class="mdi mdi-soccer"></i> المباراة المرتبطة</div>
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
                        <label>المباراة <sup class="text-success">(اختياري)</sup></label>
                    </div>
                    <small class="form-text text-muted">يعرض القالب صندوق ملخص المباراة أعلى صفحة المقال (يدعمه قالب OjubaSport حالياً).</small>
                </div>
                <?php endif; ?>
                <?php
                ob_start();
                if (function_exists('do_action')) { do_action('ojuba_blog_form_fields', (int) $id); }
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
<script src="js/editor.js?v=4"></script>
<script src="js/blogs.js?v=2"></script>
<script src="js/quick-category.js?v=1"></script>
<script src="js/blog-tools.js?v=2"></script>
<script src="js/seo-box.js?v=1"></script>