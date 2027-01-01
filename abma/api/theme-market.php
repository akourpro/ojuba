<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * متجر القوالب داخل لوحة التحكم (owner فقط، POST JSON + CSRF ajax):
 *  catalog  : الفهرس الموقّع + تقرير التوافق + حالة كل قالب (تثبيت/تحديث/مثبّت) — force=1 يتجاوز الذاكرة المؤقتة
 *  install  : تثبيت أو تحديث قالب (تنزيل ← مطابقة SHA-256 ← فحص ← نسخة احتياطية ← تثبيت)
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

if ($action === 'catalog') {
  global $site;
  $cat = themeMarketCatalog(!empty($in['force']));
  $base = ['store_url' => themeMarketUrl()];
  if (!$cat['ok']) {
    $out(['status' => false, 'message' => $cat['error'], 'code' => $cat['code'] ?? ''] + $base);
  }
  $list = [];
  $tdefs = marketCatalogCategories($cat['catalog']['categories'] ?? null, themeActivityDefs());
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
      'name' => (string) ((($ojEnL = function_exists('adminLang') && adminLang() === 'en') && !empty($t['name_en'])) ? $t['name_en'] : ($t['name'] ?? $slug)),
      'description' => (string) (($ojEnL && !empty($t['description_en'])) ? $t['description_en'] : ($t['description'] ?? '')),
      'version' => (string) ($t['version'] ?? ''),
      'author' => (string) ($t['author'] ?? ''),
      'author_url' => (string) ($t['author_url'] ?? ''),
      'activity_type' => $tc = (isset($tdefs[(string) ($t['activity_type'] ?? '')]) ? (string) $t['activity_type'] : (isset($tdefs['other']) ? 'other' : (string) array_key_first($tdefs))),
      'subcategory' => isset($tdefs[$tc]['subs'][(string) ($t['subcategory'] ?? '')]) ? (string) $t['subcategory'] : '',
      'languages' => $t['languages'] ?? [],
      'demo_url' => preg_match('#^https?://#i', (string) ($t['demo_url'] ?? '')) ? $t['demo_url'] : '',
      'screenshot' => preg_match('#^https?://#i', (string) ($t['screenshot'] ?? '')) ? $t['screenshot'] : '',
      'screenshots' => array_values(array_filter(array_map(function ($sh) {
        $u = is_array($sh) ? (string) ($sh['url'] ?? '') : '';
        return preg_match('#^https://#i', $u) ? ['url' => $u, 'caption' => mb_substr((string) ((function_exists('adminLang') && adminLang() === 'en' && !empty($sh['caption_en'])) ? $sh['caption_en'] : ($sh['caption'] ?? '')), 0, 160)] : null;
      }, array_slice((array) ($t['screenshots'] ?? []), 0, 12)))),
      'size' => (int) ($t['size'] ?? 0),
      'downloads' => (int) ($t['downloads'] ?? 0),
      'featured' => !empty($t['featured']),
      'changelog' => (string) ($t['changelog'] ?? ''),
      'updated' => (string) ($t['updated'] ?? ''),
      'paid' => !empty($t['paid']),
      'prices' => marketPricesShape($t),
      'buy_url' => preg_match('#^https?://#i', (string) ($t['buy_url'] ?? '')) ? $t['buy_url'] : '',
      'license' => marketLicenseFor('themes', $slug) !== '' ? substr(marketLicenseFor('themes', $slug), -4) : '',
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
  $cats = marketCategoryList($tdefs);
  $out(['status' => true, 'store' => (string) ($cat['catalog']['store'] ?? ''), 'cached_at' => date('Y-m-d H:i', $cat['cached_at']), 'themes' => $list, 'categories' => $cats] + $base);
}


if ($action === 'license') {
  $slug = themeSlugify($in['slug'] ?? '');
  $key = marketNormalizeKey($in['key'] ?? '');
  if (!empty($in['remove'])) {
    $old = marketLicenseFor('themes', $slug);
    if ($old !== '') {
      marketLicenseCall('themes', $slug, $old, 'deactivate');
    }
    marketLicenseSave('themes', $slug, '');
    $out(['status' => true, 'message' => 'تمت إزالة الترخيص من هذا الموقع وتحرير مقعده']);
  }
  if ($key === '') {
    $out(['status' => false, 'message' => 'صيغة المفتاح غير صحيحة — مثال: OJ-ABCD-EFGH-JKLM-NPQR']);
  }
  $r = marketLicenseCall('themes', $slug, $key, 'activate');
  if (!$r['ok']) {
    $out(['status' => false, 'message' => $r['error'] ?: 'تعذّر التحقق من الترخيص']);
  }
  marketLicenseSave('themes', $slug, $key);
  $l = $r['license'] ?: [];
  $out(['status' => true, 'message' => 'تم تفعيل الترخيص لهذا الموقع' . (!empty($l['updates_until']) ? ' — التحديثات حتى ' . $l['updates_until'] : '') . (empty($l['updates_active']) ? ' (منتهية: جدّد للحصول على التحديثات)' : ''), 'license' => $l]);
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
    $out(['status' => false, 'message' => $r['error'], 'code' => $r['code'] ?? '']);
  }
  $out(['status' => true, 'slug' => $r['slug'], 'version' => $r['version'], 'updated' => $r['updated'], 'backup' => $r['backup'], 'warnings' => $r['warnings'],
    'preview_url' => rtrim($site['site_url'], '/') . '/?start_preview=' . rawurlencode($r['slug']),
    'message' => ($r['updated'] ? 'تم تحديث القالب إلى الإصدار ' : 'تم تثبيت القالب — الإصدار ') . $r['version']]);
}

$out(['status' => false, 'message' => 'طلب غير صالح']);
