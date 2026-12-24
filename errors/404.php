<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
http_response_code(404);
echo safeRender('404.twig', [
    "error_type" => "404",
    "error_message" => $lang['page_not_found'],
    "error_description" => $lang['page_not_found_desc'],
]);
