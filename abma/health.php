<?php defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner(); ?>
<title>صحة الموقع</title>
<?php
/**
 * صحة الموقع: فحص بيئة الاستضافة وإعدادات السكربت، وكل بند يذكر الحل بلغة بسيطة.
 * الفحوص هنا لا تغيّر شيئاً؛ الأزرار (بريد تجريبي، تفريغ الكاش، إعادة فحص الروابط) عبر abma/api/health.
 */
$root = getpath();
$checks = [];
$add = function ($group, $label, $state, $value, $fix = '') use (&$checks) {
    $checks[$group][] = ['label' => $label, 'state' => $state, 'value' => $value, 'fix' => $fix];
};
$toBytes = function ($v) {
    $v = trim((string) $v); if ($v === '' || $v === '-1') return PHP_INT_MAX;
    $n = (float) $v; $u = strtolower(substr($v, -1));
    return (int) ($u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n)));
};

// الخادم و PHP
$add('server', 'إصدار PHP', version_compare(PHP_VERSION, '8.1', '>=') ? (version_compare(PHP_VERSION, '8.2', '>=') ? 'ok' : 'warn') : 'bad', PHP_VERSION,
    version_compare(PHP_VERSION, '8.1', '<') ? 'أُعجوبة يتطلب PHP 8.1 أو أحدث. غيّر الإصدار من لوحة الاستضافة (اختيار إصدار PHP).' : (version_compare(PHP_VERSION, '8.2', '<') ? 'يعمل، لكن يُنصح بـ PHP 8.2 أو أحدث للأداء والأمان.' : ''));
foreach ([
    'pdo_mysql' => ['قاعدة البيانات (PDO MySQL)', 'bad'], 'mbstring' => ['النصوص العربية (mbstring)', 'bad'], 'gd' => ['معالجة الصور (GD)', 'bad'],
    'curl' => ['الاتصال بالخارج (cURL): المتاجر والتحديثات', 'warn'], 'zip' => ['ملفات ZIP: القوالب والإضافات والنسخ الاحتياطي', 'bad'],
    'openssl' => ['التشفير (OpenSSL): التحقق من توقيع المتاجر', 'bad'], 'fileinfo' => ['التحقق من نوع الملفات المرفوعة (fileinfo)', 'bad'],
    'intl' => ['التواريخ والتنسيق الدولي (intl)', 'warn'],
] as $ext => [$label, $miss]) {
    $on = extension_loaded($ext);
    $add('server', $label, $on ? 'ok' : $miss, $on ? 'مفعّل' : 'غير مفعّل', $on ? '' : 'فعّل امتداد ' . $ext . ' من لوحة الاستضافة (إعدادات PHP ← الامتدادات).');
}
$webp = function_exists('imagewebp');
$add('server', 'دعم صور WebP', $webp ? 'ok' : 'warn', $webp ? 'مدعوم' : 'غير مدعوم', $webp ? '' : 'مكتبة GD على الاستضافة بلا WebP: التحويل التلقائي متوقف، والصور تعمل بصيغتها الأصلية.');
$mem = ini_get('memory_limit');
$add('server', 'الذاكرة المتاحة (memory_limit)', $toBytes($mem) >= 128 * 1048576 ? 'ok' : 'warn', $mem, $toBytes($mem) < 128 * 1048576 ? 'يُنصح بـ 128M على الأقل (للصور الكبيرة والنسخ الاحتياطي).' : '');
$up = ini_get('upload_max_filesize'); $post = ini_get('post_max_size');
$add('server', 'أقصى حجم رفع', $toBytes($up) >= 8 * 1048576 ? 'ok' : 'warn', $up . ' (الطلب ' . $post . ')', $toBytes($up) < 8 * 1048576 ? 'قد يمنع رفع الصور الكبيرة وملفات القوالب. ارفعه إلى 20M من إعدادات PHP.' : '');
$met = (int) ini_get('max_execution_time');
$add('server', 'مهلة التنفيذ', ($met === 0 || $met >= 60) ? 'ok' : 'warn', $met ? $met . ' ثانية' : 'بلا حد', ($met && $met < 60) ? 'التحديث والنسخ الاحتياطي قد يحتاجان 60 ثانية أو أكثر.' : '');

// الموقع والإعدادات
$https = stripos((string) ($site['site_url'] ?? ''), 'https://') === 0;
$add('site', 'الاتصال الآمن (HTTPS)', $https ? 'ok' : 'warn', $https ? 'مفعّل' : 'غير مفعّل', $https ? '' : 'فعّل شهادة SSL من الاستضافة ثم غيّر رابط الموقع إلى https:// في الإعدادات. محركات البحث والمتصفحات تفضّله.');
$disp = ini_get('display_errors');
$add('site', 'إخفاء رسائل الأخطاء عن الزوار', ($disp && $disp !== '0' && strtolower($disp) !== 'off') ? 'warn' : 'ok', ($disp && $disp !== '0' && strtolower($disp) !== 'off') ? 'الرسائل تظهر' : 'مخفية', ($disp && $disp !== '0' && strtolower($disp) !== 'off') ? 'في includes/config.php اجعل display_errors = 0 حتى لا تظهر رسائل PHP للزوار.' : '');
$installDir = is_dir($root . 'install');
$add('site', 'مجلد التثبيت install/', $installDir ? 'warn' : 'ok', $installDir ? 'موجود' : 'محذوف', $installDir ? 'احذف مجلد install/ من الاستضافة بعد التثبيت (لا يمكن استخدامه على موقع مثبّت، لكن حذفه أنظف).' : '');
$smtp = trim((string) ($site['smtp_host'] ?? '')) !== '' && trim((string) ($site['smtp_user'] ?? '')) !== '';
$add('site', 'بريد الموقع (SMTP)', $smtp ? 'ok' : 'warn', $smtp ? h2($site['smtp_host']) : 'غير مضبوط', $smtp ? 'جرّبه بزر «إرسال بريد تجريبي» أدناه.' : 'بدونه لا تصل إشعارات النماذج والنشرة البريدية. اضبطه من الإعدادات ← اعدادات الايميل.');
$logo = !empty($site['logo']) && is_file($root . 'files/images/' . $site['logo']);
$add('site', 'شعار الموقع', $logo ? 'ok' : 'warn', $logo ? 'مرفوع' : 'غير موجود', $logo ? '' : 'ارفع الشعار من الإعدادات ← شعار الموقع.');
$banner = is_file($root . 'files/images/banner.png');
$add('site', 'صورة المشاركة الافتراضية', $banner ? 'ok' : 'warn', $banner ? 'موجودة' : 'غير موجودة', $banner ? '' : 'تظهر عند مشاركة الروابط في الشبكات الاجتماعية. ارفعها من الإعدادات.');
$tpl = $site['theme'] ?? 'default';
$tplOk = is_dir($root . 'templates/' . $tpl);
$add('site', 'القالب النشط', $tplOk ? 'ok' : 'bad', h2($tpl), $tplOk ? '' : 'مجلد القالب غير موجود؛ الموقع يعرض القالب الافتراضي. اختر قالباً من «القوالب».');
$add('site', 'إصدار أُعجوبة', 'ok', h2(installedVersion()), '');
$lastBackup = !empty($site['scheduled_backup_last_at']) ? (int) strtotime($site['scheduled_backup_last_at']) : 0;
$add('site', 'آخر نسخة احتياطية تلقائية', $lastBackup && $lastBackup > time() - 14 * 86400 ? 'ok' : 'warn', $lastBackup ? ago(date('Y-m-d H:i:s', $lastBackup)) : 'لا توجد', ($lastBackup && $lastBackup > time() - 14 * 86400) ? '' : 'تُؤخذ أسبوعياً عند تصفّح لوحة التحكم. خذ نسخة الآن من «النسخ الاحتياطي».');

// صلاحيات الكتابة
foreach (['files' => 'رفع الصور والملفات', 'compilation_cache' => 'كاش القوالب', 'backups' => 'النسخ الاحتياطية', 'abma/tmp' => 'الملفات المؤقتة (التحديث والاستيراد)', 'templates' => 'تثبيت القوالب', 'plugins' => 'تثبيت الإضافات'] as $dir => $why) {
    $path = $root . $dir;
    if (!is_dir($path)) @mkdir($path, 0755, true);
    $w = is_dir($path) && is_writable($path);
    $add('perms', $dir . '/', $w ? 'ok' : 'bad', $w ? 'قابل للكتابة' : 'غير قابل للكتابة', $w ? '' : 'لازم لـ' . $why . '. اجعل صلاحية المجلد 755 (أو 775) ومالكه مستخدم الموقع من مدير الملفات.');
}
$htw = is_writable($root . '.htaccess');
$add('perms', '.htaccess', $htw ? 'ok' : 'warn', $htw ? 'قابل للكتابة' : 'للقراءة فقط', $htw ? '' : 'تغيير «روابط المسارات» من الإعدادات يحتاج الكتابة على هذا الملف.');

$stateIcon = ['ok' => 'mdi-check-circle', 'warn' => 'mdi-alert', 'bad' => 'mdi-close-octagon'];
$groups = ['server' => ['الخادم وPHP', 'mdi-server'], 'site' => ['الموقع والإعدادات', 'mdi-web'], 'perms' => ['صلاحيات المجلدات', 'mdi-folder-lock-outline']];
$tally = ['ok' => 0, 'warn' => 0, 'bad' => 0];
foreach ($checks as $g) foreach ($g as $c) $tally[$c['state']]++;
function h2($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
?>
<h4 class="py-3 mb-3"><span class="text-muted fw-light">النظام /</span> صحة الموقع</h4>
<div class="oj-health-sum mb-4" data-oj-raw>
    <div class="is-ok"><b><?php echo $tally['ok']; ?></b><span>سليم</span></div>
    <div class="is-warn"><b><?php echo $tally['warn']; ?></b><span>تنبيه</span></div>
    <div class="is-bad"><b><?php echo $tally['bad']; ?></b><span>يحتاج إصلاحاً</span></div>
    <div class="oj-health-act">
        <button type="button" class="btn btn-outline-primary" data-health="rewrite" data-no-pjax><i class="mdi mdi-link-variant"></i> فحص الروابط</button>
        <button type="button" class="btn btn-outline-primary" data-health="mail" data-no-pjax <?php if (!$smtp) echo 'disabled'; ?>><i class="mdi mdi-email-fast-outline"></i> إرسال بريد تجريبي</button>
        <button type="button" class="btn btn-outline-secondary" data-health="cache" data-no-pjax><i class="mdi mdi-broom"></i> تفريغ الكاش</button>
    </div>
</div>
<div class="row g-4">
<?php foreach ($groups as $gk => [$gt, $gi]): if (empty($checks[$gk])) continue; ?>
    <div class="col-lg-<?php echo $gk === 'perms' ? '12' : '6'; ?>">
        <div class="card h-100"><div class="card-body">
            <h5 class="mb-3"><i class="mdi <?php echo $gi; ?> text-primary"></i> <?php echo $gt; ?></h5>
            <ul class="oj-health-list" data-oj-raw>
            <?php foreach ($checks[$gk] as $c): ?>
                <li class="is-<?php echo $c['state']; ?>">
                    <i class="mdi <?php echo $stateIcon[$c['state']]; ?>"></i>
                    <div><b><?php echo h2($c['label']); ?></b> <span class="oj-health-val"><?php echo $c['value']; ?></span>
                    <?php if ($c['fix']): ?><small><?php echo h2($c['fix']); ?></small><?php endif; ?></div>
                </li>
            <?php endforeach; ?>
            </ul>
        </div></div>
    </div>
<?php endforeach; ?>
</div>
<script>
(function () {
    var box = document.querySelector('.oj-health-sum');
    if (!box || box.hasAttribute('data-ready')) return;
    box.setAttribute('data-ready', '');
    box.addEventListener('click', function (e) {
        var b = e.target.closest('[data-health]'); if (!b) return;
        var act = b.getAttribute('data-health');
        var go = function (to) {
            b.disabled = true;
            $.ajax({ type: 'POST', url: 'api/health', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ action: act, to: to || '' }), dataType: 'json', contentType: 'application/json' })
                .done(function (r) { Swal.fire({ icon: r && r.status ? 'success' : 'error', title: (r && r.title) || (r && r.status ? 'تم' : 'لم ينجح'), text: (r && r.message) || '' }); })
                .fail(function () { Swal.fire({ icon: 'error', title: 'تعذّر الاتصال' }); })
                .always(function () { b.disabled = false; });
        };
        if (act === 'mail') {
            Swal.fire({ title: 'إرسال بريد تجريبي إلى', input: 'email', inputValue: <?php echo json_encode((string) (currentAdmin()['email'] ?? '')); ?>, showCancelButton: true, confirmButtonText: 'إرسال', cancelButtonText: 'إلغاء' })
                .then(function (res) { if (res.isConfirmed && res.value) go(res.value); });
        } else go();
    });
})();
</script>
