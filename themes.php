<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * معرض القوالب العام لموقع المتجر (styles.ojuba.net/themes، أو الرئيسية إن فُعّل themestore_home).
 * مستند مستقل لا يعتمد على القالب النشط، يعرض القوالب المنشورة في «سجل القوالب».
 */
if (!moduleEnabled('themestore')) {
	http_response_code(404);
	include __DIR__ . '/errors/404.php';
	exit;
}
storeEnsureTables();
global $con, $language;
$en = ($language ?? 'ar') === 'en';
$t = function ($ar, $enT) use ($en) { return $en ? $enT : $ar; };
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$rows = $con->query("SELECT * FROM store_themes WHERE status = 'active' AND zip_file IS NOT NULL ORDER BY featured DESC, ordering ASC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$items = array_map('storeThemeRow', $rows);
$acts = ['company' => $t('شركات', 'Companies'), 'tech_company' => $t('منتجات تقنية', 'Tech products'), 'consulting_company' => $t('خدمات مهنية', 'Services'),
	'blog' => $t('مدونات وأخبار', 'Blogs & news'), 'personal_portfolio' => $t('معارض شخصية', 'Portfolios'), 'other' => $t('أخرى', 'Other')];
$siteName = $en ? ($site['name_en'] ?: $site['name']) : $site['name'];
$base = rtrim($site['site_url'], '/') . '/';
$self = $base . 'themes';
$logo = !empty($site['logo_color']) ? $base . 'files/images/' . $site['logo_color'] : '';
$desc = $t('قوالب جاهزة لنظام أُعجوبة: ثبّت أي قالب من لوحة تحكم موقعك بضغطة واحدة، وعاينه على محتواك قبل تفعيله.', 'Ready-made themes for Ojuba CMS: install any theme from your dashboard in one click and preview it on your own content first.');
$langSw = $en ? $self . '?lang=ar' : $self . '?lang=en';
?><!doctype html>
<html lang="<?php echo $en ? 'en' : 'ar' ?>" dir="<?php echo $en ? 'ltr' : 'rtl' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $h($t('قوالب أُعجوبة', 'Ojuba Themes') . ' — ' . $siteName) ?></title>
<meta name="description" content="<?php echo $h($desc) ?>">
<link rel="canonical" href="<?php echo $h($self . ($en ? '?lang=en' : '')) ?>">
<meta property="og:title" content="<?php echo $h($t('قوالب أُعجوبة', 'Ojuba Themes')) ?>">
<meta property="og:description" content="<?php echo $h($desc) ?>">
<?php if ($items && $items[0]['screenshot']): ?><meta property="og:image" content="<?php echo $h($items[0]['screenshot']) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Readex+Pro:wght@500;700&display=swap" rel="stylesheet">
<style>
:root{--ink:#0f1222;--muted:#5b6070;--line:#e7e4dd;--paper:#fbf9f5;--card:#fff;--accent:#ff5b3a;--accent2:#603cf7}
*{box-sizing:border-box}body{margin:0;font-family:"IBM Plex Sans Arabic",system-ui,sans-serif;background:var(--paper);color:var(--ink);line-height:1.7}
a{color:inherit}.wrap{max-width:1200px;margin:0 auto;padding:0 20px}
header{position:sticky;top:0;z-index:5;background:rgba(251,249,245,.9);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.bar{display:flex;align-items:center;justify-content:space-between;height:64px;gap:12px}.brand{display:flex;align-items:center;gap:10px;font-family:"Readex Pro";font-weight:700;text-decoration:none}
.brand img{height:30px;width:auto}.lang{border:1px solid var(--line);border-radius:999px;padding:6px 14px;text-decoration:none;font-size:14px}
.hero{padding:64px 0 28px;text-align:center}.hero h1{font-family:"Readex Pro";font-size:clamp(30px,5vw,48px);line-height:1.25;margin:0 0 12px}
.hero p{max-width:640px;margin:0 auto;color:var(--muted);font-size:18px}
.steps{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin:22px 0 0;padding:0;list-style:none;font-size:14px;color:var(--muted)}
.steps li{background:var(--card);border:1px solid var(--line);border-radius:999px;padding:6px 14px}.steps b{color:var(--accent)}
.tools{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin:28px 0 18px}
.chips{display:flex;gap:8px;flex-wrap:wrap}.chip{border:1px solid var(--line);background:var(--card);border-radius:999px;padding:7px 14px;font:inherit;font-size:14px;cursor:pointer}
.chip[aria-pressed=true]{background:var(--ink);color:#fff;border-color:var(--ink)}
.search{flex:0 1 280px;border:1px solid var(--line);background:var(--card);border-radius:12px;padding:10px 14px;font:inherit;min-width:0}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:22px;padding-bottom:70px}
.card{background:var(--card);border:1px solid var(--line);border-radius:18px;overflow:hidden;display:flex;flex-direction:column;transition:transform .2s,box-shadow .2s}
.card:hover{transform:translateY(-3px);box-shadow:0 18px 40px -22px rgba(15,18,34,.35)}
.shot{aspect-ratio:16/10;background:#eee center top/cover no-repeat;border-bottom:1px solid var(--line);position:relative}
.badge{position:absolute;inset-inline-start:12px;top:12px;background:var(--accent);color:#fff;font-size:12px;font-weight:600;border-radius:999px;padding:3px 10px}
.body{padding:18px 18px 14px;flex:1;display:flex;flex-direction:column;gap:8px}.body h2{font-family:"Readex Pro";font-size:20px;margin:0}
.meta{display:flex;gap:8px;flex-wrap:wrap;font-size:13px;color:var(--muted)}.meta span{background:var(--paper);border-radius:8px;padding:2px 8px}
.body p{margin:0;color:var(--muted);font-size:15px}.acts{display:flex;gap:8px;padding:0 18px 18px}
.btn{flex:1;text-align:center;text-decoration:none;border-radius:12px;padding:10px 12px;font-weight:600;font-size:14px;border:1px solid var(--line)}
.btn.primary{background:var(--ink);color:#fff;border-color:var(--ink)}.empty{text-align:center;color:var(--muted);padding:80px 0}
footer{border-top:1px solid var(--line);padding:26px 0;color:var(--muted);font-size:14px;text-align:center}
@media (max-width:640px){.hero{padding-top:40px}.tools{flex-direction:column;align-items:stretch}.search{flex-basis:auto}}
</style>
</head>
<body>
<header><div class="wrap bar">
  <a class="brand" href="<?php echo $h($self) ?>"><?php if ($logo): ?><img src="<?php echo $h($logo) ?>" alt="<?php echo $h($siteName) ?>"><?php else: ?><?php echo $h($siteName) ?><?php endif; ?></a>
  <?php if (($site['language_mode'] ?? 'both') === 'both'): ?><a class="lang" href="<?php echo $h($langSw) ?>"><?php echo $en ? 'العربية' : 'English' ?></a><?php endif; ?>
</div></header>
<main class="wrap">
  <section class="hero">
    <h1><?php echo $h($t('قوالب جاهزة لموقعك', 'Themes for your site')) ?></h1>
    <p><?php echo $h($desc) ?></p>
    <ol class="steps">
      <li><b>1</b> <?php echo $h($t('لوحة التحكم ▸ القوالب ▸ متجر القوالب', 'Dashboard ▸ Themes ▸ Theme store')) ?></li>
      <li><b>2</b> <?php echo $h($t('تثبيت وتقرير توافق مع محتواك', 'Install with a compatibility report')) ?></li>
      <li><b>3</b> <?php echo $h($t('معاينة ثم تفعيل', 'Preview, then activate')) ?></li>
    </ol>
  </section>
  <?php if (!$items): ?>
    <p class="empty"><?php echo $h($t('لا توجد قوالب منشورة بعد.', 'No themes published yet.')) ?></p>
  <?php else: ?>
  <div class="tools">
    <div class="chips" role="group">
      <button type="button" class="chip" data-f="" aria-pressed="true"><?php echo $h($t('الكل', 'All')) ?> (<?php echo count($items) ?>)</button>
      <?php foreach (array_unique(array_column($items, 'activity_type')) as $a): if (!isset($acts[$a])) continue; ?>
        <button type="button" class="chip" data-f="<?php echo $h($a) ?>" aria-pressed="false"><?php echo $h($acts[$a]) ?></button>
      <?php endforeach; ?>
    </div>
    <input type="search" class="search" id="q" placeholder="<?php echo $h($t('ابحث عن قالب…', 'Search themes…')) ?>">
  </div>
  <div class="grid" id="grid">
    <?php foreach ($items as $it): $nm = $en ? $it['name_en'] : $it['name']; $ds = $en ? $it['description_en'] : $it['description']; ?>
    <article class="card" data-a="<?php echo $h($it['activity_type']) ?>" data-s="<?php echo $h(mb_strtolower($it['name'] . ' ' . $it['name_en'] . ' ' . $it['slug'])) ?>">
      <div class="shot" style="background-image:url('<?php echo $h($it['screenshot']) ?>')"><?php if ($it['featured']): ?><span class="badge"><?php echo $h($t('مميّز', 'Featured')) ?></span><?php endif; ?></div>
      <div class="body">
        <h2><?php echo $h($nm) ?></h2>
        <div class="meta"><span dir="ltr">v<?php echo $h($it['version']) ?></span><?php if (isset($acts[$it['activity_type']])): ?><span><?php echo $h($acts[$it['activity_type']]) ?></span><?php endif; ?><span><?php echo $h(implode(' · ', array_map(function ($l) use ($t) { return $l === 'ar' ? $t('عربي', 'Arabic') : $t('إنجليزي', 'English'); }, $it['languages']))) ?></span><?php if ($it['author']): ?><span><?php echo $h($it['author']) ?></span><?php endif; ?></div>
        <?php if ($ds): ?><p><?php echo $h($ds) ?></p><?php endif; ?>
      </div>
      <div class="acts">
        <?php if ($it['demo_url']): ?><a class="btn primary" href="<?php echo $h($it['demo_url']) ?>" target="_blank" rel="noopener"><?php echo $h($t('تجربة حيّة', 'Live demo')) ?></a><?php endif; ?>
        <a class="btn" href="<?php echo $h($it['download']) ?>" rel="nofollow"><?php echo $h($t('تنزيل ZIP', 'Download ZIP')) ?></a>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
<footer><div class="wrap">© <?php echo date('Y') ?> <?php echo $h($siteName) ?> — <?php echo $h($t('قوالب تعمل مع أُعجوبة', 'Themes for Ojuba CMS')) ?></div></footer>
<script>
(function(){var g=document.getElementById('grid');if(!g)return;var f='',q='';
function run(){[].forEach.call(g.children,function(c){c.hidden=!((!f||c.dataset.a===f)&&(!q||c.dataset.s.indexOf(q)>-1));});}
[].forEach.call(document.querySelectorAll('.chip'),function(b){b.addEventListener('click',function(){f=b.dataset.f;[].forEach.call(document.querySelectorAll('.chip'),function(x){x.setAttribute('aria-pressed',x===b);});run();});});
document.getElementById('q').addEventListener('input',function(e){q=e.target.value.trim().toLowerCase();run();});})();
</script>
</body>
</html>
