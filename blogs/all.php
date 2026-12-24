<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!moduleEnabled('blogs')) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

$blogCategoriesEnabled = moduleEnabled('blog_categories');
$activeCategory = ($blogCategoriesEnabled && isset($_GET['category'])) ? numer($_GET['category']) : 0;

if (!empty($activeCategory)) {
    dbSelect("blogs", "COUNT(*) as cnt", "WHERE status = ? AND category = ?", ["active", $activeCategory]);
} else {
    dbSelect("blogs", "COUNT(*) as cnt", "WHERE status = ?", ["active"]);
}
$totalBlogs = (int) ($rows[0]['cnt'] ?? 0);

$pagination = paginate($totalBlogs, 9);

if (!empty($activeCategory)) {
    dbSelect("blogs", "id, slug, name, name_en, description, description_en, date, views, " . blogsImageCols() . ", category", "WHERE status = ? AND category = ? ORDER BY id DESC LIMIT " . (int) $pagination['per_page'] . " OFFSET " . (int) $pagination['offset'], ["active", $activeCategory]);
} else {
    dbSelect("blogs", "id, slug, name, name_en, description, description_en, date, views, " . blogsImageCols() . ", category", "WHERE status = ? ORDER BY id DESC LIMIT " . (int) $pagination['per_page'] . " OFFSET " . (int) $pagination['offset'], ["active"]);
}
$blogs = $rows;
foreach ($blogs as &$blog) {
    if ($_COOKIE['lang'] == "ar") {
        $blog['name'] = $blog['name'];
    } else {
        $blog['name'] = $blog['name_en'];
    }
    $blog['name'] = unescapeSafe($blog['name']);
    $blogText = ($_COOKIE['lang'] == "ar") ? $blog['description'] : ($blog['description_en'] ?: $blog['description']);
    $blog['reading_time'] = readingTimeMinutes($blogText);
    $blog['excerpt'] = unescapeSafe(mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $blogText, ENT_QUOTES | ENT_HTML5, 'UTF-8')))), 0, 160));
    unset($blog['description'], $blog['description_en']);
    $blog['category_id'] = (int) $blog['category'];
    if ($blogCategoriesEnabled && $blog['category'] >= 1) {
        dbSelect("blog_categories", "*", "WHERE id = ? LIMIT 1", [$blog['category']]);
        if ($countrows == 1) {
            $blog['category'] = unescapeSafe(($_COOKIE['lang'] == "ar") ? $rows[0]['name'] : $rows[0]['name_en']);
        } else {
            $blog['category'] = "";
        }
    } else {
        $blog['category'] = "";
    }
    $blog['image'] = $site['site_url'] . "files/blogs/" . blogImageFor($blog);
    $blog['url'] = routeUrl('blog', $blog['slug']);
}

$categories = [];
if ($blogCategoriesEnabled) {
    dbSelect("blog_categories", "*");
    $categories = $rows;
    foreach ($categories as &$category) {
        $category['name'] = ($_COOKIE['lang'] == "ar") ? $category['name'] : $category['name_en'];
    }
}

// Schema.org: صفحة المدونة (CollectionPage + Blog) + المقالات المعروضة + مسار التنقل
$blUrl = schemaPageUrl(routeUrl('blog') . ($activeCategory ? '?category=' . (int)$activeCategory : ''));
$blName = $lang['blog'] ?? 'Blog';
$blPosts = [];
foreach (array_values($blogs) as $i => $it) {
    $blPosts[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => schemaPageUrl($it['url']), 'name' => $it['name']];
}
$blSchemaJson = schemaGraphJson([
    schemaOrganization(),
    schemaWebSite(),
    schemaWebPage($blUrl, $blName . ' - ' . schemaSiteName(), '', 'CollectionPage', [
        'breadcrumb' => ['@id' => $blUrl . '#breadcrumb'],
        'mainEntity' => ['@id' => $blUrl . '#list'],
    ]),
    schemaBreadcrumb($blUrl, [[$blName, null]]),
    ['@type' => 'ItemList', '@id' => $blUrl . '#list', 'numberOfItems' => count($blPosts), 'itemListElement' => $blPosts],
]);

echo safeRender('blogs/all.twig', [
    'blogs' => $blogs,
    'pagination' => $pagination,
    'categories' => $categories,
    'active_category' => $activeCategory,
    'schema_json' => $blSchemaJson,
]);
