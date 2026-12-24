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

dbSelect("portfolio", "COUNT(*) as cnt", "WHERE status = ?", ["active"]);
$totalPortfolio = (int) ($rows[0]['cnt'] ?? 0);

$pagination = paginate($totalPortfolio, 9);

dbSelect("portfolio", "*", "WHERE status = ? ORDER BY id DESC LIMIT " . (int) $pagination['per_page'] . " OFFSET " . (int) $pagination['offset'], ["active"]);
$portfolios = $rows;
foreach ($portfolios as &$portfolio) {
    if ($portfolio['category'] >= 1) {
        dbSelect("categories", "*", "WHERE id = ? LIMIT 1", [$portfolio['category']]);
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
    if ($_COOKIE['lang'] == "ar") {
        $portfolio['name'] = $portfolio['name'];
        $portfolio['description'] = $portfolio['description'];
    } else {
        $portfolio['name'] = $portfolio['name_en'];
        $portfolio['description'] = $portfolio['description_en'] ?? $portfolio['description'];
    }
    $portfolio['image'] = !empty($portfolio['image'])
        ? $site['site_url'] . "files/portfolio/" . $portfolio['image']
        : "";
    $portfolio['demo'] = $portfolio['url'];
    $portfolio['url'] = routeUrl('portfolio', $portfolio['id']);
}

dbSelect("categories", "*");
$categories = $rows;
foreach ($categories as &$category) {
    if ($_COOKIE['lang'] == "ar") {
        $category['name'] = $category['name'];
    } else {
        $category['name'] = $category['name_en'];
    }
}

// Schema.org: صفحة مجموعة (CollectionPage) + قائمة الأعمال المعروضة + مسار التنقل
$plUrl = schemaPageUrl(routeUrl('portfolio') . (!empty($pagination['page']) && $pagination['page'] > 1 ? '?page=' . (int)$pagination['page'] : ''));
$plName = $lang['portfolio'] ?? 'Portfolio';
$plItems = [];
foreach (array_values($portfolios) as $i => $it) {
    $plItems[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => schemaPageUrl($it['url']), 'name' => $it['name']];
}
$plSchemaJson = schemaGraphJson([
    schemaOrganization(),
    schemaWebSite(),
    schemaWebPage($plUrl, $plName . ' - ' . schemaSiteName(), '', 'CollectionPage', [
        'breadcrumb' => ['@id' => $plUrl . '#breadcrumb'],
        'mainEntity' => ['@id' => $plUrl . '#list'],
    ]),
    schemaBreadcrumb($plUrl, [[$plName, null]]),
    ['@type' => 'ItemList', '@id' => $plUrl . '#list', 'numberOfItems' => count($plItems), 'itemListElement' => $plItems],
]);

echo safeRender('portfolio/all.twig', [
    'portfolios' => $portfolios,
    'projects' => $portfolios,
    'categories' => $categories,
    'pagination' => $pagination,
    'schema_json' => $plSchemaJson,
]);
