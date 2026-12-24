<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * متجر القوالب داخل لوحة التحكم (owner فقط، POST JSON + CSRF ajax):
 *  catalog  : الفهرس الموقّع + تقرير التوافق + حالة كل قالب (تثبيت/تحديث/مثبّت) — force=1 يتجاوز الذاكرة المؤقتة
 *  install  : تثبيت أو تحديث قالب (تنزيل ← مطابقة SHA-256 ← فحص ← نسخة احتياطية ← تثبيت)
 *  settings : حفظ رابط المتجر والمفتاح العام
 */
header('Content-Type: application/json; charset=utf-8');
if (!isOwner()) {
  http_response_code(403);
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
$csrf->verify('ajax');
@set_time_limit(120);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string) ($in['action'] ?? '');
$out = function ($a) {
  echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
};

if ($action === 'settings') {
  $url = trim((string) ($in['url'] ?? ''));
  $key = trim((string) ($in['pubkey'] ?? ''));
  if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
    $out(['status' => false, 'message' => 'رابط المتجر غير صالح']);
  }
  if ($key !== '' && (!function_exists('openssl_pkey_get_public') || !@openssl_pkey_get_public($key))) {
    $out(['status' => false, 'message' => 'المفتاح العام غير صالح — الصقه كاملاً بصيغة PEM (يبدأ بـ -----BEGIN PUBLIC KEY-----)']);
  }
  saveSetting('theme_store_url', $url);
  saveSetting('theme_store_pubkey', $key);
  logAction('theme_store_settings', 'تحديث إعدادات متجر القوالب: ' . ($url ?: THEME_STORE_DEFAULT_URL));
  $out(['status' => true, 'message' => 'تم حفظ إعدادات المتجر']);
}

if ($action === 'catalog') {
  global $site;
  $cat = themeMarketCatalog(!empty($in['force']));
  $base = ['store_url' => themeMarketUrl(), 'has_key' => themeMarketPublicKey() !== '', 'custom_key' => trim((string) ($site['theme_store_pubkey'] ?? '')) !== '',
    'url_setting' => (string) ($site['theme_store_url'] ?? ''), 'pubkey_setting' => (string) ($site['theme_store_pubkey'] ?? ''), 'default_url' => THEME_STORE_DEFAULT_URL];
  if (!$cat['ok']) {
    $out(['status' => false, 'message' => $cat['error'], 'code' => $cat['code'] ?? ''] + $base);
  }
  $list = [];
  foreach ($cat['catalog']['themes'] as $t) {
    $slug = themeSlugify($t['slug'] ?? '');
    if ($slug === '') {
      continue;
    }
    $installed = is_dir(getpath() . 'templates/' . $slug);
    $iv = $installed ? themeInstalledVersion($slug) : '';
    $state = !$installed ? 'install' : (($iv === '' || version_compare((string) $t['version'], $iv, '>')) ? 'update' : 'installed');
    $list[] = [
      'slug' => $slug,
      'name' => (string) ($t['name'] ?? $slug),
      'description' => (string) ($t['description'] ?? ''),
      'version' => (string) ($t['version'] ?? ''),
      'author' => (string) ($t['author'] ?? ''),
      'author_url' => (string) ($t['author_url'] ?? ''),
      'activity_type' => (string) ($t['activity_type'] ?? ''),
      'languages' => $t['languages'] ?? [],
      'demo_url' => preg_match('#^https?://#i', (string) ($t['demo_url'] ?? '')) ? $t['demo_url'] : '',
      'screenshot' => preg_match('#^https?://#i', (string) ($t['screenshot'] ?? '')) ? $t['screenshot'] : '',
      'size' => (int) ($t['size'] ?? 0),
      'downloads' => (int) ($t['downloads'] ?? 0),
      'featured' => !empty($t['featured']),
      'changelog' => (string) ($t['changelog'] ?? ''),
      'updated' => (string) ($t['updated'] ?? ''),
      'state' => $state,
      'installed_version' => $iv,
      'active' => ($site['theme'] ?? '') === $slug,
      'compat' => themeMarketCompat($t),
    ];
  }
  // المقترح لنشاطك أولاً، ثم المميّز
  usort($list, function ($a, $b) {
    return [$b['compat']['recommended'], $b['featured']] <=> [$a['compat']['recommended'], $a['featured']];
  });
  $out(['status' => true, 'store' => (string) ($cat['catalog']['store'] ?? ''), 'cached_at' => date('Y-m-d H:i', $cat['cached_at']), 'themes' => $list] + $base);
}

if ($action === 'install') {
  $lock = themeTmpDir('theme_market') . 'install.lock';
  if (is_file($lock) && filemtime($lock) > time() - 120) {
    $out(['status' => false, 'message' => 'يوجد تثبيت آخر قيد التنفيذ — انتظر قليلاً']);
  }
  @touch($lock);
  try {
    $r = themeMarketInstall((string) ($in['slug'] ?? ''));
  } finally {
    @unlink($lock);
  }
  if (!$r['ok']) {
    $out(['status' => false, 'message' => $r['error']]);
  }
  $out(['status' => true, 'slug' => $r['slug'], 'version' => $r['version'], 'updated' => $r['updated'], 'backup' => $r['backup'], 'warnings' => $r['warnings'],
    'preview_url' => rtrim($site['site_url'], '/') . '/?start_preview=' . rawurlencode($r['slug']),
    'message' => ($r['updated'] ? 'تم تحديث القالب إلى الإصدار ' : 'تم تثبيت القالب — الإصدار ') . $r['version']]);
}

$out(['status' => false, 'message' => 'طلب غير صالح']);
