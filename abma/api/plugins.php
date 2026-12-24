<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * إدارة الإضافات البرمجية (owner فقط + CSRF ajax):
 *  activate / deactivate / delete       : JSON {action, slug}
 *  upload                               : multipart (zipfile) — تثبيت أو تحديث إضافة من ملف ZIP
 *  catalog / install / settings         : متجر الإضافات (فهرس موقّع + تثبيت بالتحقق من البصمة)
 */
header('Content-Type: application/json; charset=utf-8');
if (!isOwner()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
@set_time_limit(120);
$in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$action = (string) ($in['action'] ?? '');
$slug = (string) ($in['slug'] ?? '');
$out = function ($a) {
  echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
};

if ($action === 'activate') {
  $r = pluginActivate($slug);
  $out($r['ok'] ? ['status' => true, 'message' => 'تم تفعيل الإضافة'] : ['status' => false, 'message' => $r['error']]);
}
if ($action === 'deactivate') {
  pluginDeactivate($slug);
  $out(['status' => true, 'message' => 'تم تعطيل الإضافة']);
}
if ($action === 'delete') {
  $r = pluginDelete($slug);
  $out($r['ok'] ? ['status' => true, 'message' => 'تم حذف الإضافة' . ($r['warning'] ? ' — ' . $r['warning'] : '')] : ['status' => false, 'message' => $r['error']]);
}

if ($action === 'upload') {
  $f = $_FILES['zipfile'] ?? null;
  if (!$f || empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
    $out(['status' => false, 'message' => 'اختر ملف ZIP للإضافة']);
  }
  if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'zip' || filesize($f['tmp_name']) > 25 * 1024 * 1024) {
    $out(['status' => false, 'message' => 'يجب أن يكون الملف ZIP بحجم أقصى 25 ميجابايت']);
  }
  $st = pluginZipStage($f['tmp_name']);
  if (!$st['ok']) {
    $out(['status' => false, 'message' => $st['error']]);
  }
  $old = pluginRead($st['slug']);
  $res = pluginInstallFromStage($st['root'], $st['staging'], $st['slug']);
  if (!$res['ok']) {
    $out(['status' => false, 'message' => $res['error']]);
  }
  $new = pluginRead($st['slug']);
  logAction($res['updated'] ? 'plugin_update' : 'plugin_install', ($res['updated'] ? 'تحديث إضافة من ملف: ' : 'تثبيت إضافة من ملف: ') . $st['slug'] . ' ' . ($new['version'] ?? ''));
  $out(['status' => true, 'slug' => $st['slug'], 'updated' => $res['updated'], 'active' => pluginIsActive($st['slug']),
    'message' => $res['updated'] ? 'تم تحديث «' . ($new['name'] ?? $st['slug']) . '» من ' . ($old['version'] ?? '') . ' إلى ' . ($new['version'] ?? '') : 'تم تثبيت «' . ($new['name'] ?? $st['slug']) . '» — فعّلها لتبدأ العمل',
    'warnings' => array_values(array_filter(array_merge($st['warnings'], [$res['warning']])))]);
}

if ($action === 'settings') {
  $url = trim((string) ($in['url'] ?? ''));
  $key = trim((string) ($in['pubkey'] ?? ''));
  if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
    $out(['status' => false, 'message' => 'رابط المتجر غير صالح']);
  }
  if ($key !== '' && (!function_exists('openssl_pkey_get_public') || !@openssl_pkey_get_public($key))) {
    $out(['status' => false, 'message' => 'المفتاح العام غير صالح — الصقه كاملاً بصيغة PEM (يبدأ بـ -----BEGIN PUBLIC KEY-----)']);
  }
  saveSetting('plugin_store_url', $url);
  saveSetting('plugin_store_pubkey', $key);
  logAction('plugin_store_settings', 'تحديث إعدادات متجر الإضافات: ' . ($url ?: PLUGIN_STORE_DEFAULT_URL));
  $out(['status' => true, 'message' => 'تم حفظ إعدادات المتجر']);
}

if ($action === 'catalog') {
  global $site;
  $cat = pluginMarketCatalog(!empty($in['force']));
  $base = ['store_url' => pluginMarketUrl(), 'has_key' => pluginMarketPublicKey() !== '', 'custom_key' => trim((string) ($site['plugin_store_pubkey'] ?? '')) !== '',
    'url_setting' => (string) ($site['plugin_store_url'] ?? ''), 'pubkey_setting' => (string) ($site['plugin_store_pubkey'] ?? ''), 'default_url' => PLUGIN_STORE_DEFAULT_URL];
  if (!$cat['ok']) {
    $out(['status' => false, 'message' => $cat['error'], 'code' => $cat['code'] ?? ''] + $base);
  }
  $cats = pluginStoreCategories();
  $list = [];
  foreach ($cat['catalog']['plugins'] as $p) {
    $s = (string) ($p['slug'] ?? '');
    if (!pluginSlugValid($s)) {
      continue;
    }
    $inst = pluginRead($s);
    $state = !$inst ? 'install' : (version_compare((string) $p['version'], $inst['version'], '>') ? 'update' : 'installed');
    $list[] = [
      'slug' => $s,
      'name' => (string) ($p['name'] ?? $s),
      'description' => (string) ($p['description'] ?? ''),
      'version' => (string) ($p['version'] ?? ''),
      'author' => (string) ($p['author'] ?? ''),
      'author_url' => preg_match('#^https?://#i', (string) ($p['author_url'] ?? '')) ? $p['author_url'] : '',
      'homepage' => preg_match('#^https?://#i', (string) ($p['homepage'] ?? '')) ? $p['homepage'] : '',
      'category' => (string) ($p['category'] ?? ''),
      'category_label' => $cats[$p['category'] ?? ''] ?? '',
      'icon' => preg_match('#^https?://#i', (string) ($p['icon'] ?? '')) ? $p['icon'] : '',
      'size' => (int) ($p['size'] ?? 0),
      'downloads' => (int) ($p['downloads'] ?? 0),
      'featured' => !empty($p['featured']),
      'changelog' => (string) ($p['changelog'] ?? ''),
      'updated' => (string) ($p['updated'] ?? ''),
      'state' => $state,
      'installed_version' => $inst['version'] ?? '',
      'active' => $inst ? pluginIsActive($s) : false,
      'blocking' => pluginIncompatibleReason(['requires' => $p['min_script'] ?? '', 'requires_php' => $p['min_php'] ?? '']),
    ];
  }
  $out(['status' => true, 'store' => (string) ($cat['catalog']['store'] ?? ''), 'cached_at' => date('Y-m-d H:i', $cat['cached_at']), 'plugins' => $list] + $base);
}

if ($action === 'install') {
  $lock = themeTmpDir('plugin_market') . 'install.lock';
  if (is_file($lock) && filemtime($lock) > time() - 120) {
    $out(['status' => false, 'message' => 'يوجد تثبيت آخر قيد التنفيذ — انتظر قليلاً']);
  }
  @touch($lock);
  try {
    $r = pluginMarketInstall($slug);
  } finally {
    @unlink($lock);
  }
  if (!$r['ok']) {
    $out(['status' => false, 'message' => $r['error']]);
  }
  $out(['status' => true, 'slug' => $r['slug'], 'version' => $r['version'], 'updated' => $r['updated'], 'active' => pluginIsActive($r['slug']),
    'warnings' => array_values(array_filter(array_merge($r['warnings'], [$r['warning']]))),
    'message' => ($r['updated'] ? 'تم تحديث الإضافة إلى الإصدار ' : 'تم تثبيت الإضافة — الإصدار ') . $r['version']]);
}

$out(['status' => false, 'message' => 'طلب غير صالح']);
