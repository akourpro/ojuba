<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * الذكاء الاصطناعي في لوحة التحكم (أي حساب مسجَّل دخول + CSRF ajax):
 *  translate : {text_b64, from, to, html} — النص بـ base64 (UTF-8) حتى لا يرفضه جدار حماية الاستضافة
 *  test      : فحص المفتاح (المالك فقط)
 */
header('Content-Type: application/json; charset=utf-8');
if (!login_check_admin()) {
	http_response_code(403);
	echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
	exit;
}
$csrf->verify('ajax');
@set_time_limit(150);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$out = function ($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$action = (string) ($in['action'] ?? '');

// حد بسيط: 40 طلب ترجمة كل 10 دقائق لكل جلسة (يحمي رصيد مفتاح API من الضغط المتكرر بالخطأ)
$now = time();
$_SESSION['ai_hits'] = array_values(array_filter((array) ($_SESSION['ai_hits'] ?? []), function ($t) use ($now) { return $t > $now - 600; }));
if (count($_SESSION['ai_hits']) >= 40) $out(['status' => false, 'message' => 'طلبات كثيرة متتالية، انتظر دقائق ثم أعد المحاولة']);
$_SESSION['ai_hits'][] = $now;

if ($action === 'test') {
	if (!isOwner()) $out(['status' => false, 'message' => 'للمالك فقط']);
	$r = aiTranslate('مرحباً بك في موقعنا', 'ar', 'en', false);
	$out($r['ok'] ? ['status' => true, 'message' => 'يعمل المفتاح. مثال: ' . $r['text']] : ['status' => false, 'message' => $r['error']]);
}

if ($action === 'translate') {
	$text = base64_decode((string) ($in['text_b64'] ?? ''), true);
	if ($text === false) $out(['status' => false, 'message' => 'نص غير صالح']);
	$from = ($in['from'] ?? 'ar') === 'en' ? 'en' : 'ar';
	$to = $from === 'ar' ? 'en' : 'ar';
	$isHtml = !empty($in['html']);
	$r = aiTranslate($text, $from, $to, $isHtml);
	if (!$r['ok']) $out(['status' => false, 'message' => $r['error']]);
	$t = $r['text'];
	if ($isHtml) {
		// تنظيف احترازي لناتج النموذج: لا سكربتات ولا معالجات أحداث ولا روابط javascript:
		$t = preg_replace('#<\s*(script|style|iframe|object|embed)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $t);
		$t = preg_replace('#<\s*(script|iframe|object|embed)[^>]*>#i', '', $t);
		$t = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $t);
		$t = preg_replace('/(href|src)\s*=\s*(["\']?)\s*javascript:/i', '$1=$2#', $t);
	} else {
		$t = trim(strip_tags($t));
	}
	$out(['status' => true, 'text_b64' => base64_encode($t)]);
}
$out(['status' => false, 'message' => 'إجراء غير معروف']);
