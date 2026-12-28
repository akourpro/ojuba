<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
header('X-Robots-Tag: noindex, nofollow', true);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true);

if (isset($_POST) and !empty($_POST)) {

    if (function_exists('ojubaDecodeEncodedPost')) ojubaDecodeEncodedPost();
    $csrf->verify();

    if (!login_check_admin()) {
        echo 'غير مسموح لك بالدخول الى هذه الصفحة';
        die();
    }

    $name           = unescapeSafe(safer($_POST['name'] ?? ''));
    $name_en        = unescapeSafe(safer($_POST['name_en'] ?? ''));
    $description    = $_POST['description'] ?? '';
    $description_en = $_POST['description_en'] ?? '';
    $slug           = safer($_POST['slug'] ?? '');
    $status         = safer($_POST['status'] ?? 'disabled');

    // توحيد وتنظيف السلاگ
    $slug = ojubaSlug($slug);
    $slug = $slug ?: 'preview-slug';

    // بناء مصفوفة الصفحة كما يتوقعها القالب
    $page = [
        'id'            => 0,
        'slug'          => $slug,
        'name'          => $name,
        'name_en'       => $name_en,
        'description'   => $description,
        'description_en' => $description_en,
        'status'        => $status,
        'date'          => date('Y-m-d H:i:s'),
        'last_update'   => date('Y-m-d H:i:s'),
        'url'           => routeUrl('page', $slug),
    ];

    // اختيار اللغة بنفس منطق الموقع
    if (($_COOKIE['lang'] ?? 'ar') === 'ar') {
        $page['name']        = $page['name'] ?: '[بدون عنوان]';
        $page['description'] = $page['description'] ?: '';
    } else {
        $page['name']        = $page['name_en'] ?: '[Untitled]';
        $page['description'] = $page['description_en'] ?: '';
    }

    // عرض نفس القالب العام للصفحات
    echo safeRender('pages.twig', [
        'page'        => $page,
        'schema_json' => null, // اختياري
    ]);
} else {
    echo safeRender('404.twig', [
        "error_type" => "404",
        "error_message" => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}
