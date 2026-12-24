<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * استيراد قالب جديد عبر ملف zip — للمالك (Owner) فقط.
 *
 * تدفّق العمل على مرحلتين لتفادي الكتابة فوق قالب موجود بدون تأكيد:
 * 1) action=upload  → يستقبل الملف، يتحقق منه بالكامل (امتدادات، Zip Slip، أحجام،
 *    ملفات .htaccess ممنوعة، فحص أكواد PHP مضمّنة داخل ملفات نصية)، يستخرجه لمجلد
 *    مؤقت محمي. لو الاسم غير متكرر يُنقل مباشرة لـ templates/ وينتهي الأمر. لو
 *    متكرر، يُبقي الملفات بمجلد مؤقت ويعيد "conflict" بانتظار تأكيد الاستبدال.
 * 2) action=confirm → يُستدعى فقط عند وجود تعارض بالاسم، إما لإتمام الاستبدال أو
 *    لإلغاء العملية وتنظيف المجلد المؤقت.
 *
 * ملاحظة: لا حاجة لتضمين includes/config.php أو includes/functions.php أو
 * includes/csrf.php هنا — abma/.htaccess يُحمّل abma/autoload.php تلقائياً قبل
 * أي ملف PHP داخل abma/ (بما فيها هذا الملف)، وهو ما يوفر $csrf وكل الدوال
 * المشتركة والتحقق من تسجيل الدخول جاهزة مسبقاً.
 */

requireOwner();
header('Content-Type: application/json; charset=utf-8');

function jerr($msg)
{
    echo json_encode(['status' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function rrmdir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

$action = safer($_POST['action'] ?? '');

$tmpRoot = themeTmpDir('theme_import');
// الفحص الكامل (امتدادات، Zip Slip، أحجام، أكواد PHP) في themeZipStage() — includes/themes.php
const MAX_ZIP_SIZE = 20 * 1024 * 1024;          // 20 ميجا لملف الـ zip نفسه
const MAX_TOTAL_UNCOMPRESSED = 100 * 1024 * 1024; // 100 ميجا بعد فك الضغط بالكامل
const MAX_FILE_COUNT = 3000;
const MAX_SINGLE_FILE = 15 * 1024 * 1024;        // 15 ميجا لأي ملف منفرد داخل الأرشيف

if ($action === 'upload') {
    $csrf->verify('ajax');

    if (empty($_FILES['zipfile']) || !is_uploaded_file($_FILES['zipfile']['tmp_name'] ?? '')) {
        jerr('لم يتم رفع أي ملف');
    }
    if (($_FILES['zipfile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        jerr('فشل رفع الملف إلى السيرفر');
    }

    $tmpUploaded = $_FILES['zipfile']['tmp_name'];
    $origName = $_FILES['zipfile']['name'];
    $size = filesize($tmpUploaded);

    if ($size <= 0) {
        jerr('الملف المرفوع فارغ');
    }
    if ($size > MAX_ZIP_SIZE) {
        jerr('حجم الملف أكبر من الحد المسموح (20 ميجابايت)');
    }
    if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'zip') {
        jerr('يجب أن يكون الملف بصيغة zip فقط');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpUploaded);
    finfo_close($finfo);
    $okMimes = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];
    if (!in_array($mime, $okMimes, true)) {
        jerr('نوع الملف غير صالح، يجب أن يكون أرشيف zip حقيقي');
    }

    $st = themeZipStage($tmpUploaded, $origName);
    if (!$st['ok']) {
        jerr($st['error']);
    }
    $slug = $st['slug'];
    $warnings = $st['warnings'];
    $token = $st['token'];

    if (!is_dir(getpath() . 'templates/' . $slug)) {
        $res = themeInstallFromStage($st['root'], $st['staging'], $slug);
        if (!$res['ok']) {
            jerr($res['error']);
        }
        logAction('theme_import', 'تم استيراد قالب جديد عبر ملف zip: ' . $slug);
        echo json_encode(['status' => true, 'imported' => true, 'slug' => $slug, 'message' => 'تم استيراد القالب بنجاح', 'warnings' => $warnings], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode([
        'status' => true,
        'conflict' => true,
        'slug' => $slug,
        'staging_token' => $token,
        'message' => 'يوجد قالب بنفس الاسم (' . $slug . ') مسبقاً — هل تريد استبداله؟ (تُحفظ نسخة احتياطية من القديم تلقائياً)',
        'warnings' => $warnings,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'confirm') {
    $csrf->verify('ajax');

    $token = safer($_POST['staging_token'] ?? '');
    $slug = strtolower(preg_replace('/[^a-z0-9_-]+/', '-', safer($_POST['slug'] ?? '')));
    $confirm = !empty($_POST['confirm']) && $_POST['confirm'] !== 'false' && $_POST['confirm'] !== '0';

    if ($token === '' || $slug === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
        jerr('طلب غير صالح');
    }

    $stagingDir = $tmpRoot . $token;
    if (!is_dir($stagingDir)) {
        jerr('انتهت صلاحية عملية الاستيراد (مضى أكثر من ساعة أو تم إلغاؤها) — يرجى رفع الملف مجدداً');
    }

    if (!$confirm) {
        rrmdir($stagingDir);
        echo json_encode(['status' => true, 'cancelled' => true, 'message' => 'تم إلغاء الاستيراد'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $res = themeInstallFromStage(themeStageRoot($stagingDir), $stagingDir, $slug);
    if (!$res['ok']) {
        jerr($res['error']);
    }
    logAction('theme_import', 'تم استيراد قالب عبر zip مع استبدال قالب موجود بنفس الاسم: ' . $slug);
    echo json_encode(['status' => true, 'imported' => true, 'slug' => $slug, 'backup' => $res['backup'], 'message' => 'تم استبدال القالب واستيراده بنجاح'], JSON_UNESCAPED_UNICODE);
    exit;
}

jerr('طلب غير صالح');
