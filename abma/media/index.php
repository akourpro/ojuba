<?php defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini) ?>
<title>مكتبة الوسائط</title>
<h4 class="py-3 mb-3"><span class="text-muted fw-light">المحتوى /</span> مكتبة الوسائط</h4>

<div class="alert alert-info">
    مكتبة موحّدة لكل الملفات المرفوعة (صور، وأيضاً قوالب HTML ومستندات ومرفقات)، يمكنك رفع ملفات جديدة هنا واستخدام زر "اختر من المكتبة" داخل نماذج المقالات/الخدمات/الأعمال ووحدة مراسلة البريد وغيرها لإعادة استخدام أي ملف دون رفعه من جديد.
</div>

<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-center mb-3">
            <div class="col-md-4">
                <input type="file" id="mediaUploadInput" class="form-control" multiple>
            </div>
            <div class="col-md-3">
                <input type="text" id="mediaSearch" class="form-control" placeholder="بحث باسم الملف أو النص البديل...">
            </div>
            <div class="col-md-2">
                <select id="mediaFilter" class="form-select" aria-label="عرض">
                    <option value="">كل الملفات</option>
                    <option value="unused">غير المستخدمة</option>
                </select>
            </div>
            <?php if (isOwner()): ?>
            <div class="col-md-3 text-md-end">
                <button type="button" class="btn btn-outline-primary" id="mediaWebpBtn" data-no-pjax <?php if (!function_exists('imagewebp')) echo 'disabled title="الاستضافة لا تدعم WebP"'; ?>><i class="mdi mdi-image-auto-adjust"></i> تحويل الصور الحالية إلى WebP</button>
            </div>
            <?php endif; ?>
        </div>
        <div id="mediaFilterNote" class="alert alert-warning py-2 small" hidden>هذه الملفات غير مذكورة في أي مقال أو صفحة أو خدمة أو عمل أو إعداد أو صفحة هبوط. تأكد قبل حذفها: قد يستخدمها قالب أو رابط خارجي.</div>
        <div id="mediaGrid" class="row g-3"></div>
        <div id="mediaPagination" class="mt-3"></div>
    </div>
</div>

<script src="js/media-library.js?v=2"></script>
