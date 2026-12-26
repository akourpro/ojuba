<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!login_check_admin()) {
  http_response_code(403);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
/**
 * صور المشاركة (og:image) المولَّدة لصفحات الأعمال — راجع ogPortfolioImageUrl() بـ includes/functions.php
 * و abma/js/og-card.js (الرسم داخل المتصفح).
 *   GET  ?action=pending  → قائمة البطاقات الناقصة/القديمة مع بياناتها وإعدادات القالب
 *   POST action=save      → حفظ صورة PNG مرسومة (multipart: id, lang, hash, file) — ترويسة _csrf
 * متاح لأي حساب لوحة تحكم (owner/editor) لأن تحرير معرض الأعمال متاح للاثنين.
 */
header('Content-Type: application/json; charset=utf-8');

$ogDir = getpath() . 'files/og/';
if (!is_dir($ogDir)) {
  @mkdir($ogDir, 0755, true);
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'pending') {
  $force = !empty($_GET['force']);
  $items = [];
  // كل الأعمدة (نفس ما يمرّره portfolio/view.php لـ ogPortfolioImageUrl) حتى تتطابق البصمة مع حقول التخطيطات البديلة
  dbSelect("portfolio", "*", "WHERE status = ? ORDER BY id DESC", ["active"]);
  $list = $rows ?: [];
  foreach ($list as $row) {
    foreach (ogLanguages() as $lang) {
      $hash = ogPortfolioHash($row, $lang);
      $file = 'portfolio-' . (int)$row['id'] . '-' . $lang . '-' . $hash . '.png';
      if ($force || !is_file($ogDir . $file)) {
        $items[] = ['id' => (int)$row['id'], 'hash' => $hash, 'data' => ogPortfolioCardData($row, $lang)];
      }
    }
  }
  $cfg = ogThemeConfig();
  echo json_encode(['status' => true, 'config' => $cfg, 'items' => $items], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $csrf->verify('ajax');
  $id = (int)($_POST['id'] ?? 0);
  $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'ar';
  $hash = preg_replace('/[^a-f0-9]/', '', (string)($_POST['hash'] ?? ''));
  if ($id < 1 || strlen($hash) !== 10 || empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
    echo json_encode(['status' => false, 'message' => 'بيانات غير صالحة']);
    exit;
  }
  $info = @getimagesize($_FILES['file']['tmp_name']);
  if (!$info || $info['mime'] !== 'image/png' || $info[0] !== 1200 || $info[1] !== 630 || filesize($_FILES['file']['tmp_name']) > 4 * 1024 * 1024) {
    echo json_encode(['status' => false, 'message' => 'الصورة يجب أن تكون PNG بمقاس 1200×630']);
    exit;
  }
  dbSelect("portfolio", "id", "WHERE id = ? LIMIT 1", [$id]);
  if ($countrows !== 1) {
    echo json_encode(['status' => false, 'message' => 'العمل غير موجود']);
    exit;
  }
  // حذف النسخ المولَّدة الأقدم لنفس العمل واللغة (ملفات تخزين مؤقت مولَّدة فقط)
  foreach (glob($ogDir . 'portfolio-' . $id . '-' . $lang . '-*.png') ?: [] as $old) {
    @unlink($old);
  }
  $target = $ogDir . 'portfolio-' . $id . '-' . $lang . '-' . $hash . '.png';
  if (move_uploaded_file($_FILES['file']['tmp_name'], $target)) {
    @chmod($target, 0644);
    echo json_encode(['status' => true]);
  } else {
    echo json_encode(['status' => false, 'message' => 'تعذّر حفظ الصورة']);
  }
  exit;
}

http_response_code(400);
echo json_encode(['status' => false, 'message' => 'إجراء غير معروف']);
