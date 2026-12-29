<?php defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini) ?>
<title>سلة المحذوفات</title>
<?php contentToolsEnsure(); ?>
<h4 class="py-3 mb-4"><span class="text-muted fw-light">المحتوى /</span> سلة المحذوفات</h4>
<div class="alert alert-info d-flex align-items-center gap-2" data-oj-raw>
    <i class="mdi mdi-information-outline fs-4"></i>
    <div>المقالات والصفحات والخدمات والأعمال المحذوفة تبقى هنا <?php echo (int) CONTENT_TRASH_DAYS; ?> يوماً ثم تُحذف نهائياً تلقائياً مع صورها. لا تظهر للزوار أثناء وجودها في السلة.</div>
</div>
<div class="card">
    <div class="card-body" id="ojTrash" data-owner="<?php echo isOwner() ? '1' : '0'; ?>">
        <div class="text-muted">جارٍ التحميل…</div>
    </div>
</div>
<script src="js/trash.js?v=1"></script>
