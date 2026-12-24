<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * الصفحات العامة للإضافات البرمجية: /p/{slug}/{path}
 * تسجّلها الإضافة بـ ojuba_add_route($slug, $path, $callback) — المسار '*' يلتقط أي مسار لم يُسجَّل.
 * ناتج الدالة: نص HTML يُعرض داخل قالب الموقع، أو مصفوفة:
 *   ['html' => ..., 'title' => ..., 'description' => ..., 'image' => ..., 'standalone' => bool, 'status' => 200, 'type' => 'text/html']
 */
$__slug = preg_replace('/[^a-z0-9-]/', '', (string) ($_GET['plugin'] ?? ''));
$__path = trim(preg_replace('#[^a-zA-Z0-9/_.-]#', '', (string) ($_GET['path'] ?? '')), '/');
$__routes = $GLOBALS['ojuba_plugin_routes'][$__slug] ?? [];
$__cb = $__routes[$__path] ?? ($__routes['*'] ?? null);
if (!$__cb || !pluginIsActive($__slug)) {
    include __DIR__ . '/errors/404.php';
    exit;
}
try {
    $__res = call_user_func($__cb, $__path, $_GET);
} catch (\Throwable $e) {
    error_log('[Plugins] خطأ في صفحة الإضافة ' . $__slug . ': ' . $e->getMessage());
    http_response_code(500);
    $__res = null;
}
if ($__res === null || $__res === false) {
    include __DIR__ . '/errors/404.php';
    exit;
}
$__res = is_array($__res) ? $__res : ['html' => (string) $__res];
http_response_code((int) ($__res['status'] ?? 200));
if (!empty($__res['standalone'])) {
    header('Content-Type: ' . preg_replace('/[^a-zA-Z0-9\/+.;= -]/', '', (string) ($__res['type'] ?? 'text/html; charset=utf-8')));
    echo (string) ($__res['html'] ?? '');
    exit;
}
$__vars = ['page_type' => 'website', 'og_url' => 'p/' . $__slug . ($__path !== '' ? '/' . $__path : '')];
if (!empty($__res['title'])) {
    $__vars['page_title'] = (string) $__res['title'];
}
if (!empty($__res['description'])) {
    $__vars['subPageDescription'] = (string) $__res['description'];
}
if (!empty($__res['image'])) {
    $__vars['basicIMG'] = (string) $__res['image'];
}
$__out = safeRenderLanding((string) ($__res['html'] ?? ''), $__vars);
echo $__out !== null ? $__out : (string) ($__res['html'] ?? '');
