<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!moduleEnabled('services')) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}
if (isset($_GET['slug'])) {
    $slug = safer($_GET['slug']);
    // السماح بالأحرف العربية واللاتينية والأرقام والشرطتين فقط
    $slug = preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
    $slug = strtolower($slug);

    // التأكد من أن الحالة "active" تنطبق على جميع الاحتمالات باستخدام الأقواس
    dbSelect("services", "*", "WHERE (slug = ? OR id = ?) AND status = ? LIMIT 1", [$slug, $slug, "active"]);
    if ($countrows == 0) contentRedirectIfMoved('services', $slug);

    if ($countrows == 1) {
        $service = $rows[0];

        // اختيار اللغة المناسبة للاسم والوصف
        if ($_COOKIE['lang'] == "ar") {
            $service['name'] = $service['name'];
            $service['description'] = $service['description'];
        } else {
            $service['name'] = $service['name_en'];
            $service['description'] = $service['description_en'];
        }

        $service['url'] = routeUrl('service', $service['slug']);
        $service['image'] = !empty($service['image'])
            ? $site['site_url'] . "files/services/" . $service['image']
            : "";

        // وظيفة لتحويل النصوص إلى UTF‑8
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

        $shortDescription = generateShortDescription($service['description']);
        $shortDescription = mb_substr($shortDescription, 0, 160);


        // @graph موحّد: الجهة + الموقع + الصفحة + مسار التنقل + الخدمة (المزوّد = الجهة)
        $svcUrl = schemaPageUrl($service['url']);
        $svcDesc = schemaText($service['description'], 300);
        $svcNode = [
            "@type" => "Service",
            "@id" => $svcUrl . "#service",
            "name" => $service['name'],
            "serviceType" => $service['name'],
            "url" => $svcUrl,
            "provider" => schemaOrgRef(),
            "mainEntityOfPage" => ["@id" => $svcUrl . "#webpage"],
            "inLanguage" => schemaLang(),
        ];
        if ($svcDesc !== '') $svcNode['description'] = $svcDesc;
        $svcImg = schemaImage($service['image'], $svcUrl . '#primaryimage');
        if ($svcImg) $svcNode['image'] = ["@id" => $svcUrl . '#primaryimage'];
        $servicesLabel = $lang['services'] ?? ($_COOKIE['lang'] == 'ar' ? 'الخدمات' : 'Services');
        $pageExtra = ["mainEntity" => ["@id" => $svcUrl . "#service"], "breadcrumb" => ["@id" => $svcUrl . "#breadcrumb"]];
        if ($svcImg) $pageExtra['primaryImageOfPage'] = ["@id" => $svcUrl . '#primaryimage'];
        $schema_json = schemaGraphJson([
            schemaOrganization(),
            schemaWebSite(),
            schemaWebPage($svcUrl, $service['name'] . ' - ' . schemaSiteName(), $svcDesc, 'ItemPage', $pageExtra),
            schemaBreadcrumb($svcUrl, [[$servicesLabel, routeUrl('service')], [$service['name'], null]]),
            $svcImg,
            $svcNode,
        ]);

        dbSelect("services", "id, slug, name, name_en", "WHERE status = ? AND id != ? ORDER BY id DESC LIMIT 5", ["active", $service['id']]);
        $other_services = [];
        foreach ($rows as $row) {
            if ($_COOKIE['lang'] == "ar") {
                $row['name'] = $row['name'];
            } else {
                $row['name'] = $row['name_en'];
            }
            $row['slug'] = routeUrl('service', $row['slug']);
            $other_services[] = $row;
        }

        // تقديم الصفحة مع تمرير المخطط كـ JSON
        echo safeRender('services/view.twig', [
            'service'     => $service,
            'other_services' => $other_services,
            'schema_json' => $schema_json
        ]);
    } else {
        echo safeRender('404.twig', [
            "error_type"        => "404",
            "error_message"     => $lang['page_not_found'],
            "error_description" => $lang['page_not_found_desc'],
        ]);
        die();
    }
} else {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}
