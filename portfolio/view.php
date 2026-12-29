<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!moduleEnabled('portfolio')) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}
if (isset($_GET['id']) or isset($_GET['slug'])) {
    if (isset($_GET['id'])) {
        $id = safer($_GET['id']);
        $id = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $id);
        $id = strtolower($id);
        dbSelect("portfolio", "*", "WHERE id = ? AND status = ? LIMIT 1", [$id, "active"]);
    } elseif (isset($_GET['slug'])) {
        $slug = safer($_GET['slug']);
        $slug = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
        $slug = strtolower($slug);
        dbSelect("portfolio", "*", "WHERE slug = ? AND status = ? LIMIT 1", [$slug, "active"]);
        if ($countrows == 0) contentRedirectIfMoved('portfolio', $slug);
    }
    if ($countrows == 1) {
        $portfolio = $rows[0];
        $portfolioRaw = $rows[0]; // نسخة خام (قبل تعديل الاسم/التصنيف) لحساب صورة المشاركة المولَّدة
        $id = $portfolio['id'];
        if ($_COOKIE['lang'] == "ar") {
            $portfolio['name'] = $portfolio['name'];
            $portfolio['description'] = $portfolio['description'];
        } else {
            $portfolio['name'] = $portfolio['name_en'];
            $portfolio['description'] = $portfolio['description_en'];
        }
        $portfolio['gallery'] = [];
        if (portfolioGalleryColumnExists()) {
            // النسخة الإنجليزية تعرض gallery_en إن وُجدت لقطات بها، وإلا اللقطات العربية
            $galleryRaw = $rows[0]['gallery'] ?? '';
            if (($_COOKIE['lang'] ?? 'ar') !== 'ar' && portfolioGalleryEnColumnExists() && portfolioGalleryList($rows[0]['gallery_en'] ?? '')) {
                $galleryRaw = $rows[0]['gallery_en'];
            }
            foreach (portfolioGalleryList($galleryRaw) as $shot) {
                $portfolio['gallery'][] = $site['site_url'] . "files/portfolio/" . $shot;
            }
        }
        $portfolio['og_image'] = ogPortfolioImageUrl($portfolioRaw, ($_COOKIE['lang'] ?? 'ar') === 'ar' ? 'ar' : 'en');
        $portfolio['demo'] = $portfolio['url'];
        $portfolio['url'] = routeUrl('portfolio', $portfolio['id']);
        $portfolio['image'] = !empty($portfolio['image'])
            ? $site['site_url'] . "files/portfolio/" . $portfolio['image']
            : "";

        if ($portfolio['category'] >= 1) {
            dbSelect("categories", "id, name, name_en", "WHERE id = ? LIMIT 1", [$portfolio['category']]);
            if ($countrows == 1) {
                if ($_COOKIE['lang'] == "ar") {
                    $portfolio['category'] = $rows[0]['name'];
                } else {
                    $portfolio['category'] = $rows[0]['name_en'];
                }
            } else {
                $portfolio['category'] = "";
            }
        }

        // وظيفة لتحويل النصوص إلى UTF-8 من أجل السيرفرات التي لا تدعم UTF-8
        function utf8ize($mixed)
        {
            if (is_array($mixed)) {
                foreach ($mixed as $key => $value) {
                    $mixed[$key] = utf8ize($value);
                }
            } elseif (is_string($mixed)) {
                $mixed = mb_convert_encoding($mixed, 'UTF-8', 'UTF-8');
            }
            return $mixed;
        }


        // Schema.org: @graph (الجهة + الموقع + الصفحة + مسار التنقل + العمل نفسه)
        // نوع العمل قابل للضبط من theme.json ← "schema": {"portfolio_type": "Service" | "CreativeWork" | ...}
        $pfPageUrl = schemaPageUrl($portfolio['url']);
        $pfLead = schemaText(explode('</p>', (string)$portfolio['description'], 2)[0], 300);
        $pfImage = schemaImage(!empty($portfolio['og_image']) ? $portfolio['og_image'] : $portfolio['image'], $pfPageUrl . '#primaryimage');
        $pfCfg = themeSchemaConfig();
        $pfType = preg_replace('/[^A-Za-z]/', '', (string)($pfCfg['portfolio_type'] ?? 'CreativeWork')) ?: 'CreativeWork';
        $pfEntity = [
            '@type' => $pfType,
            '@id' => $pfPageUrl . '#main',
            'name' => $portfolio['name'],
            'url' => $pfPageUrl,
            'description' => $pfLead,
            'inLanguage' => schemaLang(),
            'mainEntityOfPage' => ['@id' => $pfPageUrl . '#webpage'],
        ];
        if ($pfImage) {
            $pfEntity['image'] = ['@id' => $pfPageUrl . '#primaryimage'];
        }
        if ($pfType === 'Service') {
            $pfEntity['provider'] = schemaOrgRef();
            if (!empty($portfolio['category'])) {
                $pfEntity['serviceType'] = $portfolio['category'];
                $pfEntity['category'] = $portfolio['category'];
            }
            if (!empty($pfCfg['area_served'])) {
                $pfEntity['areaServed'] = $pfCfg['area_served'];
            }
        } else {
            $pfEntity['author'] = schemaOrgRef();
            $pfEntity['creator'] = schemaOrgRef();
            $pfEntity['publisher'] = schemaOrgRef();
            if (!empty($portfolio['category'])) {
                $pfEntity['genre'] = $portfolio['category'];
            }
            if (!empty($portfolio['completion_date'])) {
                $pfEntity['dateCreated'] = date('Y-m-d', strtotime($portfolio['completion_date']));
            }
        }
        if (!empty($portfolio['demo']) && preg_match('#^https?://#i', $portfolio['demo'])) {
            $pfEntity['sameAs'] = [$portfolio['demo']]; // الموقع الرسمي للعمل/النظام
        }
        $pfWebPage = schemaWebPage($pfPageUrl, $portfolio['name'], $pfLead, 'ItemPage', [
            'breadcrumb' => ['@id' => $pfPageUrl . '#breadcrumb'],
            'mainEntity' => ['@id' => $pfPageUrl . '#main'],
        ]);
        if ($pfImage) {
            $pfWebPage['primaryImageOfPage'] = ['@id' => $pfPageUrl . '#primaryimage'];
        }
        $pfSchemaJson = schemaGraphJson([
            schemaOrganization(),
            schemaWebSite(),
            $pfWebPage,
            $pfImage,
            schemaBreadcrumb($pfPageUrl, [[$lang['portfolio'] ?? 'Portfolio', routeUrl('portfolio')], [$portfolio['name'], null]]),
            $pfEntity,
        ]);



        // الاعمال والمشاريع الاخرى
        dbSelect("portfolio", "id, slug, name, name_en, url, image" . (portfolioIconColumnExists() ? ", icon" : ""), "WHERE id != ? AND status = ? ORDER BY id DESC LIMIT 6", [$id, "active"]);
        $other_portfolios = [];
        foreach ($rows as $row) {
            if ($_COOKIE['lang'] == "ar") {
                $row['name'] = $row['name'];
            } else {
                $row['name'] = $row['name_en'];
            }
            $row['url'] = routeUrl('portfolio', $row['id']);
            $other_portfolios[] = $row;
        }

        // Render the portfolio view
        echo safeRender('portfolio/view.twig', [
            'portfolio' => $portfolio,
            'other_portfolios' => $other_portfolios,
            'schema_json' => $pfSchemaJson
        ]);
    } else {
        echo safeRender('404.twig', [
            "error_type" => "404",
            "error_message" => $lang['page_not_found'],
            "error_description" => $lang['page_not_found_desc'],
        ]);
        die();
    }
} else {
    echo safeRender('404.twig', [
        "error_type" => "404",
        "error_message" => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}
