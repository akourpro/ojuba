<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * صفحات الهبوط — إجراءات لوحة التحكم (owner فقط، POST JSON + CSRF ajax):
 *  preview   : يبني HTML الصفحة كاملة من الأقسام الحالية بالباني (بدون حفظ) للمعاينة المباشرة
 *  delete    : حذف صفحة وإحصائياتها
 *  duplicate : نسخة جديدة كمسودة
 */
if (!isOwner()) {
  http_response_code(403);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
landingEnsureTables();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
global $con;

if ($action === 'preview') {
  $lang = ($in['lang'] ?? '') === 'en' ? 'en' : 'ar';
  $GLOBALS['language'] = $lang; // لغة النماذج المضمّنة
  $page = [
    'id' => 0,
    'title' => formClean($in['title'] ?? '', 190),
    'title_en' => formClean($in['title_en'] ?? '', 190),
    'slug' => formSlug($in['slug'] ?? '') ?: 'preview',
    'sections' => landingSanitizeSections($in['sections'] ?? []),
    'settings' => landingSanitizeSettings($in['settings'] ?? []),
  ];
  // المعاينة دائماً بالوضع المستقل (القالب يُضاف حولها عند النشر داخل الموقع)
  if (!$page['settings']['standalone']) {
    $page['settings']['show_brand'] = false;
  }
  header('Content-Type: text/html; charset=utf-8');
  header('X-Robots-Tag: noindex');
  echo landingStandaloneDocument($page, $lang, landingRenderSections($page, $lang, ['preview' => true]), ['preview' => true]);
  exit;
}

header('Content-Type: application/json; charset=utf-8');
$id = (int) ($in['id'] ?? 0);

if ($action === 'delete') {
  dbSelect('landing_pages', 'title', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    echo json_encode(['status' => false, 'message' => 'الصفحة غير موجودة']);
    exit;
  }
  $title = unescapeSafe($rows[0]['title']);
  $con->prepare('DELETE FROM landing_pages WHERE id = ?')->execute([$id]);
  $con->prepare('DELETE FROM landing_views WHERE page_id = ?')->execute([$id]);
  if (landingHomeId() === $id) saveSetting('home_landing_id', '0');
  logAction('landing_delete', 'حذف صفحة هبوط: ' . $title);
  echo json_encode(['status' => true, 'message' => 'حُذفت الصفحة'], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($action === 'set_home') {
  $on = !empty($in['on']);
  if ($on) {
    dbSelect('landing_pages', 'title, status', 'WHERE id = ? LIMIT 1', [$id]);
    if ($countrows != 1) { echo json_encode(['status' => false, 'message' => 'الصفحة غير موجودة']); exit; }
    saveSetting('home_landing_id', (string) $id);
    logAction('landing_update', 'تعيين صفحة هبوط كرئيسية للموقع: ' . unescapeSafe($rows[0]['title']));
    $msg = $rows[0]['status'] === 'active' ? 'أصبحت الصفحة الرئيسية للموقع' : 'عُيّنت رئيسية — انشرها لتظهر للزوار';
  } else {
    if (landingHomeId() === $id) saveSetting('home_landing_id', '0');
    $msg = 'عادت الرئيسية الأصلية للقالب';
  }
  echo json_encode(['status' => true, 'message' => $msg], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($action === 'duplicate') {
  dbSelect('landing_pages', '*', 'WHERE id = ? LIMIT 1', [$id]);
  if ($countrows != 1) {
    echo json_encode(['status' => false, 'message' => 'الصفحة غير موجودة']);
    exit;
  }
  $r = $rows[0];
  $base = $r['slug'] . '-copy';
  $slug = $base;
  $n = 2;
  while (true) {
    dbSelect('landing_pages', 'id', 'WHERE slug = ? LIMIT 1', [$slug]);
    if ($countrows == 0) break;
    $slug = $base . '-' . $n++;
  }
  $now = date('Y-m-d H:i:s');
  $newId = dbInsert('landing_pages', 'title, title_en, slug, sections, settings, status, views, date, updated', [
    unescapeSafe($r['title']) . ' (نسخة)', unescapeSafe($r['title_en']), $slug, $r['sections'], $r['settings'], 'draft', 0, $now, $now,
  ]);
  logAction('landing_create', 'نسخ صفحة هبوط: ' . unescapeSafe($r['title']));
  echo json_encode(['status' => true, 'message' => 'أُنشئت نسخة كمسودة', 'id' => (int) $newId], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(['status' => false, 'message' => 'طلب غير صالح'], JSON_UNESCAPED_UNICODE);
