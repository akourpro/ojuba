<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
header('Content-Type: application/json; charset=utf-8');
if (!login_check_admin()) {
    http_response_code(403);
    echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
    exit;
}
/**
 * أدوات المحتوى المشتركة (includes/content-tools.php): المراجعات، التكرار، الإجراءات الجماعية، سلة المحذوفات.
 * الأنواع: blogs | pages | services | portfolio — ويحترم صلاحيات المحرر (adminCan).
 */
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($data['action'] ?? '');
$type = (string) ($data['type'] ?? '');
$csrf->verify('ajax');

function contentApiOut($arr)
{
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'trash_list') {
    $items = [];
    foreach (contentTrashList() as $r) {
        if (function_exists('adminCan') && !adminCan(contentType($r['type'])['module'])) continue;
        $items[] = [
            'type' => $r['type'], 'type_label' => $r['type_label'], 'id' => (int) $r['id'],
            'name' => htmlspecialchars_decode((string) ($r['name'] ?: $r['name_en']), ENT_QUOTES),
            'deleted_at' => $r['deleted_at'], 'ago' => ago($r['deleted_at']), 'by' => (string) ($r['deleted_by'] ?? ''),
            'days_left' => max(0, CONTENT_TRASH_DAYS - (int) floor((time() - strtotime($r['deleted_at'])) / 86400)),
        ];
    }
    contentApiOut(['status' => true, 'items' => $items]);
}

$t = contentType($type);
if (!$t) contentApiOut(['status' => false, 'message' => 'نوع غير معروف']);
if (function_exists('adminCan') && !adminCan($t['module'])) {
    http_response_code(403);
    contentApiOut(['status' => false, 'message' => 'لا تملك صلاحية هذا القسم']);
}

switch ($action) {
    case 'revisions':
        $out = [];
        foreach (contentRevisionsList($type, (int) ($data['id'] ?? 0)) as $r) {
            $out[] = ['id' => (int) $r['id'], 'date' => $r['created_at'], 'ago' => ago($r['created_at']), 'by' => (string) ($r['admin_name'] ?? ''), 'len' => (int) $r['len'], 'name' => htmlspecialchars_decode((string) $r['name'], ENT_QUOTES)];
        }
        contentApiOut(['status' => true, 'revisions' => $out]);

    case 'revision':
        $r = contentRevisionGet($type, (int) ($data['id'] ?? 0));
        if (!$r || (int) $r['item_id'] !== (int) ($data['item'] ?? 0)) contentApiOut(['status' => false, 'message' => 'المراجعة غير موجودة']);
        $dec = function ($v) { return htmlspecialchars_decode((string) $v, ENT_QUOTES); };
        contentApiOut(['status' => true, 'revision' => [
            'name' => $dec($r['name']), 'name_en' => $dec($r['name_en']),
            'description' => (string) $r['description'], 'description_en' => (string) $r['description_en'],
            'tags' => $dec($r['tags']), 'tags_en' => $dec($r['tags_en']), 'date' => $r['created_at'],
        ]]);

    case 'duplicate':
        $newId = contentDuplicate($type, (int) ($data['id'] ?? 0));
        if (!$newId) contentApiOut(['status' => false, 'message' => 'تعذّر إنشاء النسخة']);
        if (function_exists('logAction')) logAction('content_duplicate', 'نسخ ' . $t['one'] . ' #' . (int) $data['id'] . ' ← #' . $newId);
        contentApiOut(['status' => true, 'id' => $newId, 'edit' => $t['admin'] . '/' . $newId . '/edit', 'message' => 'أُنشئت نسخة مخفية']);

    case 'bulk':
        $op = (string) ($data['op'] ?? '');
        if (!in_array($op, ['publish', 'hide', 'trash', 'restore', 'purge'], true)) contentApiOut(['status' => false, 'message' => 'إجراء غير معروف']);
        if ($op === 'publish' && function_exists('adminNeedsReview') && adminNeedsReview() && $type === 'blogs') {
            contentApiOut(['status' => false, 'message' => 'مقالاتك تحتاج موافقة المالك قبل النشر']);
        }
        if ($op === 'purge' && !isOwner()) contentApiOut(['status' => false, 'message' => 'الحذف النهائي للمالك فقط']);
        $n = contentBulk($type, (array) ($data['ids'] ?? []), $op);
        if (function_exists('logAction')) logAction('content_bulk', $op . ' ' . $t['label'] . ': ' . $n);
        contentApiOut(['status' => true, 'count' => $n]);
}
contentApiOut(['status' => false, 'message' => 'طلب غير صالح']);
