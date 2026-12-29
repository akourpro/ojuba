<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
header('Content-Type: application/json; charset=utf-8');
if (!login_check_admin() || !isOwner()) {
    http_response_code(403);
    echo json_encode(['status' => false, 'message' => 'للمالك فقط']);
    exit;
}
$csrf->verify('ajax');
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($data['action'] ?? '');
$out = function ($ok, $title, $msg = '') { echo json_encode(['status' => $ok, 'title' => $title, 'message' => $msg], JSON_UNESCAPED_UNICODE); exit; };

if ($action === 'mail') {
    $to = filter_var(trim((string) ($data['to'] ?? '')), FILTER_VALIDATE_EMAIL);
    if (!$to) $out(false, 'بريد غير صالح');
    try {
        mailer($to, 'بريد تجريبي من ' . ($site['name'] ?? 'أُعجوبة'), '<div dir="rtl" style="font-family:Tahoma,Arial">وصلتك هذه الرسالة لأن إعدادات البريد في موقع <b>' . htmlspecialchars((string) ($site['name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</b> تعمل.<br>' . date('Y-m-d H:i') . '</div>');
        logAction('health_mail', 'بريد تجريبي إلى ' . $to);
        $out(true, 'أُرسل البريد', 'افحص صندوق الوارد (والرسائل غير المرغوبة) في ' . $to . '.');
    } catch (\Throwable $e) {
        $out(false, 'فشل الإرسال', 'تحقق من المستضيف واسم المستخدم وكلمة المرور (المنفذ 587 مع STARTTLS). الخطأ: ' . mb_substr($e->getMessage(), 0, 220));
    }
}

if ($action === 'cache') {
    if (!function_exists('clearTwigCache')) require_once getpath() . 'twigload.php';
    if (function_exists('clearTwigCache')) clearTwigCache();
    foreach (['abma/tmp/theme_market', 'abma/tmp/plugin_market'] as $d) {
        foreach (glob(getpath() . $d . '/*.json') ?: [] as $f) @unlink($f);
    }
    logAction('health_cache', 'تفريغ الكاش');
    $out(true, 'فُرّغ الكاش', 'كاش القوالب وفهارس المتجرين المخزّنة. أول زيارة بعد التفريغ أبطأ قليلاً.');
}

if ($action === 'rewrite') {
    $url = rtrim((string) ($site['site_url'] ?? ''), '/') . '/sitemap.xml';
    $code = 0; $body = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_USERAGENT => 'Ojuba-Health']);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    }
    if ($code === 200 && stripos($body, '<urlset') !== false) $out(true, 'الروابط تعمل', 'إعادة كتابة الروابط (mod_rewrite) مفعّلة: ' . $url);
    if (!$code) $out(false, 'تعذّر الفحص من الخادم', 'الاستضافة تمنع الخادم من زيارة نفسه، افتح ' . $url . ' بنفسك: إن ظهرت خريطة الموقع فالروابط تعمل.');
    $out(false, 'الروابط لا تعمل', 'الرد ' . $code . ' لـ ' . $url . '. تأكد أن ملف .htaccess مرفوع بجذر الموقع وأن mod_rewrite مفعّل (أو ما يعادله في LiteSpeed/Nginx).');
}
$out(false, 'طلب غير صالح');
