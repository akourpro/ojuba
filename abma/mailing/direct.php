<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); mailingRequireModule(); ?>
<title>إرسال مباشر</title>
<h4 class="py-3 mb-3"><span class="text-muted fw-light">مراسلة البريد /</span> إرسال مباشر</h4>

<div class="card mb-4">
  <h5 class="card-header">إرسال رسالة مباشرة لإيميل أو أكثر</h5>
  <p class="text-muted px-4 pt-3 mb-0 small">
    هذه الصفحة لإرسال رسالة فورية دون إنشاء حملة ودون إضافة المستلمين كجهات اتصال بأي قائمة بريدية —
    مفيدة لرسالة سريعة/تجريبية لعدد محدود من الإيميلات. للإرسال الجماعي المنظَّم لقائمة حقيقية، استخدم
    <a href="mailing/campaigns">الحملات البريدية</a>.
  </p>
  <div class="card-body">
    <form id="directForm" onsubmit="return false;">
      <div class="row g-4">
        <div class="col-md-12">
          <label class="form-label">البريد الإلكتروني (يمكن إدخال أكثر من واحد، مفصولة بفاصلة أو بسطر جديد)</label>
          <textarea class="form-control" id="directEmails" rows="3" placeholder="example1@domain.com, example2@domain.com"></textarea>
          <div id="emailsCount" class="form-text"></div>
        </div>

        <div class="col-md-12">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" id="directSubject" placeholder="عنوان الرسالة">
            <label>عنوان الرسالة (Subject)</label>
          </div>
        </div>

        <div class="col-md-12">
          <hr>
          <label class="form-label d-block mb-2">نوع المحتوى</label>
          <div class="btn-group" role="group">
            <input type="radio" class="btn-check" name="content_type" id="contentTypeText" value="text" checked>
            <label class="btn btn-outline-primary" for="contentTypeText"><i class="mdi mdi-text-box-outline"></i> نص عادي</label>

            <input type="radio" class="btn-check" name="content_type" id="contentTypeHtml" value="html">
            <label class="btn btn-outline-primary" for="contentTypeHtml"><i class="mdi mdi-language-html5"></i> كود HTML</label>
          </div>
          <p class="text-muted small mt-2 mb-0">
            "نص عادي": ما تكتبه بالضبط كما هو (الأسطر الجديدة تتحول لفواصل أسطر بالرسالة تلقائياً)، بدون أي تنسيق HTML.
            "كود HTML": يُرسَل الكود كما هو خاماً بالضبط — لك حرية كاملة (وسوم، أنماط CSS مضمَّنة inline...)، فتأكد من صحته قبل الإرسال.
          </p>
        </div>

        <div class="col-md-12">
          <textarea class="form-control" id="directBody" rows="14" placeholder="اكتب نص الرسالة هنا..."></textarea>
        </div>
      </div>

      <div class="pt-4 d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary" id="previewDirectBtn"><i class="mdi mdi-eye-outline"></i> معاينة</button>
        <button type="button" class="btn btn-primary" id="sendDirectBtn"><i class="mdi mdi-send-outline"></i> إرسال</button>
      </div>
    </form>
  </div>
</div>

<!-- معاينة الرسالة — iframe معزول (sandbox بدون سماح بتنفيذ سكربتات) حتى لو
     كان المحتوى المُدخَل كود HTML خام، تفادياً لأي أثر على جلسة لوحة التحكم -->
<div class="modal fade" id="previewDirectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">معاينة الرسالة — <span id="previewSubjectLabel" class="text-muted"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0">
        <iframe id="previewDirectFrame" style="width:100%;height:60vh;border:0;background:#fff;" sandbox=""></iframe>
      </div>
    </div>
  </div>
</div>

<script src="js/mailing-direct.js"></script>
