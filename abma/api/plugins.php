<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * إدارة الإضافات البرمجية (owner فقط + CSRF ajax):
 *  activate / deactivate / delete       : JSON {action, slug}
 *  upload                               : multipart (zipfile) — تثبيت أو تحديث إضافة من ملف ZIP
 *  catalog / install                    : متجر الإضافات (فهرس موقّع + تثبيت بالتحقق من البصمة)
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
  $r = pluginDeactivate($slug);
  $also = array_map('pluginDisplayName', $r['also'] ?? []);
  $out(['status' => true, 'message' => 'تم تعطيل الإضافة' . ($also ? ' — وعُطّلت معها الإضافات المعتمدة عليها: ' . implode('، ', $also) : '')]);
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

if ($action === 'catalog') {
  global $site;
  $cat = pluginMarketCatalog(!empty($in['force']));
  $base = ['store_url' => pluginMarketUrl()];
  if (!$cat['ok']) {
    $out(['status' => false, 'message' => $cat['error'], 'code' => $cat['code'] ?? ''] + $base);
  }
  $cdefs = marketCatalogCategories($cat['catalog']['categories'] ?? null, pluginCategoryDefs(), pluginSubcategoryDefs());
  $catOf = function ($raw) use ($cdefs) {
    $raw = (string) $raw;
    if (isset($cdefs[$raw])) {
      return $raw;
    }
    $k = pluginCategoryKey($raw);
    return isset($cdefs[$k]) ? $k : (string) array_key_first($cdefs);
  };
  $ojEnC = function_exists('adminLang') && adminLang() === 'en';
  $list = [];
  foreach ($cat['catalog']['plugins'] as $p) {
    $pc = $catOf($p['category'] ?? '');
    $s = (string) ($p['slug'] ?? '');
    if (!pluginSlugValid($s)) {
      continue;
    }
    $inst = pluginRead($s);
    $state = !$inst ? 'install' : (version_compare((string) $p['version'], $inst['version'], '>') ? 'update' : 'installed');
    $list[] = [
      'slug' => $s,
      'name' => (string) ((($ojEnL = function_exists('adminLang') && adminLang() === 'en') && !empty($p['name_en'])) ? $p['name_en'] : ($p['name'] ?? $s)),
      'description' => (string) (($ojEnL && !empty($p['description_en'])) ? $p['description_en'] : ($p['description'] ?? '')),
      'version' => (string) ($p['version'] ?? ''),
      'author' => (string) ($p['author'] ?? ''),
      'author_url' => preg_match('#^https?://#i', (string) ($p['author_url'] ?? '')) ? $p['author_url'] : '',
      'homepage' => preg_match('#^https?://#i', (string) ($p['homepage'] ?? '')) ? $p['homepage'] : '',
      'category' => $pc,
      'category_label' => $cdefs[$pc][$ojEnC ? 'label_en' : 'label'] ?? '',
      'subcategory' => isset($cdefs[$pc]['subs'][(string) ($p['subcategory'] ?? '')]) ? (string) $p['subcategory'] : '',
      'icon' => preg_match('#^https?://#i', (string) ($p['icon'] ?? '')) ? $p['icon'] : '',
      'size' => (int) ($p['size'] ?? 0),
      'downloads' => (int) ($p['downloads'] ?? 0),
      'featured' => !empty($p['featured']),
      'changelog' => (string) ($p['changelog'] ?? ''),
      'screenshots' => array_values(array_filter(array_map(function ($sh) {
        $u = is_array($sh) ? (string) ($sh['url'] ?? '') : '';
        return preg_match('#^https://#i', $u) ? ['url' => $u, 'caption' => mb_substr((string) ((function_exists('adminLang') && adminLang() === 'en' && !empty($sh['caption_en'])) ? $sh['caption_en'] : ($sh['caption'] ?? '')), 0, 160)] : null;
      }, array_slice((array) ($p['screenshots'] ?? []), 0, 12)))),
      'updated' => (string) ($p['updated'] ?? ''),
      'paid' => !empty($p['paid']),
      'prices' => marketPricesShape($p),
      'buy_url' => preg_match('#^https?://#i', (string) ($p['buy_url'] ?? '')) ? $p['buy_url'] : '',
      'license' => marketLicenseFor('plugins', $s) !== '' ? substr(marketLicenseFor('plugins', $s), -4) : '',
      'state' => $state,
      'installed_version' => $inst['version'] ?? '',
      'active' => $inst ? pluginIsActive($s) : false,
      'depends' => array_map(function ($d) {
        return ['slug' => $d, 'installed' => (bool) pluginRead($d), 'active' => pluginIsActive($d)];
      }, pluginDependsList($p['depends'] ?? [])),
      'blocking' => pluginIncompatibleReason(['requires' => $p['min_script'] ?? '', 'requires_php' => $p['min_php'] ?? '']),
    ];
  }
  $catList = marketCategoryList($cdefs);
  $out(['status' => true, 'store' => (string) ($cat['catalog']['store'] ?? ''), 'cached_at' => date('Y-m-d H:i', $cat['cached_at']), 'plugins' => $list, 'categories' => $catList] + $base);
}


if ($action === 'license') {
  $slug = (string) ($in['slug'] ?? '');
  if (!pluginSlugValid($slug)) {
    $out(['status' => false, 'message' => 'معرّف غير صالح']);
  }
  $key = marketNormalizeKey($in['key'] ?? '');
  if (!empty($in['remove'])) {
    $old = marketLicenseFor('plugins', $slug);
    if ($old !== '') {
      marketLicenseCall('plugins', $slug, $old, 'deactivate');
    }
    marketLicenseSave('plugins', $slug, '');
    $out(['status' => true, 'message' => 'تمت إزالة الترخيص من هذا الموقع وتحرير مقعده']);
  }
  if ($key === '') {
    $out(['status' => false, 'message' => 'صيغة المفتاح غير صحيحة — مثال: OJ-ABCD-EFGH-JKLM-NPQR']);
  }
  $r = marketLicenseCall('plugins', $slug, $key, 'activate');
  if (!$r['ok']) {
    $out(['status' => false, 'message' => $r['error'] ?: 'تعذّر التحقق من الترخيص']);
  }
  marketLicenseSave('plugins', $slug, $key);
  $l = $r['license'] ?: [];
  $out(['status' => true, 'message' => 'تم تفعيل الترخيص لهذا الموقع' . (!empty($l['updates_until']) ? ' — التحديثات حتى ' . $l['updates_until'] : '') . (empty($l['updates_active']) ? ' (منتهية: جدّد للحصول على التحديثات)' : ''), 'license' => $l]);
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
    $out(['status' => false, 'message' => $r['error'], 'code' => $r['code'] ?? '']);
  }
  $out(['status' => true, 'slug' => $r['slug'], 'version' => $r['version'], 'updated' => $r['updated'], 'active' => pluginIsActive($r['slug']),
    'warnings' => array_values(array_filter(array_merge($r['warnings'], [$r['warning']]))),
    'message' => ($r['updated'] ? 'تم تحديث الإضافة إلى الإصدار ' : 'تم تثبيت الإضافة — الإصدار ') . $r['version']]);
}

$out(['status' => false, 'message' => 'طلب غير صالح']);
