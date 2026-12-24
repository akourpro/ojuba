<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// صفحة هبوط: site.com/lp/{slug} — تُبنى من أقسام «باني صفحات الهبوط» (includes/landing.php)
$slug = formSlug($_GET['slug'] ?? '');
$page = $slug !== '' ? getLandingBySlug($slug) : null;

if (!$page) {
    http_response_code(404);
    echo safeRender('404.twig', [
        "error_type" => "404",
        "error_message" => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

// الصفحة المعيّنة رئيسية للموقع: رابطها الوحيد هو الجذر (تفادي محتوى مكرر)
if ((int) $page['id'] === landingHomeId()) {
    header('Location: ' . $site['site_url'], true, 301);
    exit;
}
landingServe($page);
