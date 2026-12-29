<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// DB CONFIG & FUNCTIONS
include_once 'includes/config.php';
include_once 'includes/functions.php';

// POST DATA
$request_body = file_get_contents('php://input');
$data = json_decode($request_body);
$name = safer($data->name);

if (!empty($name)) {
    requireOwner();
    $csrf->verify('ajax');
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name) || !is_dir(getpath() . 'templates/' . $name)) {
        echo json_encode(['status' => false, 'message' => 'القالب غير موجود']);
        die();
    }
    // قالب يتطلب إضافة: لا يُفعَّل إلا وهي مثبّتة ومفعّلة
    $missing = function_exists('themeMissingPlugins') ? themeMissingPlugins($name) : [];
    if ($missing) {
        echo json_encode(['status' => false, 'title' => 'القالب يتطلب إضافة', 'message' => 'هذا القالب لا يعمل إلا مع إضافة ' . themeMissingPluginsLabel($missing) . '. ثبّتها وفعّلها من «الإضافات البرمجية» ثم فعّل القالب.', 'missing' => $missing]);
        die();
    }
    dbUpdate("settings", "value = ?", [$name, "theme"], "WHERE name = ? LIMIT 1");
    logAction("theme_switch", "تم تفعيل قالب: " . $name);
    echo json_encode(array('status' => true, "message" => "تم تحديث القالب بنجاح"));
    die();
} else {
    echo json_encode(array('status' => false, "message" => "القالب غير موجود"));
    die();
}
