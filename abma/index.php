<?php defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini) ?>
<title>الرئيسية</title>
<?php
// ============================================================
//  إحصائيات لوحة التحكم — كل الاستعلامات بسيطة (COUNT / GROUP BY)
//  ومحاطة بالحد الأدنى اللازم، بدون أي تعديل على البيانات
// ============================================================

$arMonthsShort = [1 => "ينا", 2 => "فبر", 3 => "مار", 4 => "أبر", 5 => "ماي", 6 => "يون", 7 => "يول", 8 => "أغس", 9 => "سبت", 10 => "أكت", 11 => "نوف", 12 => "ديس"];

// ---- إجماليات سريعة ----
dbSelect("blogs", "id");
$totalBlogs = $countrows;
dbSelect("blogs", "id", "WHERE date >= ?", [date('Y-m-01')]);
$blogsThisMonth = $countrows;

dbSelect("services", "id");
$totalServices = $countrows;

dbSelect("portfolio", "id");
$totalPortfolio = $countrows;

dbSelect("team", "id");
$totalTeam = $countrows;

dbSelect("clients", "id");
$totalClients = $countrows;

dbSelect("testimonials", "id");
$totalTestimonials = $countrows;
dbSelect("testimonials", "AVG(rating) as avg_rating", "WHERE status = ?", ["active"]);
$avgRating = round((float) ($rows[0]['avg_rating'] ?? 0), 1);

dbSelect("pricing", "id", "WHERE status = ?", ["active"]);
$activePricingPlans = $countrows;

require_once getpath() . 'includes/inbox.php';
dbSelect("contact", "id");
$totalMessages = $countrows;
$formsOn = inboxFormsReady();
if ($formsOn) {
    $totalMessages += (int) $con->query("SELECT COUNT(*) FROM form_entries")->fetchColumn();
}
$unseenMessages = inboxCounts()['total'];

// ---- نمو المحتوى خلال آخر 6 أشهر (مقالات / أعمال / خدمات) ----
$growthMonths = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("-$i months");
    $growthMonths[date('Y-m', $ts)] = $arMonthsShort[(int) date('n', $ts)] . ' ' . date('y', $ts);
}
$fromDate = date('Y-m-01', strtotime('-5 months'));

$blogsGrowthMap = array_fill_keys(array_keys($growthMonths), 0);
dbSelect("blogs", "DATE_FORMAT(date, '%Y-%m') as ym, COUNT(*) as cnt", "WHERE date >= ? GROUP BY ym", [$fromDate]);
if ($countrows >= 1) {
    foreach ($rows as $r) {
        if (isset($blogsGrowthMap[$r['ym']])) {
            $blogsGrowthMap[$r['ym']] = (int) $r['cnt'];
        }
    }
}

$portfolioGrowthMap = array_fill_keys(array_keys($growthMonths), 0);
dbSelect("portfolio", "DATE_FORMAT(date, '%Y-%m') as ym, COUNT(*) as cnt", "WHERE date >= ? GROUP BY ym", [$fromDate]);
if ($countrows >= 1) {
    foreach ($rows as $r) {
        if (isset($portfolioGrowthMap[$r['ym']])) {
            $portfolioGrowthMap[$r['ym']] = (int) $r['cnt'];
        }
    }
}

$servicesGrowthMap = array_fill_keys(array_keys($growthMonths), 0);
dbSelect("services", "DATE_FORMAT(date, '%Y-%m') as ym, COUNT(*) as cnt", "WHERE date >= ? GROUP BY ym", [$fromDate]);
if ($countrows >= 1) {
    foreach ($rows as $r) {
        if (isset($servicesGrowthMap[$r['ym']])) {
            $servicesGrowthMap[$r['ym']] = (int) $r['cnt'];
        }
    }
}

$growthLabels = array_values($growthMonths);
$blogsGrowth = array_values($blogsGrowthMap);
$portfolioGrowth = array_values($portfolioGrowthMap);
$servicesGrowth = array_values($servicesGrowthMap);

// ---- الرسائل خلال آخر 30 يوماً: نموذج التواصل + ردود النماذج ----
$msgDaysMap = [];
for ($i = 29; $i >= 0; $i--) {
    $msgDaysMap[date('Y-m-d', strtotime("-$i days"))] = 0;
}
$formDaysMap = $msgDaysMap;
$fromDay = date('Y-m-d', strtotime('-29 days'));
dbSelect("contact", "DATE(date) as d, COUNT(*) as cnt", "WHERE date >= ? GROUP BY d", [$fromDay]);
foreach (($countrows >= 1 ? $rows : []) as $r) {
    if (isset($msgDaysMap[$r['d']])) $msgDaysMap[$r['d']] = (int) $r['cnt'];
}
if ($formsOn) {
    $st = $con->prepare("SELECT DATE(date) d, COUNT(*) cnt FROM form_entries WHERE date >= ? GROUP BY d");
    $st->execute([$fromDay]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if (isset($formDaysMap[$r['d']])) $formDaysMap[$r['d']] = (int) $r['cnt'];
    }
}
$msgLabels = [];
foreach (array_keys($msgDaysMap) as $d) {
    $ts = strtotime($d);
    $msgLabels[] = (int) date('j', $ts) . ' ' . $arMonthsShort[(int) date('n', $ts)];
}
$msgCounts = array_values($msgDaysMap);
$formCounts = array_values($formDaysMap);
$msg30 = array_sum($msgCounts) + array_sum($formCounts);
$msgPrev30 = 0;
try {
    $from60 = date('Y-m-d', strtotime('-59 days'));
    $st = $con->prepare("SELECT COUNT(*) FROM contact WHERE date >= ? AND date < ?");
    $st->execute([$from60, $fromDay]);
    $msgPrev30 = (int) $st->fetchColumn();
    if ($formsOn) {
        $st = $con->prepare("SELECT COUNT(*) FROM form_entries WHERE date >= ? AND date < ?");
        $st->execute([$from60, $fromDay]);
        $msgPrev30 += (int) $st->fetchColumn();
    }
} catch (\Throwable $e) {
}

// ---- توزيع المحتوى (لدونات) ----
$distributionLabels = ['المقالات', 'الخدمات', 'الأعمال', 'فريق العمل', 'آراء العملاء', 'العملاء'];
$distributionData = [$totalBlogs, $totalServices, $totalPortfolio, $totalTeam, $totalTestimonials, $totalClients];

// ---- أحدث الرسائل غير المقروءة (لكل الأدوار) ----
$latestMessages = inboxLatestUnread(6);

// ---- آخر النشاطات (المالك فقط، بنفس صلاحية صفحة سجل النشاط) ----
$recentActivity = [];
if (isOwner()) {
    dbSelect("logs l LEFT JOIN admins a ON a.id = l.user_id", "l.id, l.date, l.action, l.description, a.username", "ORDER BY l.id DESC LIMIT 8");
    $recentActivity = $rows ?? [];
}
$actionLabels = [
    'login'                    => 'تسجيل دخول',
    'form_create'              => 'إنشاء نموذج',
    'form_update'              => 'تعديل نموذج',
    'inbox_assign'             => 'إسناد رسالة',
    'inbox_reply'              => 'رد على رسالة',
    'contact_delete'           => 'حذف رسالة تواصل',
    'landing_create'           => 'إنشاء صفحة هبوط',
    'landing_update'           => 'تعديل صفحة هبوط',
    'landing_delete'           => 'حذف صفحة هبوط',
    'login_failed'             => 'محاولة دخول فاشلة',
    'user_create'              => 'إنشاء حساب أدمن',
    'user_update'              => 'تعديل حساب أدمن',
    'user_delete'              => 'حذف حساب أدمن',
    'theme_switch'             => 'تبديل القالب',
    'theme_edit_save'          => 'تعديل ملف قالب',
    'theme_edit_create_folder' => 'إنشاء مجلد قالب',
    'theme_edit_delete'        => 'حذف عنصر من القالب',
    'backup_download'          => 'تحميل نسخة احتياطية',
    'home_sections_update'     => 'تعديل ترتيب أقسام الرئيسية',
    'home_raw_edit_save'       => 'تعديل ملف الرئيسية مباشرة',
    'media_upload'             => 'رفع ملف لمكتبة الوسائط',
    'media_delete'             => 'حذف ملف من مكتبة الوسائط',
    'theme_import'             => 'استيراد قالب عبر zip',
];

function h($v)
{
    return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<?php
$ojHello = (int) date('G') < 12 ? 'صباح الخير' : 'مساء الخير';
$ojMe = currentAdmin();
$ojKpis = [
    ['mdi-post-outline', $totalBlogs, 'المقالات', 'blogs', $blogsThisMonth > 0 ? '+' . $blogsThisMonth . ' هذا الشهر' : 'لا جديد هذا الشهر', 'violet', moduleEnabled('blogs')],
    ['mdi-briefcase-outline', $totalPortfolio, 'الأعمال', 'portfolio', 'عرض الكل', 'blue', moduleEnabled('portfolio')],
    ['mdi-account-wrench-outline', $totalServices, 'الخدمات', 'services', 'عرض الكل', 'teal', moduleEnabled('services')],
    ['mdi-email-outline', $totalMessages, 'الرسائل والردود', 'inbox', $unseenMessages > 0 ? $unseenMessages . ' غير مقروءة' : 'لا رسائل جديدة', 'rose', true],
    ['mdi-comment-quote-outline', $totalTestimonials, 'آراء العملاء', 'testimonials', $avgRating > 0 ? 'متوسط ' . $avgRating . ' / 5' : 'بدون تقييم بعد', 'orange', moduleEnabled('testimonials')],
    ['mdi-tag-outline', $activePricingPlans, 'باقات فعّالة', 'pricing', 'إدارة الباقات', 'green', moduleEnabled('pricing')],
    ['mdi-account-group-outline', $totalTeam, 'فريق العمل', 'team', 'عرض الكل', 'blue', moduleEnabled('team')],
    ['mdi-domain', $totalClients, 'العملاء', 'clients', 'عرض الكل', 'teal', moduleEnabled('clients')],
];
?>
<section class="oj-hero mb-4">
    <div class="oj-hero-t">
        <span class="oj-hero-date"><i class="mdi mdi-calendar-blank-outline"></i><?php echo function_exists('arabicDate') ? arabicDate(date('Y-m-d H:i:s')) : date('Y-m-d') ?></span>
        <h1><?php echo $ojHello; ?>، <?php echo h($ojMe['username'] ?? ''); ?> 👋</h1>
        <p>هذه نظرة سريعة على موقع <b><?php echo h($site['name'] ?? ''); ?></b> اليوم.</p>
        <div class="oj-hero-cta">
            <?php if (moduleEnabled('blogs')): ?><a class="btn btn-light" href="blogs/new"><i class="mdi mdi-plus"></i> مقال جديد</a><?php endif; ?>
            <a class="btn oj-btn-glass" href="../" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new"></i> عرض الموقع</a>
            <?php if (isOwner()): ?><a class="btn oj-btn-glass" href="templates"><i class="mdi mdi-palette-swatch-outline"></i> القوالب</a><?php endif; ?>
        </div>
    </div>
    <div class="oj-hero-art" aria-hidden="true">
        <svg viewBox="0 0 200 160" width="230"><g fill="none" stroke="currentColor" stroke-width="2"><rect x="18" y="20" width="164" height="112" rx="14"/><path d="M18 44h164"/><circle cx="34" cy="32" r="3"/><circle cx="46" cy="32" r="3"/><circle cx="58" cy="32" r="3"/><rect x="34" y="60" width="60" height="56" rx="8"/><path d="M110 64h56M110 80h44M110 96h52M110 112h30"/></g><circle cx="176" cy="22" r="10" fill="#ffd36b"/></svg>
    </div>
</section>

<?php
// ===== قائمة «ابدأ هنا» للمالك: خطوات الإعداد الأساسية، تختفي حين تكتمل أو عند إخفائها =====
if (isOwner()) {
    if (isset($_GET['setup_dismiss'])) { saveSetting('setup_dismissed', '1'); $site['setup_dismissed'] = '1'; }
    if (isset($_GET['setup_show'])) { saveSetting('setup_dismissed', '0'); $site['setup_dismissed'] = '0'; }
}
if (isOwner() && (string) ($site['setup_dismissed'] ?? '0') !== '1'):
    $imgDir = getpath() . 'files/images/';
    $hasLogo = !empty($site['logo']) && $site['logo'] !== 'ojuba-logo.png' && is_file($imgDir . $site['logo']);
    dbSelect("pages", "id", "LIMIT 1"); $hasPages = $countrows > 0;
    $hasContent = $totalBlogs > 0 || $totalServices > 0 || $totalPortfolio > 0 || $hasPages;
    $hasSocial = false;
    foreach (['facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'snapchat', 'tiktok', 'whatsapp_number'] as $__s) { if (!empty($site[$__s])) { $hasSocial = true; break; } }
    $me2fa = false;
    if (adminsTotpColumnsExist() && !empty($_SESSION['user_id'])) { dbSelect("admins", "totp_enabled", "WHERE id = ? LIMIT 1", [(int) $_SESSION['user_id']]); $me2fa = !empty($rows[0]['totp_enabled']); }
    $setupSteps = [
        ['mdi-card-text-outline', 'اسم الموقع ووصفه', 'يظهران في نتائج البحث وعند مشاركة الروابط.', 'settings#sec-1', trim(strip_tags((string) ($site['description'] ?? $site['description_en'] ?? ''))) !== ''],
        ['mdi-image-filter-center-focus', 'شعار الموقع', 'ارفع شعارك بدل شعار أُعجوبة الافتراضي.', 'settings#sec-5', $hasLogo],
        ['mdi-palette-swatch-outline', 'قالب يناسب نشاطك', 'اختر من القوالب المثبّتة أو من متجر القوالب، وعاينه على محتواك.', 'templates', ($site['theme'] ?? 'default') !== 'default' || !empty($site['theme_custom_default'])],
        ['mdi-file-document-edit-outline', 'أول محتوى', 'أضف صفحة «من نحن» أو مقالاً أو خدمة.', moduleEnabled('blogs') ? 'blogs/new' : 'pages/new', $hasContent],
        ['mdi-image-outline', 'صورة المشاركة الافتراضية', 'تظهر عند مشاركة الصفحات التي لا تملك صورة.', 'settings#sec-4', is_file($imgDir . 'banner.png')],
        ['mdi-share-variant-outline', 'حسابات التواصل', 'أضف واتساب وحسابات التواصل لتظهر في الموقع.', 'settings#sec-2', $hasSocial],
        ['mdi-email-fast-outline', 'بريد الموقع (SMTP)', 'لإرسال رسائل النماذج والنشرة البريدية بثقة.', 'settings#sec-3', trim((string) ($site['smtp_host'] ?? '')) !== ''],
        ['mdi-shield-key-outline', 'التحقق بخطوتين', 'حماية إضافية لحسابك في لوحة التحكم.', 'account', $me2fa],
    ];
    $setupDone = count(array_filter($setupSteps, function ($x) { return $x[4]; }));
    $setupTotal = count($setupSteps);
    if ($setupDone < $setupTotal):
        $setupPct = (int) round($setupDone / $setupTotal * 100);
?>
<section class="card oj-setup mb-4" data-oj-raw>
    <div class="card-body">
        <div class="oj-setup-head">
            <div>
                <h5 class="mb-1"><i class="mdi mdi-rocket-launch-outline"></i> ابدأ هنا: جهّز موقعك</h5>
                <p class="text-muted mb-0">أكملت <?php echo $setupDone; ?> من <?php echo $setupTotal; ?> خطوات.</p>
            </div>
            <div class="oj-setup-meter"><span style="width:<?php echo $setupPct; ?>%"></span></div>
            <a class="btn btn-sm btn-outline-secondary" href="?setup_dismiss=1"><i class="mdi mdi-eye-off-outline"></i> إخفاء</a>
        </div>
        <ul class="oj-setup-list">
            <?php foreach ($setupSteps as $st): ?>
            <li class="<?php echo $st[4] ? 'is-done' : ''; ?>">
                <a href="<?php echo h($st[3]); ?>">
                    <span class="oj-setup-ic"><i class="mdi <?php echo $st[4] ? 'mdi-check' : h($st[0]); ?>"></i></span>
                    <span class="oj-setup-tx"><b><?php echo h($st[1]); ?></b><small><?php echo h($st[2]); ?></small></span>
                    <?php if (!$st[4]): ?><i class="mdi mdi-chevron-left oj-setup-go"></i><?php endif; ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endif; endif; ?>

<div class="oj-stats mb-4">
    <?php foreach ($ojKpis as $k): if (!$k[6]) continue; ?>
    <a class="oj-stat oj-c-<?php echo $k[5]; ?>" href="<?php echo $k[3]; ?>">
        <span class="oj-stat-ic"><i class="mdi <?php echo $k[0]; ?>"></i></span>
        <span class="oj-stat-b">
            <b><?php echo (int) $k[1]; ?></b>
            <span><?php echo $k[2]; ?></span>
            <small><?php echo h($k[4]); ?></small>
        </span>
    </a>
    <?php endforeach; ?>
</div>

<div class="row gy-4 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">نمو المحتوى</h5>
                    <p class="text-muted mb-0 small">مقالات، أعمال، وخدمات — آخر 6 أشهر</p>
                </div>
            </div>
            <div class="card-body">
                <div id="chartContentGrowth"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h5 class="mb-0">توزيع المحتوى</h5>
                <p class="text-muted mb-0 small">جميع أقسام الموقع</p>
            </div>
            <div class="card-body">
                <div id="chartContentDistribution"></div>
            </div>
        </div>
    </div>
</div>

<div class="row gy-4 mb-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0">الرسائل والردود</h5>
                        <p class="text-muted mb-0 small">آخر 30 يوماً — نموذج التواصل وكل نماذجك</p>
                    </div>
                    <div class="text-end">
                        <div class="fs-4 fw-bold lh-1"><?php echo (int) $msg30 ?></div>
                        <?php if ($msgPrev30 > 0 || $msg30 > 0):
                            $diff = $msgPrev30 > 0 ? round(($msg30 - $msgPrev30) / $msgPrev30 * 100) : null; ?>
                        <small class="<?php echo $diff === null ? 'text-muted' : ($diff >= 0 ? 'text-success' : 'text-danger') ?>">
                            <?php echo $diff === null ? 'لا بيانات للفترة السابقة' : (($diff >= 0 ? '+' : '') . $diff . '% عن الـ30 يوماً السابقة') ?>
                        </small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div id="chartMessages"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">أحدث الرسائل</h5>
                <a href="inbox" class="small">صندوق الوارد</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($latestMessages)): ?>
                <p class="text-muted text-center py-5 mb-0">لا توجد رسائل غير مقروءة 🎉</p>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($latestMessages as $m): ?>
                    <a class="list-group-item list-group-item-action" href="inbox?open=<?php echo h($m['key']) ?>">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="me-2" style="min-width:0">
                                <p class="mb-0 fw-medium"><?php echo h($m['name']) ?: '—' ?></p>
                                <p class="mb-0 text-muted small"><i class="mdi <?php echo strpos($m['key'], 'c-') === 0 ? 'mdi-email-outline' : 'mdi-form-select' ?>"></i> <?php echo h($m['source']) ?></p>
                                <p class="mb-0 small text-truncate" style="max-width:230px;"><?php echo h($m['preview']) ?></p>
                            </div>
                            <span class="badge bg-label-dark rounded-pill flex-shrink-0"><?php echo function_exists('ago') ? ago($m['date']) : '' ?></span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (isOwner()): ?>
<div class="row gy-4 mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">آخر النشاطات</h5>
                <a href="logs" class="small">سجل النشاط الكامل</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentActivity)): ?>
                <p class="text-muted text-center py-5 mb-0">لا يوجد أي نشاط مسجّل حتى الآن</p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($recentActivity as $a): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <span class="badge bg-label-primary me-1"><?php echo h($actionLabels[$a['action']] ?? $a['action'] ?? '—') ?></span>
                            <span class="text-muted small"><?php echo h($a['username'] ?? '—') ?></span>
                            <?php if (!empty($a['description'])): ?>
                            <span class="small"> — <?php echo h($a['description']) ?></span>
                            <?php endif; ?>
                        </div>
                        <span class="badge bg-label-dark rounded-pill"><?php echo function_exists('ago') ? ago($a['date']) : '' ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1/dist/apexcharts.min.js"></script>
<script>
(function () {
    if (typeof ApexCharts === 'undefined') return;

    var growthLabels = <?php echo json_encode($growthLabels, JSON_UNESCAPED_UNICODE) ?>;
    var blogsGrowth = <?php echo json_encode($blogsGrowth) ?>;
    var portfolioGrowth = <?php echo json_encode($portfolioGrowth) ?>;
    var servicesGrowth = <?php echo json_encode($servicesGrowth) ?>;

    var msgLabels = <?php echo json_encode($msgLabels, JSON_UNESCAPED_UNICODE) ?>;
    var msgCounts = <?php echo json_encode($msgCounts) ?>;
    var formCounts = <?php echo json_encode($formCounts) ?>;
    var formsOn = <?php echo $formsOn ? 'true' : 'false' ?>;

    var distributionLabels = <?php echo json_encode($distributionLabels, JSON_UNESCAPED_UNICODE) ?>;
    var distributionData = <?php echo json_encode($distributionData) ?>;

    // ألوان متسقة مع القالب
    var palette = ['#696cff', '#71dd37', '#ff3e1d', '#ffab00', '#03c3ec', '#233446'];

    // 1) نمو المحتوى — Area Chart متعدد السلاسل
    new ApexCharts(document.querySelector('#chartContentGrowth'), {
        chart: { type: 'area', height: 300, toolbar: { show: false }, fontFamily: 'inherit' },
        series: [
            { name: 'المقالات', data: blogsGrowth },
            { name: 'الأعمال', data: portfolioGrowth },
            { name: 'الخدمات', data: servicesGrowth }
        ],
        colors: [palette[0], palette[3], palette[4]],
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth', width: 2 },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
        xaxis: { categories: growthLabels },
        yaxis: { labels: { formatter: function (v) { return Math.round(v); } } },
        legend: { position: 'top', horizontalAlign: 'center' },
        grid: { strokeDashArray: 4 }
    }).render();

    // 2) توزيع المحتوى — Donut
    new ApexCharts(document.querySelector('#chartContentDistribution'), {
        chart: { type: 'donut', height: 300, fontFamily: 'inherit' },
        series: distributionData,
        labels: distributionLabels,
        colors: palette,
        legend: { position: 'bottom' },
        dataLabels: { enabled: true, formatter: function (val) { return Math.round(val) + '%'; } },
        plotOptions: { pie: { donut: { labels: { show: true, total: { show: true, label: 'الإجمالي' } } } } }
    }).render();

    // 3) رسائل التواصل — Bar Chart
    new ApexCharts(document.querySelector('#chartMessages'), {
        chart: { type: 'bar', height: 300, stacked: true, toolbar: { show: false }, fontFamily: 'inherit' },
        series: formsOn ? [{ name: 'نموذج التواصل', data: msgCounts }, { name: 'ردود النماذج', data: formCounts }] : [{ name: 'رسائل', data: msgCounts }],
        colors: [palette[2], palette[0]],
        plotOptions: { bar: { borderRadius: 3, columnWidth: '55%' } },
        dataLabels: { enabled: false },
        legend: { position: 'top', horizontalAlign: 'left' },
        xaxis: { categories: msgLabels, labels: { rotate: -45, hideOverlappingLabels: true }, tickAmount: 10 },
        yaxis: { labels: { formatter: function (v) { return Math.round(v); } } },
        grid: { strokeDashArray: 4 }
    }).render();
})();
</script>
