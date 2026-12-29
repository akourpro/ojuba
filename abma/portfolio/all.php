<?php defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini) ?>
<title>معرض الأعمال</title>
<h4 class="py-3 mb-4"><span class="text-muted fw-light">معرض الأعمال /</span> عرض الكل</h4>
<style>
  .swal2-container {
    z-index: 1000000;
  }
</style>
<div class="row">
  <div class="col-sm">
    <a href="portfolio/new" class="btn btn-secondary waves-effect waves-light"><i class="mdi mdi-plus"></i> إضافة عمل جديد</a>
  </div>
</div>
<?php if (!portfolioIconColumnExists() && isOwner()): ?>
<div class="alert alert-warning mt-3 mb-0">
  حقل "الأيقونة / اللون" لمعرض الأعمال غير مجهّز بعد في قاعدة البيانات.
  <a href="portfolio/migrate" class="btn btn-sm btn-warning ms-2">تشغيل الترحيل الآن</a>
</div>
<?php endif; ?>
<div class="card mt-2">
  <div class="table-responsive">
    <table data-oj-bulk="portfolio" width="100%" border="0" cellspacing="0" cellpadding="0" class="table table-bordered orders_table">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>عنوان المقالة</th>
          <th>اسم الرابط slug</th>
          <th>الحالة</th>
          <th>اجراء</th>
        </tr>
      </thead>
      <tbody>
        <?php
        dbSelect("portfolio", "id, name, name_en, slug, status", "WHERE " . contentNotTrashSql() . " ORDER BY id DESC");
        if ($countrows >= 1) {
          foreach ($rows as $row) {
            echo '
              <tr>
                  <td>' . $row['id'] . '</td>
                  <td>' . $row['name'] . '<br>' . $row['name_en'] . '</td>
                  <td>' . $row['slug'] . '</td>
                  <td>' . $row['status'] . '</td>
                  <td>
                    <div class="dropdown">
                      <button class="btn btn-sm btn-primary dropdown-toggle" type="button" id="dropdownMenuButton" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">اجراء</button>
                        <div class="dropdown-menu" aria-labelledby="dropdownMenuButton">
                          <a href="../portfolio/' . $row['slug'] . '" target="_blank" class="dropdown-item text-primary"><i class="mdi mdi-eye"></i> عرض</a>
                          <a href="portfolio/' . $row['id'] . '/edit" class="dropdown-item text-warning edit"><i class="mdi mdi-pen"></i> تعديل</a>
                          <span data-id="' . $row['id'] . '" data-name="' . $row['name'] . '" data-action="delete" class="dropdown-item text-danger delete"><i class="mdi mdi-delete"></i> حذف</span>
                        </div>
                    </div>
                  </td>
              </tr>';
          }
        }
        ?>
      </tbody>
    </table>
  </div>
</div>
<div class="d-flex align-items-center gap-2 mt-3 small text-muted" data-og-autorun>
  <i class="mdi mdi-image-auto-adjust"></i>
  <span data-og-status>صور المشاركة (og:image) لصفحات الأعمال تُولَّد تلقائياً بخط وألوان القالب عند حفظ أي عمل.</span>
  <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="ogRegenAll"><i class="mdi mdi-refresh"></i> إعادة توليد صور المشاركة</button>
</div>
<script src="js/og-card.js?v=6"></script>
<script>
document.getElementById('ogRegenAll').addEventListener('click', function () {
  var b = this, st = document.querySelector('[data-og-status]'); b.disabled = true;
  window.OjubaOgCards.run({ force: true, onProgress: function (i, n) { st.textContent = 'جارٍ التوليد… ' + i + ' / ' + n; } })
    .then(function (r) { st.textContent = 'تم توليد ' + r.done + ' من ' + r.total + ' صورة مشاركة'; b.disabled = false; });
});
</script>
<script src="js/portfolio.js?v=2"></script>
<script src="js/tables.js?v=2"></script>