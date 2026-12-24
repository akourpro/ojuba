<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!moduleEnabled('contact')) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

// Schema.org: صفحة تواصل (ContactPage) عن الجهة صاحبة الموقع + مسار التنقل
$ctUrl = schemaPageUrl(routeUrl('contact'));
$ctName = $lang['contact_us'] ?? 'Contact';
echo safeRender('contact.twig', [
    'schema_json' => schemaGraphJson([
        schemaOrganization(),
        schemaWebSite(),
        schemaWebPage($ctUrl, $ctName . ' - ' . schemaSiteName(), '', 'ContactPage', [
            'breadcrumb' => ['@id' => $ctUrl . '#breadcrumb'],
            'about' => schemaOrgRef(),
        ]),
        schemaBreadcrumb($ctUrl, [[$ctName, null]]),
    ]),
]);
