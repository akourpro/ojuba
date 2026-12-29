<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// إعداد الروابط مع تفاصيل إضافية
if (@$_COOKIE['lang'] == "ar") {
    $site['name'] = $site['name'];
} else {
    $site['name'] = $site['name_en'];
}
$urls = [
    [
        'loc' => $site['site_url'],
        'lastmod' => date("Y-m-d"),
        'changefreq' => 'daily',
        'priority' => '1.0',
        'title' => $lang['home_page'] . ' | ' . $site['name'],
        'image' => $site['site_url'] . "files/images/" . $site['logo'],
        'image_title' => $site['name'] . ' - ' . $lang['home_page']
    ],
];

// بدء بناء ملف sitemap.xml
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">';

// صفحات الهبوط المنشورة (عدا المخفية من محركات البحث)
if (moduleEnabled('landing') && landingTableExists()) {
    dbSelect("landing_pages", "id, slug, title, title_en, settings, updated", "WHERE status = ?", ["active"]);
    foreach (($countrows >= 1 ? $rows : []) as $row) {
        $ls = landingSanitizeSettings(json_decode((string) $row['settings'], true) ?: []);
        if ($ls['noindex'] || (int) $row['id'] === landingHomeId()) continue; // الرئيسية مُدرجة أصلاً بجذر الموقع
        $urls[] = [
            'loc' => $site['site_url'] . 'lp/' . rawurlencode($row['slug']),
            'lastmod' => date("Y-m-d", strtotime($row['updated'] ?: 'now')),
            'changefreq' => 'weekly',
            'priority' => '0.7',
            'title' => unescapeSafe($row['title']),
            'image' => $ls['og_image'] ?: (is_file(getpath() . "files/images/banner.png") ? $site['site_url'] . "files/images/banner.png" : ''),
            'image_title' => unescapeSafe($row['title']),
        ];
    }
}

// الصفحات الثابتة (تُستثنى إن كانت الوحدة غير مفعّلة في القالب النشط)
if (moduleEnabled('pages')) {
    dbSelect("pages", "slug, name, name_en, date", "WHERE status = ?", ["active"]);
    if ($countrows >= 1) {
        foreach ($rows as $row) {
            $slug = str_replace(" ", "-", $row['slug']);
            $slug = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
            $loc = routeUrl('page', $slug);
            $lastmod = date("Y-m-d", strtotime($row['date']));
            $title = unescapeSafe((@$_COOKIE['lang'] == "ar") ? $row['name'] : ($row['name_en'] ?? $row['name']));

            $urls[] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'title' => $title,
                'image' => (is_file(getpath() . "files/images/banner.png") ? $site['site_url'] . "files/images/banner.png" : ''),
                'image_title' => $title,
            ];
        }
    }
}

// المقالات
if (moduleEnabled('blogs')) {
    dbSelect("blogs", "slug, name, name_en, image, date, last_update", "WHERE status = ? ORDER BY id DESC", ["active"]);
    if ($countrows >= 1) {
        foreach ($rows as $row) {
            $slug = str_replace(" ", "-", $row['slug']);
            $slug = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
            $loc = routeUrl('blog', $slug);
            $lastmod = date("Y-m-d", strtotime(!empty($row['last_update']) && strtotime($row['last_update']) > strtotime((string) $row['date']) ? $row['last_update'] : $row['date']));
            $title = unescapeSafe((@$_COOKIE['lang'] == "ar") ? $row['name'] : ($row['name_en'] ?? $row['name']));
            $image = !empty($row['image'])
                ? $site['site_url'] . "files/blogs/" . $row['image']
                : (is_file(getpath() . "files/images/banner.png") ? $site['site_url'] . "files/images/banner.png" : '');

            $urls[] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'title' => $title,
                'image' => $image,
                'image_title' => $title,
            ];
        }
    }
}

// الخدمات
if (moduleEnabled('services')) {
    dbSelect("services", "slug, name, name_en, image, date", "WHERE status = ?", ["active"]);
    if ($countrows >= 1) {
        foreach ($rows as $row) {
            $slug = str_replace(" ", "-", $row['slug']);
            $slug = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
            $loc = routeUrl('service', $slug);
            $lastmod = date("Y-m-d", strtotime($row['date']));
            $title = unescapeSafe((@$_COOKIE['lang'] == "ar") ? $row['name'] : ($row['name_en'] ?? $row['name']));
            $image = !empty($row['image'])
                ? $site['site_url'] . "files/services/" . $row['image']
                : (is_file(getpath() . "files/images/banner.png") ? $site['site_url'] . "files/images/banner.png" : '');

            $urls[] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'title' => $title,
                'image' => $image,
                'image_title' => $title,
            ];
        }
    }
}

// معرض الأعمال
if (moduleEnabled('portfolio')) {
    dbSelect("portfolio", "id, slug, name, name_en, image, date", "WHERE status = ?", ["active"]);
    if ($countrows >= 1) {
        foreach ($rows as $row) {
            $loc = (!empty($row['slug']))
                ? routeUrl('portfolio', $row['slug'])
                : routeUrl('portfolio', $row['id']);
            $lastmod = date("Y-m-d", strtotime($row['date']));
            $title = unescapeSafe((@$_COOKIE['lang'] == "ar") ? $row['name'] : ($row['name_en'] ?? $row['name']));
            $image = !empty($row['image'])
                ? $site['site_url'] . "files/portfolio/" . $row['image']
                : (is_file(getpath() . "files/images/banner.png") ? $site['site_url'] . "files/images/banner.png" : '');

            $urls[] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'title' => $title,
                'image' => $image,
                'image_title' => $title,
            ];
        }
    }
}

// صفحة الأسعار (إن كانت مفعّلة)
if (moduleEnabled('pricing')) {
    $urls[] = [
        'loc' => $site['site_url'] . "pricing",
        'lastmod' => date("Y-m-d"),
        'changefreq' => 'weekly',
        'priority' => '0.7',
        'title' => $lang['pricing'] ?? 'Pricing',
        'image' => '',
        'image_title' => '',
    ];
}

// صفحة التواصل (إن كانت مفعّلة)
if (moduleEnabled('contact')) {
    $urls[] = [
        'loc' => routeUrl('contact'),
        'lastmod' => date("Y-m-d"),
        'changefreq' => 'monthly',
        'priority' => '0.5',
        'title' => $lang['contact_us'] ?? 'Contact',
        'image' => '',
        'image_title' => '',
    ];
}

// صفحات الهبوط — تُكتشف من مجلد القالب نفسه، فلا يحتاج هذا الملف تعديلاً
// كلما أُضيفت صفحة: يكفي وضع القالب في templates/<القالب>/landing/ وإضافة
// مساره في .htaccess. والنسخة الإنجليزية (_en) تُتخطّى لأن رابطها هو نفسه.
$landingDir = getpath() . 'templates/' . $site['theme'] . '/landing';
if (is_dir($landingDir)) {
    foreach (glob($landingDir . '/*.twig') as $landingFile) {
        $landingName = basename($landingFile, '.twig');
        if (substr($landingName, -3) === '_en') {
            continue;
        }
        $urls[] = [
            'loc' => $site['site_url'] . $landingName,
            'lastmod' => date('Y-m-d', (int) @filemtime($landingFile)),
            'changefreq' => 'monthly',
            'priority' => '0.8',
            'title' => $landingName,
            'image' => '',
            'image_title' => '',
        ];
    }
}

// كل رابط بنسختيه (الإنجليزية بلا معامل، والعربية ?lang=ar — نفس قاعدة canonical بالقوالب)
// مع وسوم hreflang البديلة، فقط حين يكون الموقع بلغتين.
$bilingual = (($site['language_mode'] ?? 'both') === 'both');
$xml = function ($v) { return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8'); };
$withLang = function ($u, $l) { return $l === 'ar' ? $u . (strpos($u, '?') === false ? '?' : '&') . 'lang=ar' : $u; };
foreach ($urls as $url) {
    $variants = $bilingual ? ['en', 'ar'] : [''];
    foreach ($variants as $variant) {
        echo '<url>';
        echo '<loc>' . $xml($variant === '' ? $url['loc'] : $withLang($url['loc'], $variant)) . '</loc>';
        if ($bilingual) {
            echo '<xhtml:link rel="alternate" hreflang="en" href="' . $xml($url['loc']) . '"/>';
            echo '<xhtml:link rel="alternate" hreflang="ar" href="' . $xml($withLang($url['loc'], 'ar')) . '"/>';
            echo '<xhtml:link rel="alternate" hreflang="x-default" href="' . $xml($url['loc']) . '"/>';
        }
        echo '<lastmod>' . $xml($url['lastmod']) . '</lastmod>';
        echo '<changefreq>' . $xml($url['changefreq']) . '</changefreq>';
        echo '<priority>' . $xml($url['priority']) . '</priority>';
        if (!empty($url['image'])) {
            echo '<image:image><image:loc>' . $xml($url['image']) . '</image:loc></image:image>';
        }
        echo '</url>';
    }
}

echo '</urlset>';
