<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// إلغاء رمز «تذكرني» لهذا المتصفح قبل إنهاء الجلسة
if (function_exists('adminRememberForget')) {
    adminRememberForget();
}
// Unset all session values
$_SESSION = array();

// get session parameters 
$params = session_get_cookie_params();

// Delete the actual cookie. 
setcookie(
    session_name(),
    '',
    time() - 42000,
    $params["path"],
    $params["domain"],
    $params["secure"],
    $params["httponly"]
);

// Destroy session 
session_destroy();
echo '<meta http-equiv="refresh" content="0;url=' . safer($site["site_url"]) . 'abma/auth/login" />';
