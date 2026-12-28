<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/** حفظ/استعادة تخصيص القالب (owner فقط + CSRF ajax): {action: save|reset, theme, values} */
header('Content-Type: application/json; charset=utf-8');
if (!isOwner()) {
	http_response_code(403);
	echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
	exit;
}
$csrf->verify('ajax');
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($in['theme'] ?? ''));
$spec = themeCustomizeSpec($slug);
$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
if (!$spec) $out(['status' => false, 'message' => 'هذا القالب لا يدعم التخصيص']);
$action = (string) ($in['action'] ?? '');
if ($action === 'save') {
	$clean = customizeSanitize($spec, is_array($in['values'] ?? null) ? $in['values'] : []);
	saveSetting(customizeSettingName($slug), $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '');
	if (function_exists('logAction')) logAction('theme_customize', 'تخصيص القالب ' . $slug);
	$out(['status' => true, 'message' => $clean ? 'حُفظ التخصيص وأصبح ظاهراً للزوار.' : 'لا توجد تغييرات عن الأصل.']);
}
if ($action === 'reset') {
	saveSetting(customizeSettingName($slug), '');
	$out(['status' => true, 'message' => 'عاد القالب لتصميمه الأصلي']);
}
$out(['status' => false, 'message' => 'إجراء غير معروف']);
