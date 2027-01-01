<?php
/**
 * =====================================================================
 *  غلاف لوحة التحكم (Ojuba Admin Shell) — قائمة جانبية + شريط علوي
 * ---------------------------------------------------------------------
 *  - الصفحات نفسها لم تتغيّر: تُطبع داخل <main class="oj-page"> كما كانت
 *    داخل .container-xxl، وتبقى مكوّنات Materialize/Bootstrap (core.css)
 *    متاحة لها كما هي.
 *  - الهوية: assets/vendor/css/rtl/theme-ojuba(-dark).css (مولَّدة من
 *    theme-semi-dark بتدوير لون Materialize البنفسجي إلى بنفسجي أُعجوبة)
 *    + assets/css/ojuba-admin.css (الغلاف وتحسين المكوّنات والوضع الليلي).
 *  - القائمة معرَّفة كمصفوفة واحدة $ojMenu أدناه: لإضافة رابط جديد أضف
 *    عنصراً بنفس الشكل (لا HTML يدوي).
 *  - النسخة القديمة محفوظة في _backup-admin-ui/ بجذر الموقع.
 * =====================================================================
 */
// مطلوب لشارة "الإصدار والتحديثات" فقط — قراءة من settings بلا اتصال شبكة.
require_once 'includes/updater.php';

$ojSelf = setTitle(escUrl($_SERVER['PHP_SELF']));
if ($ojSelf === 'abma_plugin') {
    $ojSelf = 'plugin:' . preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['p'] ?? '')) . '/' . preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['page'] ?? ''));
}
$ojAdmin = currentAdmin();
$ojOwner = isOwner();

// صندوق الوارد الموحّد (رسائل التواصل + ردود النماذج): العدد غير المقروء + آخر 5 (للشارة وقائمة الإشعارات)
require_once getpath() . 'includes/inbox.php';
$ojUnseen = inboxCounts()['total'];
$ojUnseenList = $ojUnseen ? inboxLatestUnread(5) : [];

$ojUpdate = false;
if ($ojOwner && function_exists('updaterAvailableInfo')) {
    $ojUpd = updaterAvailableInfo();
    $ojUpdate = !empty($ojUpd['available']);
}

/*
 * عنصر القائمة: [أيقونة mdi, العنوان, الرابط, [مفاتيح الصفحات الفعّالة], شرط الظهور, شارة اختيارية]
 * مفتاح الصفحة = setTitle(PHP_SELF) مثل "blogs_all" أو "abma_templates".
 */
$ojMod = function ($k) { return moduleEnabled($k); };
$ojCrud = function ($m) { return [$m . '_all', $m . '_edit', $m . '_new']; };
$ojMail = function ($keys) { return array_map(function ($k) { return 'mailing_' . $k; }, $keys); };
/*
 * المجموعات: 'مفتاح' => ['العنوان', [العناصر]]. المفتاح يُستخدم لحفظ حالة الطيّ (localStorage: oj-nav).
 * عنصر فرعي: ضع مصفوفة العناصر الأبناء بالموضع 7 (الرابط يصبح null) — يُفتح تلقائياً إن كان أحد أبنائه نشطاً.
 */
$ojMenu = [
    'home' => ['', [
        ['mdi-view-dashboard-outline', 'الرئيسية', 'dashboard', ['abma_index'], true],
        ['mdi-inbox-arrow-down-outline', 'صندوق الوارد', 'inbox', ['abma_inbox', 'contacts_all'], true, $ojUnseen ?: null],
    ]],
    'content' => ['المحتوى', [
        ['mdi-book-open-page-variant-outline', 'الصفحات', 'pages', $ojCrud('pages'), $ojMod('pages')],
        ['mdi-post-outline', 'المقالات', null, [], $ojMod('blogs'), null, false, [
            ['mdi-format-list-bulleted', 'كل المقالات', 'blogs', ['blogs_all', 'blogs_edit'], true, ($ojOwner && function_exists('blogsPendingCount') && ($ojPend = blogsPendingCount())) ? (string) $ojPend : null],
            ['mdi-plus', 'مقالة جديدة', 'blogs/new', ['blogs_new'], true],
            ['mdi-shape-outline', 'التصنيفات', 'blog-categories', ['abma_blog_categories'], $ojMod('blog_categories')],
            ['mdi-rss', 'سحب المقالات (RSS)', 'feeds', $ojCrud('feeds'), $ojOwner && $ojMod('feeds')],
        ]],
        ['mdi-account-wrench-outline', 'الخدمات', 'services', $ojCrud('services'), $ojMod('services')],
        ['mdi-briefcase-outline', 'معرض الأعمال', null, [], $ojMod('portfolio'), null, false, [
            ['mdi-format-list-bulleted', 'كل الأعمال', 'portfolio', ['portfolio_all', 'portfolio_edit'], true],
            ['mdi-plus', 'عمل جديد', 'portfolio/new', ['portfolio_new'], true],
            ['mdi-folder-outline', 'الفئات', 'categories', ['abma_categories'], $ojMod('categories')],
        ]],
        ['mdi-image-multiple-outline', 'مكتبة الوسائط', 'media', ['media_index'], true],
        ['mdi-delete-restore', 'سلة المحذوفات', 'trash', ['abma_trash'], true, (function_exists('contentTrashCount') ? contentTrashCount() : 0) ?: null],
    ]],
    'sections' => ['أقسام الموقع', [
        ['mdi-account-group-outline', 'فريق العمل', 'team', $ojCrud('team'), $ojMod('team')],
        ['mdi-comment-quote-outline', 'آراء العملاء', 'testimonials', $ojCrud('testimonials'), $ojMod('testimonials')],
        ['mdi-domain', 'العملاء', 'clients', $ojCrud('clients'), $ojMod('clients')],
        ['mdi-help-circle-outline', 'الأسئلة الشائعة', 'faq', $ojCrud('faq'), $ojMod('faq')],
        ['mdi-chart-box-outline', 'الإحصائيات', 'stats', $ojCrud('stats'), $ojMod('stats')],
        ['mdi-tag-outline', 'باقات الأسعار', 'pricing', $ojCrud('pricing'), $ojMod('pricing')],
        ['mdi-map-marker-outline', 'الفروع', 'branches', $ojCrud('branches'), $ojMod('branches')],
        ['mdi-certificate-outline', 'الشهادات والجوائز', 'certificates', $ojCrud('certificates'), $ojMod('certificates')],
    ]],
    'marketing' => ['التسويق', [
        ['mdi-email-fast-outline', 'مراسلة البريد', null, [], $ojOwner && $ojMod('mailing'), null, false, [
            ['mdi-account-multiple-outline', 'القوائم وجهات الاتصال', 'mailing/lists', $ojMail(['lists', 'lists-new', 'lists-edit', 'contacts', 'contacts-new', 'contacts-edit', 'contacts-bulk', 'contacts-import']), true],
            ['mdi-send-outline', 'الحملات', 'mailing/campaigns', $ojMail(['campaigns', 'campaigns-new', 'campaigns-view']), true],
            ['mdi-email-edit-outline', 'إرسال مباشر', 'mailing/direct', $ojMail(['direct']), true],
        ]],
        ['mdi-form-select', 'النماذج', 'forms', ['forms_all', 'forms_edit', 'forms_entries'], $ojOwner && $ojMod('forms')],
        ['mdi-rocket-launch-outline', 'صفحات الهبوط', 'landing', ['landing_all', 'landing_edit'], $ojOwner && $ojMod('landing')],
        ['mdi-bullhorn-outline', 'الإعلانات', 'ads', $ojCrud('ads'), $ojOwner && $ojMod('ads')],
    ]],
    'sport' => ['الرياضة', [
        ['mdi-soccer', 'جدول المباريات', 'matches', $ojCrud('matches'), $ojOwner && $ojMod('matches')],
        ['mdi-podium-gold', 'جدول الترتيب', 'standings', $ojCrud('standings'), $ojOwner && $ojMod('standings')],
        ['mdi-youtube', 'الفيديوهات', 'videos', $ojCrud('videos'), $ojOwner && $ojMod('videos')],
    ]],
    'design' => ['المظهر', [
        ['mdi-palette-swatch-outline', 'القوالب', 'templates', ['abma_templates'], $ojOwner, ($ojOwner && ($ojThemeUpd = count(themeMarketUpdatesCached()))) ? (string) $ojThemeUpd : null],
        ['mdi-palette-outline', 'تخصيص الألوان والخطوط', 'customize', ['abma_customize'], $ojOwner],
        ['mdi-view-dashboard-edit-outline', 'ترتيب أقسام الرئيسية', 'home', ['home_index'], $ojOwner],
        ['mdi-code-tags', 'تحرير القالب', 'theme-editor', ['theme-editor_index'], $ojOwner],
        ['mdi-magic-staff', 'معالج نوع النشاط', 'wizard', ['abma_wizard'], $ojOwner],
    ]],
    'system' => ['الإعدادات والنظام', [
        ['mdi-cog-outline', 'إعدادات الموقع', 'settings', ['settings_settings'], $ojOwner],
        ['mdi-puzzle-outline', (function_exists('adminLang') && adminLang() === 'en') ? 'Modules' : 'الإضافات', 'addons', ['addons_index'], $ojOwner],
        ['mdi-power-plug-outline', 'الإضافات البرمجية', 'plugins', ['abma_plugins'], $ojOwner, ($ojOwner && ($ojPlugUpd = count(pluginMarketUpdatesCached()))) ? (string) $ojPlugUpd : null],
        ['mdi-account-key-outline', 'المستخدمون', 'users', $ojCrud('users'), $ojOwner],
        ['mdi-history', 'سجل النشاط', 'logs', ['logs_all'], $ojOwner],
        ['mdi-cloud-download-outline', 'النسخ الاحتياطي', 'backup', ['backup_index'], $ojOwner],
        ['mdi-heart-pulse', 'صحة الموقع', 'health', ['abma_health'], $ojOwner],
        ['mdi-update', 'الإصدار والتحديثات', 'updates', ['updates_index'], $ojOwner, $ojUpdate ? 'جديد' : null],
        ['mdi-code-braces', 'دليل المصممين', 'developers', ['abma_developers'], $ojOwner],
    ]],
];

// صفحات الإضافات البرمجية المفعّلة (ojuba_add_admin_page) كمجموعة مستقلة قبل «المظهر»
$ojPlugItems = [];
foreach ($GLOBALS['ojuba_plugin_pages'] ?? [] as $ojPk => $ojPg) {
    if ($ojPg['menu'] && ($ojPg['role'] === 'editor' || $ojOwner)) {
        $ojPlugItems[] = [$ojPg['icon'], htmlspecialchars($ojPg['title'], ENT_QUOTES, 'UTF-8'), 'plugin/' . $ojPk, ['plugin:' . $ojPk], true];
    }
}
if ($ojPlugItems) {
    $ojPos = array_search('design', array_keys($ojMenu), true);
    $ojMenu = array_slice($ojMenu, 0, $ojPos, true) + ['plugins' => ['الإضافات', $ojPlugItems]] + array_slice($ojMenu, $ojPos, null, true);
}
$ojMenu = apply_filters('ojuba_admin_menu', $ojMenu);

// صلاحيات المحرّر: إخفاء الأقسام غير المسموحة من القائمة
if (!$ojOwner && function_exists('adminCan')) {
    $ojAllowed = function ($it) { return empty($it[2]) || adminCan(adminSectionForPath($it[2])); };
    foreach ($ojMenu as $ojGk => $ojG) {
        $ojItems = [];
        foreach ($ojG[1] as $ojIt) {
            if (!empty($ojIt[7]) && is_array($ojIt[7])) {
                $ojIt[7] = array_values(array_filter($ojIt[7], $ojAllowed));
                if (!$ojIt[7] || !adminCan(adminSectionForPath($ojIt[7][0][2] ?? ''))) continue;
            } elseif (!$ojAllowed($ojIt)) continue;
            $ojItems[] = $ojIt;
        }
        $ojMenu[$ojGk][1] = $ojItems;
    }
}

/* رابط واحد بالقائمة */
$ojLink = function ($it, $cls = '') use ($ojSelf) {
    $active = in_array($ojSelf, $it[3], true);
    $h = '<a href="' . $it[2] . '" class="' . trim($cls . ($active ? ' active' : '')) . '"'
        . (!empty($it[6]) ? ' target="_blank" rel="noopener"' : '') . ($active ? ' aria-current="page"' : '') . '>'
        . '<i class="mdi ' . $it[0] . '"></i><span>' . $it[1] . '</span>';
    if ($it[2] === 'inbox') $h .= '<b class="oj-nav-badge" data-oj-inbox-count' . (empty($it[5]) ? ' hidden' : '') . '>' . (int) $it[5] . '</b>';
    elseif (!empty($it[5])) $h .= '<b class="oj-nav-badge' . (is_numeric($it[5]) ? '' : ' is-new') . '">' . $it[5] . '</b>';
    if (!empty($it[6])) $h .= '<i class="mdi mdi-open-in-new oj-ext"></i>';
    return $h . '</a>';
};
$ojName = $ojAdmin['username'] ?? 'المدير';
$ojRole = ($ojAdmin['role'] ?? '') === 'owner' ? 'مالك الموقع' : 'محرّر';
$ojInitial = mb_substr(trim($ojName), 0, 1, 'UTF-8');
$ojSiteName = $site['name'] ?? 'أُعجوبة';
?>
<!DOCTYPE html>

<?php $ojEn = function_exists('adminLang') && adminLang() === 'en'; $ojCss = $ojEn ? 'assets/vendor/css/' : 'assets/vendor/css/rtl/'; ?>
<html lang="<?php echo $ojEn ? 'en' : 'ar'; ?>" class="light-style" dir="<?php echo $ojEn ? 'ltr' : 'rtl'; ?>" data-theme="theme-default" data-assets-path="assets/">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="_csrf" content="<?php echo $csrf->header(); ?>">
    <meta name="theme-color" content="#1b1440">

    <base href="<?php echo $site["site_url"]; ?>abma/" />

    <script>
        (function () {
            var t = 'light';
            try { t = localStorage.getItem('theme') || (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); } catch (e) {}
            window.__ojTheme = t;
            var h = document.documentElement;
            h.className = t === 'dark' ? 'dark-style' : 'light-style';
            h.setAttribute('data-oj-theme', t);
        })();
    </script>

    <link rel="stylesheet" href="assets/vendor/fonts/materialdesignicons.css" />
    <link rel="stylesheet" href="assets/vendor/fonts/flag-icons.css" />
    <link rel="stylesheet" href="assets/vendor/libs/node-waves/node-waves.css" />

    <link rel="stylesheet" href="<?php echo $ojCss; ?>core.css" class="template-customizer-core-css" />
    <link rel="stylesheet" href="<?php echo $ojCss; ?>theme-ojuba.css" class="template-customizer-theme-css" />
    <script>
        if (window.__ojTheme === 'dark') {
            document.querySelector('.template-customizer-core-css').href = '<?php echo $ojCss; ?>core-dark.css';
            document.querySelector('.template-customizer-theme-css').href = '<?php echo $ojCss; ?>theme-ojuba-dark.css';
        }
    </script>

    <link rel="stylesheet" href="assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
    <link rel="stylesheet" href="assets/vendor/libs/typeahead-js/typeahead.css" />
    <link rel="stylesheet" href="assets/vendor/libs/datatables-bs5/datatables.bootstrap5.css" />
    <link rel="stylesheet" href="assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.css" />
    <link rel="stylesheet" href="assets/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.css" />
    <link rel="stylesheet" href="assets/vendor/libs/datatables-checkboxes-jquery/datatables.checkboxes.css" />
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png" />
    <link rel="icon" href="assets/img/favicon.ico" sizes="any" />
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" />
    <link rel="stylesheet" href="assets/css/ojuba-admin.css?v=48" />

    <?php if ($ojEn): ?><script src="assets/js/i18n-en.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/i18n-en.js'); ?>"></script>
    <?php if ($ojX = adminI18nExtra()): ?><script data-oj-noi18n>Object.assign(window.OJ_I18N, <?php echo json_encode($ojX, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>);</script><?php endif; ?>
    <script src="assets/js/ojuba-i18n.js?v=6"></script><?php endif; ?>
    <script src="assets/vendor/libs/jquery/jquery.js"></script>
    <script src="assets/js/ojuba-pjax-guard.js?v=1"></script>
    <script src="js/csrf-header.js"></script>
    <script src="assets/vendor/js/helpers.js"></script>
    <script src="assets/js/config.js"></script>
    <script src="../js/sweetalert2.all.min.js"></script>
    <script src="../js/js.cookie.min.js"></script>
    <script src="../js/functions.js"></script>
    <?php do_action('ojuba_admin_head'); ?>
</head>

<body class="oj-body">
    <div class="oj-progress" id="ojProgress"></div>
    <div class="oj-app">

        <aside class="oj-side" id="ojSide" aria-label="القائمة الرئيسية">
            <a class="oj-brand" href="dashboard">
                <span class="oj-brand-mark"><img src="assets/img/ojuba-mark.png" width="40" height="40" alt="أُعجوبة"></span>
                <span class="oj-brand-text"><b>أُعجوبة</b><small><?php echo htmlspecialchars($ojSiteName, ENT_QUOTES, 'UTF-8'); ?></small></span>
            </a>

            <button type="button" class="oj-find" data-oj-palette>
                <i class="mdi mdi-magnify"></i><span>بحث سريع…</span><kbd class="ltr">Ctrl K</kbd>
            </button>

            <nav class="oj-nav" id="ojNav" data-page="<?php echo htmlspecialchars($ojSelf, ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach ($ojMenu as $ojKey => $ojGrp):
                    list($ojGroupTitle, $ojItems) = $ojGrp;
                    $ojVisible = array_filter($ojItems, function ($it) { return !empty($it[4]); });
                    if (!$ojVisible) continue;
                    $ojGrpActive = false;
                    foreach ($ojVisible as $it) {
                        if (in_array($ojSelf, $it[3], true)) $ojGrpActive = true;
                        if (!empty($it[7])) foreach ($it[7] as $k) if (!empty($k[4]) && in_array($ojSelf, $k[3], true)) $ojGrpActive = true;
                    } ?>
                    <div class="oj-nav-g<?php echo $ojGrpActive ? ' has-active' : ''; ?>" data-g="<?php echo $ojKey; ?>">
                        <?php if ($ojGroupTitle !== ''): ?>
                            <button type="button" class="oj-nav-h" aria-expanded="true"><span><?php echo $ojGroupTitle; ?></span><i class="mdi mdi-chevron-down"></i></button>
                        <?php endif; ?>
                        <div class="oj-nav-c"><div>
                            <?php foreach ($ojVisible as $it):
                                if (!empty($it[7])):
                                    $ojKids = array_filter($it[7], function ($k) { return !empty($k[4]); });
                                    if (!$ojKids) continue;
                                    $ojOpen = false;
                                    foreach ($ojKids as $k) if (in_array($ojSelf, $k[3], true)) $ojOpen = true; ?>
                                    <div class="oj-nav-sub<?php echo $ojOpen ? ' is-open has-active' : ''; ?>" data-s="<?php echo $ojKey . '-' . md5($it[1]); ?>">
                                        <button type="button" class="oj-nav-p" aria-expanded="<?php echo $ojOpen ? 'true' : 'false'; ?>"><i class="mdi <?php echo $it[0]; ?>"></i><span><?php echo $it[1]; ?></span><i class="mdi mdi-chevron-down oj-chev"></i></button>
                                        <div class="oj-nav-kids"><div>
                                            <?php foreach ($ojKids as $k) echo $ojLink($k, 'oj-kid'); ?>
                                        </div></div>
                                    </div>
                                <?php else:
                                    echo $ojLink($it);
                                endif;
                            endforeach; ?>
                        </div></div>
                    </div>
                <?php endforeach; ?>
            </nav>
            <script>
                /* حالة طيّ المجموعات/القوائم الفرعية (قبل الرسم لتفادي الوميض) */
                window.ojNavState = function () {
                    var st = {}; try { st = JSON.parse(localStorage.getItem('oj-nav') || '{}') || {}; } catch (e) {}
                    document.querySelectorAll('#ojNav .oj-nav-g').forEach(function (g) {
                        var closed = st['g:' + g.dataset.g] === 0 && !g.classList.contains('has-active');
                        g.classList.toggle('is-closed', closed);
                        var h = g.querySelector('.oj-nav-h'); if (h) h.setAttribute('aria-expanded', closed ? 'false' : 'true');
                    });
                    document.querySelectorAll('#ojNav .oj-nav-sub').forEach(function (s) {
                        var open = s.classList.contains('has-active') || st['s:' + s.dataset.s] === 1;
                        s.classList.toggle('is-open', open);
                        s.querySelector('.oj-nav-p').setAttribute('aria-expanded', open ? 'true' : 'false');
                    });
                };
                ojNavState();
            </script>

            <div class="oj-side-foot">
                <a class="oj-foot-site" href="../" target="_blank" rel="noopener">
                    <i class="mdi mdi-rocket-launch-outline"></i>
                    <span><b>عرض الموقع</b><small class="ltr"><?php echo htmlspecialchars(preg_replace('#^https?://#', '', rtrim($site['site_url'], '/')), ENT_QUOTES, 'UTF-8'); ?></small></span>
                </a>
                <?php if (function_exists('installedVersion')): ?><div class="oj-ver">الإصدار <span class="ltr"><?php echo htmlspecialchars(installedVersion(), ENT_QUOTES, 'UTF-8'); ?></span></div><?php endif; ?>
            </div>
        </aside>
        <div class="oj-scrim" data-side-close></div>

        <div class="oj-main">
            <header class="oj-top">
                <button class="oj-icon-btn oj-burger" type="button" data-side-open aria-label="القائمة"><i class="mdi mdi-menu"></i></button>
                <div class="oj-crumb">
                    <small><a href="dashboard">لوحة التحكم</a></small>
                    <b id="ojTitle">&nbsp;</b>
                </div>

                <div class="oj-top-actions">
                    <button class="oj-icon-btn d-none d-md-grid" type="button" data-oj-palette title="بحث سريع (Ctrl K)" aria-label="بحث سريع"><i class="mdi mdi-magnify"></i></button>
                    <a class="oj-icon-btn" href="../" target="_blank" rel="noopener" title="عرض الموقع" aria-label="عرض الموقع"><i class="mdi mdi-open-in-new"></i></a>
                    <a class="oj-icon-btn oj-lang-btn" href="<?php echo htmlspecialchars(adminLangSwitchUrl($ojEn ? 'ar' : 'en'), ENT_QUOTES, 'UTF-8'); ?>" data-no-pjax data-oj-noi18n title="<?php echo $ojEn ? 'العربية' : 'English'; ?>" aria-label="<?php echo $ojEn ? 'العربية' : 'English'; ?>"><b><?php echo $ojEn ? 'ع' : 'EN'; ?></b></a>
                    <button class="oj-icon-btn oj-theme-btn" type="button" id="theme-toggle" title="الوضع الفاتح / الداكن" aria-label="تبديل المظهر"><i class="mdi mdi-weather-night"></i><i class="mdi mdi-white-balance-sunny"></i></button>

                    <div class="dropdown">
                        <button class="oj-icon-btn" type="button" data-bs-toggle="dropdown" aria-label="صندوق الوارد">
                            <i class="mdi mdi-bell-outline"></i>
                            <b class="oj-dot" data-oj-inbox-count<?php echo $ojUnseen ? '' : ' hidden'; ?>><?php echo $ojUnseen > 99 ? '99+' : $ojUnseen; ?></b>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end oj-drop oj-notif">
                            <div class="oj-drop-h"><b>صندوق الوارد</b><?php if ($ojUnseen): ?><span class="oj-pill"><?php echo $ojUnseen; ?> جديدة</span><?php endif; ?></div>
                            <?php if ($ojUnseenList): foreach ($ojUnseenList as $m): ?>
                                <a class="oj-notif-i" href="inbox?open=<?php echo $m['key']; ?>">
                                    <span class="oj-notif-ic"><i class="mdi <?php echo $m['key'][0] === 'c' ? 'mdi-email-outline' : 'mdi-form-select'; ?>"></i></span>
                                    <span class="grow">
                                        <b><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></b>
                                        <p><?php echo htmlspecialchars($m['preview'], ENT_QUOTES, 'UTF-8'); ?></p>
                                        <small><?php echo htmlspecialchars($m['source'], ENT_QUOTES, 'UTF-8'); ?> · <?php echo function_exists('ago') ? ago($m['date']) : $m['date']; ?></small>
                                    </span>
                                </a>
                            <?php endforeach; else: ?>
                                <div class="oj-empty-s"><i class="mdi mdi-check-circle-outline"></i>لا رسائل جديدة</div>
                            <?php endif; ?>
                            <a class="oj-drop-all" href="inbox">فتح صندوق الوارد <i class="mdi mdi-arrow-left"></i></a>
                        </div>
                    </div>

                    <div class="dropdown">
                        <button class="oj-me" type="button" data-bs-toggle="dropdown">
                            <span class="oj-avatar"><?php echo htmlspecialchars($ojInitial, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="oj-me-t"><b><?php echo htmlspecialchars($ojName, ENT_QUOTES, 'UTF-8'); ?></b><small><?php echo $ojRole; ?></small></span>
                            <i class="mdi mdi-chevron-down"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end oj-drop">
                            <a class="dropdown-item" href="account"><i class="mdi mdi-account-outline"></i> حسابي</a>
                            <a class="dropdown-item" href="<?php echo htmlspecialchars(adminLangSwitchUrl($ojEn ? 'ar' : 'en'), ENT_QUOTES, 'UTF-8'); ?>" data-no-pjax data-oj-noi18n><i class="mdi mdi-translate"></i><span data-oj-noi18n> <?php echo $ojEn ? 'العربية' : 'English'; ?></span></a>
                            <?php if ($ojOwner): ?><a class="dropdown-item" href="settings"><i class="mdi mdi-cog-outline"></i> إعدادات الموقع</a><?php endif; ?>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item text-danger" href="auth/logout"><i class="mdi mdi-logout"></i> تسجيل الخروج</a>
                        </div>
                    </div>
                </div>
            </header>

            <main class="oj-page" id="ojPage">
                <div class="content-wrapper">
                    <div class="container-xxl flex-grow-1 container-p-y" id="ojContent">
                        <?php if (isOwner() && function_exists('themeMissingPlugins') && ($ojThemeMissing = themeMissingPlugins($site['theme'] ?? ''))): ?>
                            <div class="alert alert-danger d-flex gap-2 align-items-start mb-4" data-oj-raw><i class="mdi mdi-alert-octagon-outline mdi-24px"></i><div><b>القالب المفعّل لا يعمل الآن.</b> قالب «<?php $ojTd = function_exists('themeData') ? themeData($site['theme']) : false; echo htmlspecialchars(($ojTd && !empty($ojTd['name'])) ? $ojTd['name'] : $site['theme']) ?>» يتطلب إضافة <?php echo htmlspecialchars(themeMissingPluginsLabel($ojThemeMissing)) ?>، وهي <?php echo $ojThemeMissing[0]['installed'] ? 'معطّلة' : 'غير مثبّتة'; ?>. الزوار يرون موقعك الآن بالقالب الافتراضي مؤقتاً. <a href="plugins<?php echo $ojThemeMissing[0]['installed'] ? '' : '?tab=store' ?>" class="alert-link"><?php echo $ojThemeMissing[0]['installed'] ? 'فعّل الإضافة' : 'ثبّت الإضافة من المتجر' ?></a> أو <a href="templates" class="alert-link">اختر قالباً آخر</a>.</div></div>
                        <?php endif; ?>
