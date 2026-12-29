<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
header('Content-Type: application/json; charset=utf-8');

/**
 * مكتبة الوسائط الموحّدة — متاحة لأي أدمن مسجّل دخول (owner أو editor)
 * لأن رفع الصور جزء أساسي من إدارة المحتوى، وليست وظيفة حساسة تستوجب owner فقط.
 */
if (empty(currentAdmin())) {
    http_response_code(403);
    echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
    exit;
}

const MEDIA_DIR_REL = 'files/media/';
const MEDIA_MAX_MB = 15;

function media_dir_abs()
{
    return getpath() . MEDIA_DIR_REL;
}

// يدعم الطلبات بصيغة form-data (رفع الملفات) وأيضاً بصيغة JSON خام (الحذف)
// ملاحظة: عند إرسال JSON خام بدون contentType صريح، يحاول PHP تفسيره كـ
// application/x-www-form-urlencoded فيضع النص كاملاً كمفتاح غريب داخل $_POST،
// لذا لا يمكن الاعتماد على empty($_POST) لتحديد وجود جسم JSON فعلي.
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

$jsonBody = [];
if (empty($_FILES) && empty($action)) {
    $decoded = json_decode(file_get_contents('php://input'), true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
        $action = $jsonBody['action'] ?? '';
    }
}

if ($action === 'list') {
    global $rows, $countrows;
    mediaToolsEnsure();
    $search = safer($_GET['search'] ?? '');
    $conditions = [];
    $vars = [];
    if ($search !== '') {
        $conditions[] = '(original_name LIKE ? OR alt LIKE ?)';
        $vars[] = '%' . $search . '%';
        $vars[] = '%' . $search . '%';
    }
    // فلترة اختيارية حسب الامتداد، مثال: ext=html,htm لعرض قوالب البريد فقط
    $extParam = safer($_GET['ext'] ?? '');
    if ($extParam !== '') {
        $exts = array_filter(array_map('trim', explode(',', strtolower($extParam))));
        if (!empty($exts)) {
            $extConds = [];
            foreach ($exts as $e) {
                $extConds[] = 'filename LIKE ?';
                $vars[] = '%.' . $e;
            }
            $conditions[] = '(' . implode(' OR ', $extConds) . ')';
        }
    }
    $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
    global $site;
    $cols = 'id, filename, original_name, alt, mime_type, size, date';
    if (($_GET['filter'] ?? '') === 'unused') {
        // «غير المستخدمة»: فحص كل ملف (حتى 600 ملف) ثم ترقيم النتيجة
        dbSelect('media', $cols, $where . ' ORDER BY id DESC LIMIT 600', $vars);
        $all = [];
        foreach ($rows as $row) if (!mediaFileUsed($row['filename'])) $all[] = $row;
        $pagination = paginate(count($all), 24);
        $slice = array_slice($all, (int) $pagination['offset'], (int) $pagination['per_page']);
    } else {
        dbSelect('media', 'COUNT(*) as cnt', $where, $vars);
        $total = (int) ($rows[0]['cnt'] ?? 0);
        $pagination = paginate($total, 24);
        dbSelect('media', $cols, $where . ' ORDER BY id DESC LIMIT ' . (int) $pagination['per_page'] . ' OFFSET ' . (int) $pagination['offset'], $vars);
        $slice = $rows;
    }
    $items = [];
    foreach ($slice as $row) {
        $row['url'] = $site['site_url'] . MEDIA_DIR_REL . $row['filename'];
        $row['alt'] = htmlspecialchars_decode((string) ($row['alt'] ?? ''), ENT_QUOTES);
        $items[] = $row;
    }
    echo json_encode(['status' => true, 'items' => $items, 'pagination' => $pagination]);
    exit;
}

if ($action === 'alt') {
    $csrf->verify('ajax');
    if (function_exists('adminApiGuard')) adminApiGuard('media');
    mediaToolsEnsure();
    $id = numer($jsonBody['id'] ?? 0);
    $alt = mb_substr(trim(strip_tags((string) ($jsonBody['alt'] ?? ''))), 0, 250);
    dbUpdate('media', 'alt = ?', [$alt, $id], 'WHERE id = ? LIMIT 1');
    echo json_encode(['status' => true]);
    exit;
}

// تحويل الصور الحالية إلى WebP — للمالك فقط، على دفعات حتى لا تتجاوز مهلة الخادم
if ($action === 'webp_scan' || $action === 'webp_step') {
    $csrf->verify('ajax');
    if (!isOwner()) { http_response_code(403); echo json_encode(['status' => false, 'message' => 'للمالك فقط']); exit; }
    if (!function_exists('imagewebp')) { echo json_encode(['status' => false, 'message' => 'الاستضافة لا تدعم WebP في مكتبة GD.']); exit; }
    @set_time_limit(120);
    $list = mediaWebpCandidates();
    if ($action === 'webp_scan') {
        $bytes = 0;
        foreach ($list as $c) $bytes += (int) @filesize(getpath() . 'files/' . $c['d'] . '/' . $c['f']);
        echo json_encode(['status' => true, 'count' => count($list), 'bytes' => $bytes]);
        exit;
    }
    // الخطوة: أول N مرشحين (المحوَّل يخرج من القائمة تلقائياً لأن اسمه صار .webp)؛ الفاشل يُتخطّى بإزاحة
    $skip = max(0, (int) ($jsonBody['skip'] ?? 0));
    $done = 0; $saved = 0; $failed = 0; $msgs = [];
    foreach (array_slice($list, $skip, 12) as $c) {
        [$ok, $sv, $m] = mediaWebpConvertOne($c);
        if ($ok) { $done++; $saved += $sv; } else { $failed++; if ($m) $msgs[] = $c['f'] . ': ' . $m; }
    }
    if ($done) {
        if (function_exists('clearTwigCache')) @clearTwigCache();
        logAction('media_webp', 'تحويل ' . $done . ' صورة إلى WebP');
    }
    echo json_encode(['status' => true, 'done' => $done, 'failed' => $failed, 'saved' => $saved, 'remaining' => max(0, count($list) - $done - $skip - $failed), 'skip' => $skip + $failed, 'errors' => array_slice($msgs, 0, 5)]);
    exit;
}

if ($action === 'upload') {
    $csrf->verify('ajax');

    if (empty($_FILES['file']['name'])) {
        echo json_encode(['status' => false, 'message' => 'الرجاء اختيار ملف']);
        exit;
    }

    $base = 'media-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
    $imageExts = ['png', 'jpg', 'jpeg', 'svg', 'webp', 'avif', 'gif', 'bmp', 'ico', 'tiff', 'tif', 'heic', 'heif'];
    $uploadExt = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
    if (in_array($uploadExt, $imageExts)) {
        $up = up($base, 'file', media_dir_abs(), MEDIA_MAX_MB);
    } else {
        // ملفات غير الصور (قوالب HTML، مستندات، أرشيفات...) عبر fileup()
        $up = fileup($base, 'file', media_dir_abs(), MEDIA_MAX_MB);
    }

    if ($up !== 'uploaded_done') {
        echo json_encode(['status' => false, 'message' => is_string($up) ? $up : 'فشل رفع الملف']);
        exit;
    }

    global $filename;
    $admin = currentAdmin();
    $originalName = safer($_FILES['file']['name']);
    $mime = @finfo_file(finfo_open(FILEINFO_MIME_TYPE), media_dir_abs() . $filename);
    $size = @filesize(media_dir_abs() . $filename);

    $id = dbInsert(
        'media',
        'filename, original_name, mime_type, size, uploaded_by, date',
        [$filename, $originalName, $mime, $size, $admin['id'] ?? null, date('Y-m-d H:i:s')]
    );

    logAction('media_upload', 'تم رفع ملف لمكتبة الوسائط: ' . $filename);

    global $site;
    echo json_encode([
        'status' => true,
        'message' => 'تم الرفع بنجاح',
        'item' => [
            'id' => $id,
            'filename' => $filename,
            'original_name' => $originalName,
            'mime_type' => $mime,
            'size' => $size,
            'alt' => '',
            'url' => $site['site_url'] . MEDIA_DIR_REL . $filename,
        ],
    ]);
    exit;
}

if ($action === 'delete') {
    $csrf->verify('ajax');
    if (function_exists('adminApiGuard')) adminApiGuard('media'); // الحذف لمن يملك قسم الوسائط
    $id = numer($_POST['id'] ?? ($jsonBody['id'] ?? 0));

    dbSelect('media', 'id, filename', 'WHERE id = ? LIMIT 1', [$id]);
    global $rows, $countrows;
    if ($countrows !== 1) {
        echo json_encode(['status' => false, 'message' => 'الملف غير موجود']);
        exit;
    }
    $item = $rows[0];
    $path = media_dir_abs() . $item['filename'];
    if (is_file($path)) {
        @unlink($path);
    }
    dbDelete('media', 'WHERE id = ? LIMIT 1', [$id]);
    logAction('media_delete', 'تم حذف ملف من مكتبة الوسائط: ' . $item['filename']);

    echo json_encode(['status' => true, 'message' => 'تم الحذف']);
    exit;
}

echo json_encode(['status' => false, 'message' => 'إجراء غير معروف']);
