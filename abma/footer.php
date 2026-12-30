                    </div>
                </div>
                <script>if (window.OJ) OJ.ctx = false; /* نهاية سكربتات الصفحة — ما بعدها غلاف ثابت */</script>

                <footer class="oj-foot">
                    <span>© <?php echo date('Y'); ?> أُعجوبة — <span>لوحة تحكم</span> <bdi data-oj-noi18n><?php echo htmlspecialchars($site['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></bdi></span> <span class="oj-foot-ver" dir="ltr" data-oj-noi18n>v<?php echo htmlspecialchars(function_exists('installedVersion') ? installedVersion() : '', ENT_QUOTES, 'UTF-8'); ?></span>
                    <span>صنع بكل <i class="mdi mdi-heart text-danger"></i> بواسطة <a href="https://akour.sy" target="_blank" rel="noopener">محمد عكور</a></span>
                </footer>
            </main>
        </div>
    </div>

    <div class="oj-pal" id="ojPal" hidden>
        <div class="oj-pal-box" role="dialog" aria-modal="true" aria-label="بحث سريع">
            <div class="oj-pal-in"><i class="mdi mdi-magnify"></i><input type="search" id="ojPalQ" placeholder="اكتب اسم الصفحة… (مقالات، قوالب، إعدادات)" autocomplete="off"><kbd>Esc</kbd></div>
            <div class="oj-pal-list" id="ojPalList"></div>
        </div>
    </div>


<script src="assets/vendor/libs/popper/popper.js"></script>
<script src="assets/vendor/js/bootstrap.js"></script>
<script src="assets/vendor/libs/node-waves/node-waves.js"></script>
<script src="assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>
<script src="assets/vendor/libs/hammer/hammer.js"></script>
<script src="assets/vendor/libs/typeahead-js/typeahead.js"></script>
<script src="assets/vendor/js/menu.js"></script>



<script src="assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js"></script>

<script src="assets/js/main.js"></script>
<script src="js/media-picker.js?v=2"></script>
<script src="assets/js/ojuba-admin.js?v=10"></script>
<script src="assets/js/ojuba-ui.js?v=11"></script>
<script src="assets/js/content-bulk.js?v=1"></script>
<?php if (function_exists('aiEnabled') && aiEnabled() && ($site['language_mode'] ?? 'both') === 'both'): ?>
<script src="js/ai-translate.js?v=1"></script>
<?php endif; ?>

<?php if (($site['language_mode'] ?? 'both') !== 'both'): ?>
<script>
    // إخفاء حقول المحتوى باللغة الثانية تلقائياً بكل صفحات لوحة التحكم عندما تكون
    // "لغة الموقع الرئيسية" (إعدادات الموقع > اللغة ونوع الموقع) محصورة بلغة واحدة
    // فقط. يعمل هذا مع أي حقل بأي وحدة يتبع اصطلاح تسمية "field_en" / "field_en[]"
    // تلقائياً دون حاجة لتعديل كل نموذج (new.php/edit.php) على حدة — البيانات القديمة
    // المحفوظة باللغة الثانية تبقى محفوظة بقاعدة البيانات كما هي، فقط تُخفى من الواجهة.
    // انظر توثيق الاصطلاح في CLAUDE.md.
    window.ojHideEnFields = function () {
        var wrapperSelectors = '.form-floating, .col-md-12, .col-md-8, .col-md-6, .col-md-4, .col-md-3, .col-12, .mb-3, .form-group';
        document.querySelectorAll('[name$="_en"], [name*="_en["]').forEach(function (el) {
            el.removeAttribute('required');
            var wrapper = el.closest(wrapperSelectors) || el.parentElement;
            if (wrapper) {
                wrapper.style.display = 'none';
            }
        });
    };
    document.addEventListener('DOMContentLoaded', window.ojHideEnFields);
    // بعد كل تنقّل بدون تحديث (PJAX) يُعاد تطبيقه على محتوى الصفحة الجديدة
    document.addEventListener('oj:page', window.ojHideEnFields);
</script>
<?php endif; ?>

<?php if (moduleEnabled('feeds') && feedsTableExists()): ?>
    <?php
    require_once 'includes/feed_importer.php';
    $feedsCronToken = ensureFeedsCronToken();
    ?>
    <script>
        (function() {
            try {
                fetch('<?php echo $site['site_url']; ?>api/feeds-cron?token=<?php echo $feedsCronToken; ?>', {
                    method: 'GET',
                    keepalive: true,
                    mode: 'no-cors'
                });
            } catch (e) {
                /* تجاهل بصمت */
            }
        })();
    </script>
<?php endif; ?>

<?php if (isOwner()): ?>
    <script>
        (function() {
            try {
                fetch('<?php echo $site['site_url']; ?>api/update-check', {
                    method: 'GET',
                    keepalive: true,
                    mode: 'no-cors'
                });
            } catch (e) {
                /* تجاهل بصمت */
            }
        })();
    </script>
<?php endif; ?>

<?php do_action('ojuba_admin_footer'); ?>
</body>

</html>