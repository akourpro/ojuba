<?php
/**
 * باني صفحات الهبوط (landing) — المنطق المشترك بين لوحة التحكم والموقع العام.
 * يُحمَّل دائماً من includes/functions.php (دوال فقط، بلا أي تنفيذ عند التحميل).
 *
 * الرابط العام: site.com/lp/{slug} → landing.php
 * الجداول تُنشأ تلقائياً عند أول استخدام بلوحة التحكم (landingEnsureTables)، وأيضاً عبر abma/landing/migrate.php.
 * الأقسام: JSON [{id,type,hidden,bg,anchor,data:{...},items:[{...}]}] — كل نص مُنقّى (بلا وسوم) ويُرمَّز عند العرض،
 * عدا قسم «كود HTML» (html) الذي يُحفظ خاماً لأن الصفحات owner فقط (نفس اصطلاح حقل code بالإعلانات).
 */

/**
 * تعريف أنواع الأقسام: type => [عنوان, أيقونة mdi, وصف, حقول, حقول العنصر المتكرر (أو null)]
 * الحقل: [key, kind, label, bilingual]  — kind: text|textarea|url|image|select:<a,b>|datetime|form|bool|html
 */
function landingSectionTypes()
{
	return [
		'hero' => ['الواجهة الرئيسية', 'mdi-page-layout-header', 'عنوان كبير وزر نداء وصورة', [
			['eyebrow', 'text', 'نص صغير أعلى العنوان', true],
			['title', 'text', 'العنوان الرئيسي', true],
			['subtitle', 'textarea', 'الوصف', true],
			['btn', 'text', 'نص الزر الأساسي', true],
			['btn_url', 'url', 'رابط الزر الأساسي', false],
			['btn2', 'text', 'نص الزر الثانوي', true],
			['btn2_url', 'url', 'رابط الزر الثانوي', false],
			['image', 'image', 'الصورة', false],
			['align', 'select:split,center', 'التخطيط', false],
		], null],
		'features' => ['المزايا', 'mdi-view-grid-outline', 'شبكة بطاقات بأيقونة وعنوان ونص', [
			['title', 'text', 'العنوان', true],
			['subtitle', 'textarea', 'الوصف', true],
			['cols', 'select:3,2,4', 'عدد الأعمدة', false],
		], [
			['icon', 'text', 'رمز (إيموجي) مثل ⚡', false],
			['title', 'text', 'العنوان', true],
			['text', 'textarea', 'النص', true],
		]],
		'media' => ['صورة مع نص', 'mdi-image-text', 'صورة بجانب فقرة وزر', [
			['title', 'text', 'العنوان', true],
			['text', 'textarea', 'النص (سطر لكل فقرة، وابدأ السطر بـ - لنقطة)', true],
			['image', 'image', 'الصورة', false],
			['side', 'select:end,start', 'مكان الصورة', false],
			['btn', 'text', 'نص الزر', true],
			['btn_url', 'url', 'رابط الزر', false],
		], null],
		'stats' => ['أرقام', 'mdi-counter', 'أرقام بارزة مع وصف قصير', [
			['title', 'text', 'العنوان', true],
		], [
			['value', 'text', 'الرقم مثل +250', false],
			['label', 'text', 'الوصف', true],
		]],
		'logos' => ['شعارات العملاء', 'mdi-domain', 'صف شعارات (عملاء، شركاء، رعاة)', [
			['title', 'text', 'العنوان', true],
		], [
			['image', 'image', 'الشعار', false],
			['name', 'text', 'الاسم', false],
			['url', 'url', 'الرابط', false],
		]],
		'pricing' => ['الأسعار', 'mdi-tag-outline', 'باقات بأسعار ومزايا', [
			['title', 'text', 'العنوان', true],
			['subtitle', 'textarea', 'الوصف', true],
		], [
			['name', 'text', 'اسم الباقة', true],
			['price', 'text', 'السعر مثل 299 ر.س', false],
			['period', 'text', 'الفترة مثل شهرياً', true],
			['features', 'textarea', 'المزايا (سطر لكل ميزة)', true],
			['btn', 'text', 'نص الزر', true],
			['btn_url', 'url', 'رابط الزر', false],
			['featured', 'bool', 'باقة مميّزة', false],
		]],
		'testimonials' => ['آراء العملاء', 'mdi-comment-quote-outline', 'اقتباسات بأسماء أصحابها', [
			['title', 'text', 'العنوان', true],
		], [
			['quote', 'textarea', 'الرأي', true],
			['name', 'text', 'الاسم', false],
			['role', 'text', 'الصفة', true],
			['avatar', 'image', 'الصورة', false],
		]],
		'faq' => ['الأسئلة الشائعة', 'mdi-frequently-asked-questions', 'أسئلة تُفتح بالنقر', [
			['title', 'text', 'العنوان', true],
		], [
			['q', 'text', 'السؤال', true],
			['a', 'textarea', 'الإجابة', true],
		]],
		'countdown' => ['عدّاد تنازلي', 'mdi-timer-sand', 'عدّ تنازلي لموعد العرض أو الفعالية', [
			['title', 'text', 'العنوان', true],
			['subtitle', 'textarea', 'الوصف', true],
			['until', 'datetime', 'الموعد', false],
			['ended', 'text', 'النص بعد انتهاء الموعد', true],
			['btn', 'text', 'نص الزر', true],
			['btn_url', 'url', 'رابط الزر', false],
		], null],
		'form' => ['نموذج', 'mdi-form-select', 'أي نموذج من باني النماذج', [
			['title', 'text', 'العنوان', true],
			['text', 'textarea', 'الوصف', true],
			['form', 'form', 'النموذج', false],
		], null],
		'video' => ['فيديو', 'mdi-play-box-outline', 'فيديو يوتيوب مع عنوان', [
			['title', 'text', 'العنوان', true],
			['text', 'textarea', 'الوصف', true],
			['url', 'url', 'رابط يوتيوب', false],
		], null],
		'text' => ['نص', 'mdi-text-box-outline', 'عنوان وفقرات', [
			['title', 'text', 'العنوان', true],
			['body', 'textarea', 'النص (سطر لكل فقرة، وابدأ السطر بـ - لنقطة)', true],
		], null],
		'cta' => ['نداء ختامي', 'mdi-bullhorn-outline', 'شريط بعنوان وزر بارز', [
			['title', 'text', 'العنوان', true],
			['text', 'textarea', 'الوصف', true],
			['btn', 'text', 'نص الزر', true],
			['btn_url', 'url', 'رابط الزر', false],
		], null],
		'html' => ['كود HTML', 'mdi-code-tags', 'كود مخصص (تضمين خريطة، أداة خارجية…)', [
			['code', 'html', 'الكود', false],
		], null],
	];
}

function landingTableExists()
{
	static $exists = null;
	if ($exists !== null) {
		return $exists;
	}
	global $con;
	try {
		$chk = $con->query("SHOW TABLES LIKE 'landing_pages'");
		$exists = $chk && $chk->rowCount() > 0;
	} catch (\Throwable $e) {
		$exists = false;
	}
	return $exists;
}

/** ينشئ الجداول إن لم توجد (آمن لإعادة التشغيل) */
function landingEnsureTables()
{
	global $con;
	$con->exec("CREATE TABLE IF NOT EXISTS `landing_pages` (
		`id` int(11) NOT NULL AUTO_INCREMENT,
		`title` varchar(190) NOT NULL,
		`title_en` varchar(190) DEFAULT NULL,
		`slug` varchar(120) NOT NULL,
		`sections` mediumtext DEFAULT NULL,
		`settings` text DEFAULT NULL,
		`status` varchar(20) NOT NULL DEFAULT 'draft',
		`views` int(11) NOT NULL DEFAULT 0,
		`date` datetime DEFAULT NULL,
		`updated` datetime DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `slug` (`slug`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	$con->exec("CREATE TABLE IF NOT EXISTS `landing_views` (
		`page_id` int(11) NOT NULL,
		`day` date NOT NULL,
		`views` int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY (`page_id`, `day`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function landingRequireModule()
{
	if (!moduleEnabled('landing')) {
		sweet("error", "الوحدة غير مفعّلة", "وحدة صفحات الهبوط غير مفعّلة حالياً. يمكنك تفعيلها من صفحة الإضافات.", "addons");
		exit;
	}
}

/** رابط آمن: http(s) أو مسار داخلي أو #مرساة أو mailto/tel */
function landingUrl($v)
{
	$v = trim((string) $v);
	if ($v === '') {
		return '';
	}
	if (preg_match('#^(https?://|/|\#|mailto:|tel:|\?)#i', $v)) {
		return mb_substr(preg_replace('/[\s"\'<>]/', '', $v), 0, 600);
	}
	if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}(\/.*)?$/i', $v)) {
		return 'https://' . mb_substr($v, 0, 590);
	}
	return '';
}

/** يطبّع قيمة حقل حسب نوعه */
function landingCleanValue($kind, $v)
{
	if ($kind === 'bool') {
		return !empty($v);
	}
	if ($kind === 'url' || $kind === 'image') {
		return landingUrl($v);
	}
	if ($kind === 'datetime') {
		return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $v) ? (string) $v : '';
	}
	if ($kind === 'form') {
		return formSlug($v);
	}
	if ($kind === 'html') {
		return mb_substr((string) $v, 0, 20000);
	}
	if (strpos($kind, 'select:') === 0) {
		$opts = explode(',', substr($kind, 7));
		return in_array((string) $v, $opts, true) ? (string) $v : $opts[0];
	}
	return formClean($v, $kind === 'textarea' ? 4000 : 300);
}

/** يطبّع مجموعة قيم وفق تعريف الحقول (مع نسخة _en للحقول ثنائية اللغة) */
function landingCleanFields($defs, $in)
{
	$in = is_array($in) ? $in : [];
	$out = [];
	foreach ($defs as $d) {
		[$key, $kind, , $bi] = $d;
		$out[$key] = landingCleanValue($kind, $in[$key] ?? '');
		if ($bi) {
			$out[$key . '_en'] = landingCleanValue($kind, $in[$key . '_en'] ?? '');
		}
	}
	return $out;
}

/** يطبّع مصفوفة الأقسام القادمة من الباني */
function landingSanitizeSections($sections)
{
	$types = landingSectionTypes();
	$out = [];
	if (!is_array($sections)) {
		return $out;
	}
	foreach ($sections as $s) {
		if (!is_array($s) || !isset($types[$s['type'] ?? ''])) {
			continue;
		}
		$t = $types[$s['type']];
		$sec = [
			'id' => preg_match('/^[a-z0-9]{4,12}$/', (string) ($s['id'] ?? '')) ? $s['id'] : substr(bin2hex(random_bytes(4)), 0, 8),
			'type' => $s['type'],
			'hidden' => !empty($s['hidden']),
			'bg' => in_array($s['bg'] ?? '', ['default', 'soft', 'accent', 'dark'], true) ? $s['bg'] : 'default',
			'anchor' => preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($s['anchor'] ?? ''))),
			'data' => landingCleanFields($t[3], $s['data'] ?? []),
			'items' => [],
		];
		if ($t[4] && !empty($s['items']) && is_array($s['items'])) {
			foreach (array_slice($s['items'], 0, 24) as $it) {
				$sec['items'][] = landingCleanFields($t[4], $it);
			}
		}
		$out[] = $sec;
	}
	return array_slice($out, 0, 40);
}

function landingSanitizeSettings($s)
{
	$s = is_array($s) ? $s : [];
	$color = (string) ($s['color'] ?? '');
	return [
		'standalone'  => !isset($s['standalone']) || !empty($s['standalone']),
		'mode'        => ($s['mode'] ?? '') === 'dark' ? 'dark' : 'light',
		'color'       => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '',
		'seo_title'   => formClean($s['seo_title'] ?? '', 190),
		'seo_title_en' => formClean($s['seo_title_en'] ?? '', 190),
		'seo_desc'    => formClean($s['seo_desc'] ?? '', 300),
		'seo_desc_en' => formClean($s['seo_desc_en'] ?? '', 300),
		'og_image'    => landingUrl($s['og_image'] ?? ''),
		'noindex'     => !empty($s['noindex']),
		'sticky'      => formClean($s['sticky'] ?? '', 80),
		'sticky_en'   => formClean($s['sticky_en'] ?? '', 80),
		'sticky_url'  => landingUrl($s['sticky_url'] ?? ''),
		'show_brand'  => !isset($s['show_brand']) || !empty($s['show_brand']),
	];
}

function landingDecodeRow($row)
{
	$row['sections'] = json_decode((string) ($row['sections'] ?? ''), true) ?: [];
	$row['settings'] = landingSanitizeSettings(json_decode((string) ($row['settings'] ?? ''), true) ?: []);
	$row['title'] = unescapeSafe($row['title'] ?? '');
	$row['title_en'] = unescapeSafe($row['title_en'] ?? '');
	return $row;
}

function getLandingBySlug($slug)
{
	if (!moduleEnabled('landing') || !landingTableExists()) {
		return null;
	}
	global $rows, $countrows;
	dbSelect('landing_pages', '*', "WHERE slug = ? AND status = 'active' LIMIT 1", [formSlug($slug)]);
	return $countrows == 1 ? landingDecodeRow($rows[0]) : null;
}

/** نص حسب اللغة مع رجوع للعربي */
function landingPick($arr, $key, $lang)
{
	return formPick($arr[$key] ?? '', $arr[$key . '_en'] ?? '', $lang);
}

/** فقرات: سطر = فقرة، وسطور تبدأ بـ - تصبح قائمة */
function landingParagraphs($text)
{
	$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
	$out = '';
	$list = [];
	$flush = function () use (&$list, &$out, $h) {
		if ($list) {
			$out .= '<ul class="ojl-list">' . implode('', array_map(function ($l) use ($h) { return '<li>' . $h($l) . '</li>'; }, $list)) . '</ul>';
			$list = [];
		}
	};
	foreach (preg_split('/\r?\n/', (string) $text) as $line) {
		$line = trim($line);
		if ($line === '') {
			$flush();
			continue;
		}
		if (preg_match('/^[-•*]\s*(.+)$/u', $line, $m)) {
			$list[] = $m[1];
			continue;
		}
		$flush();
		$out .= '<p>' . $h($line) . '</p>';
	}
	$flush();
	return $out;
}

/** HTML الأقسام. $opts: ['preview' => bool] */
function landingRenderSections($page, $lang, $opts = [])
{
	$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
	$preview = !empty($opts['preview']);
	$types = landingSectionTypes();
	$o = '';
	foreach ($page['sections'] as $s) {
		if (!empty($s['hidden']) || !isset($types[$s['type']])) {
			continue;
		}
		$d = $s['data'];
		$t = function ($k) use ($d, $lang) { return landingPick($d, $k, $lang); };
		$btn = function ($textKey, $urlKey, $cls = 'ojl-btn') use ($d, $lang, $h) {
			$txt = landingPick($d, $textKey, $lang);
			if ($txt === '') {
				return '';
			}
			$url = $d[$urlKey] ?? '';
			return '<a class="' . $cls . '" href="' . $h($url !== '' ? $url : '#') . '"' . (preg_match('#^https?://#', $url) && !landingIsInternal($url) ? ' target="_blank" rel="noopener"' : '') . '>' . $h($txt) . '</a>';
		};
		$head = function ($withSub = true) use ($t, $h) {
			$title = $t('title');
			$sub = $withSub ? $t('subtitle') : '';
			if ($title === '' && $sub === '') {
				return '';
			}
			return '<header class="ojl-head">' . ($title !== '' ? '<h2>' . $h($title) . '</h2>' : '') . ($sub !== '' ? '<p>' . nl2br($h($sub)) . '</p>' : '') . '</header>';
		};
		$attr = ' class="ojl-sec ojl-' . $s['type'] . ' ojl-bg-' . $s['bg'] . '"' . ($s['anchor'] !== '' ? ' id="' . $h($s['anchor']) . '"' : '') . ($preview ? ' data-sec="' . $h($s['id']) . '"' : '');
		$inner = '';
		switch ($s['type']) {
			case 'hero':
				$img = $d['image'] ?? '';
				$split = ($d['align'] ?? 'split') === 'split' && $img !== '';
				$inner = '<div class="ojl-in ojl-hero-in' . ($split ? ' is-split' : ' is-center') . '"><div class="ojl-hero-txt">'
					. ($t('eyebrow') !== '' ? '<span class="ojl-eyebrow">' . $h($t('eyebrow')) . '</span>' : '')
					. ($t('title') !== '' ? '<h1>' . $h($t('title')) . '</h1>' : '')
					. ($t('subtitle') !== '' ? '<p class="ojl-lead">' . nl2br($h($t('subtitle'))) . '</p>' : '')
					. '<div class="ojl-btns">' . $btn('btn', 'btn_url') . $btn('btn2', 'btn2_url', 'ojl-btn is-ghost') . '</div></div>'
					. ($img !== '' ? '<div class="ojl-hero-img"><img src="' . $h($img) . '" alt="" loading="eager"></div>' : '') . '</div>';
				break;
			case 'features':
				$cols = (int) ($d['cols'] ?? 3);
				$inner = '<div class="ojl-in">' . $head() . '<div class="ojl-grid c' . $cols . '">';
				foreach ($s['items'] as $it) {
					$inner .= '<article class="ojl-card">' . (($it['icon'] ?? '') !== '' ? '<span class="ojl-ico" aria-hidden="true">' . $h($it['icon']) . '</span>' : '')
						. '<h3>' . $h(landingPick($it, 'title', $lang)) . '</h3><p>' . nl2br($h(landingPick($it, 'text', $lang))) . '</p></article>';
				}
				$inner .= '</div></div>';
				break;
			case 'media':
				$img = $d['image'] ?? '';
				$inner = '<div class="ojl-in ojl-media-in' . (($d['side'] ?? 'end') === 'start' ? ' is-start' : '') . ($img === '' ? ' no-img' : '') . '"><div class="ojl-media-txt">'
					. ($t('title') !== '' ? '<h2>' . $h($t('title')) . '</h2>' : '') . '<div class="ojl-prose">' . landingParagraphs($t('text')) . '</div>'
					. '<div class="ojl-btns">' . $btn('btn', 'btn_url') . '</div></div>'
					. ($img !== '' ? '<div class="ojl-media-img"><img src="' . $h($img) . '" alt="' . $h($t('title')) . '" loading="lazy"></div>' : '') . '</div>';
				break;
			case 'stats':
				$inner = '<div class="ojl-in">' . $head(false) . '<div class="ojl-stats">';
				foreach ($s['items'] as $it) {
					$inner .= '<div class="ojl-stat"><b>' . $h($it['value'] ?? '') . '</b><span>' . $h(landingPick($it, 'label', $lang)) . '</span></div>';
				}
				$inner .= '</div></div>';
				break;
			case 'logos':
				$inner = '<div class="ojl-in">' . $head(false) . '<div class="ojl-logos">';
				foreach ($s['items'] as $it) {
					$img = $it['image'] ?? '';
					$cell = $img !== '' ? '<img src="' . $h($img) . '" alt="' . $h($it['name'] ?? '') . '" loading="lazy">' : '<span>' . $h($it['name'] ?? '') . '</span>';
					$inner .= ($it['url'] ?? '') !== '' ? '<a href="' . $h($it['url']) . '" target="_blank" rel="noopener">' . $cell . '</a>' : '<div>' . $cell . '</div>';
				}
				$inner .= '</div></div>';
				break;
			case 'pricing':
				$inner = '<div class="ojl-in">' . $head() . '<div class="ojl-plans">';
				foreach ($s['items'] as $it) {
					$feat = '';
					foreach (preg_split('/\r?\n/', landingPick($it, 'features', $lang)) as $l) {
						$l = trim(ltrim(trim($l), '-•*'));
						if ($l !== '') {
							$feat .= '<li>' . $h($l) . '</li>';
						}
					}
					$bt = landingPick($it, 'btn', $lang);
					$inner .= '<article class="ojl-plan' . (!empty($it['featured']) ? ' is-featured' : '') . '"><h3>' . $h(landingPick($it, 'name', $lang)) . '</h3>'
						. '<div class="ojl-price"><b>' . $h($it['price'] ?? '') . '</b>' . (landingPick($it, 'period', $lang) !== '' ? '<span>' . $h(landingPick($it, 'period', $lang)) . '</span>' : '') . '</div>'
						. ($feat !== '' ? '<ul>' . $feat . '</ul>' : '')
						. ($bt !== '' ? '<a class="ojl-btn' . (!empty($it['featured']) ? '' : ' is-ghost') . '" href="' . $h(($it['btn_url'] ?? '') ?: '#') . '">' . $h($bt) . '</a>' : '') . '</article>';
				}
				$inner .= '</div></div>';
				break;
			case 'testimonials':
				$inner = '<div class="ojl-in">' . $head(false) . '<div class="ojl-quotes">';
				foreach ($s['items'] as $it) {
					$av = $it['avatar'] ?? '';
					$nm = $it['name'] ?? '';
					$inner .= '<figure class="ojl-quote"><blockquote>' . nl2br($h(landingPick($it, 'quote', $lang))) . '</blockquote><figcaption>'
						. ($av !== '' ? '<img src="' . $h($av) . '" alt="" loading="lazy">' : '<span class="ojl-av">' . $h(mb_substr($nm, 0, 1)) . '</span>')
						. '<span><b>' . $h($nm) . '</b>' . (landingPick($it, 'role', $lang) !== '' ? '<small>' . $h(landingPick($it, 'role', $lang)) . '</small>' : '') . '</span></figcaption></figure>';
				}
				$inner .= '</div></div>';
				break;
			case 'faq':
				$inner = '<div class="ojl-in ojl-narrow">' . $head(false) . '<div class="ojl-faq">';
				foreach ($s['items'] as $it) {
					$inner .= '<details><summary>' . $h(landingPick($it, 'q', $lang)) . '</summary><div>' . landingParagraphs(landingPick($it, 'a', $lang)) . '</div></details>';
				}
				$inner .= '</div></div>';
				break;
			case 'countdown':
				$until = $d['until'] ?? '';
				$ts = $until !== '' ? strtotime(str_replace('T', ' ', $until)) : 0;
				$labels = $lang === 'en' ? ['Days', 'Hours', 'Minutes', 'Seconds'] : ['يوم', 'ساعة', 'دقيقة', 'ثانية'];
				$inner = '<div class="ojl-in ojl-center">' . $head() . '<div class="ojl-count" data-until="' . ($ts ? $ts * 1000 : '') . '" data-ended="' . $h($t('ended')) . '">';
				foreach (['d', 'h', 'm', 's'] as $i => $k) {
					$inner .= '<div><b data-u="' . $k . '">00</b><span>' . $labels[$i] . '</span></div>';
				}
				$inner .= '</div><div class="ojl-btns">' . $btn('btn', 'btn_url') . '</div></div>';
				break;
			case 'form':
				$slug = $d['form'] ?? '';
				$form = $slug !== '' && function_exists('renderFormHtml') ? renderFormHtml($slug) : '';
				if ($form === '' && $preview) {
					$form = '<div class="ojl-empty">' . ($slug === '' ? 'اختر نموذجاً من باني النماذج' : 'النموذج غير موجود أو معطّل') . '</div>';
				}
				$inner = '<div class="ojl-in ojl-narrow">' . $head(false) . ($t('text') !== '' ? '<div class="ojl-prose ojl-center">' . landingParagraphs($t('text')) . '</div>' : '') . '<div class="ojl-formbox">' . $form . '</div></div>';
				break;
			case 'video':
				$vid = function_exists('youtubeVideoId') ? youtubeVideoId($d['url'] ?? '') : '';
				$inner = '<div class="ojl-in ojl-narrow">' . $head(false) . ($t('text') !== '' ? '<div class="ojl-prose ojl-center">' . landingParagraphs($t('text')) . '</div>' : '')
					. ($vid ? '<div class="ojl-video"><iframe src="https://www.youtube-nocookie.com/embed/' . $h($vid) . '" title="' . $h($t('title') ?: 'YouTube') . '" loading="lazy" allow="accelerometer; encrypted-media; picture-in-picture" allowfullscreen></iframe></div>' : ($preview ? '<div class="ojl-empty">ضع رابط فيديو يوتيوب</div>' : '')) . '</div>';
				break;
			case 'text':
				$inner = '<div class="ojl-in ojl-narrow">' . ($t('title') !== '' ? '<h2 class="ojl-h2">' . $h($t('title')) . '</h2>' : '') . '<div class="ojl-prose">' . landingParagraphs($t('body')) . '</div></div>';
				break;
			case 'cta':
				$inner = '<div class="ojl-in"><div class="ojl-cta-box"><div>' . ($t('title') !== '' ? '<h2>' . $h($t('title')) . '</h2>' : '') . ($t('text') !== '' ? '<p>' . nl2br($h($t('text'))) . '</p>' : '') . '</div>' . $btn('btn', 'btn_url', 'ojl-btn is-light') . '</div></div>';
				break;
			case 'html':
				$inner = '<div class="ojl-in">' . ($preview ? '<div class="ojl-empty">' . (trim($d['code'] ?? '') === '' ? 'كود HTML فارغ' : 'كود HTML مخصص — يظهر في الصفحة المنشورة') . '</div>' : (string) ($d['code'] ?? '')) . '</div>';
				break;
		}
		$o .= '<section' . $attr . '>' . $inner . '</section>';
	}
	return $o;
}

function landingIsInternal($url)
{
	global $site;
	return strpos($url, (string) ($site['site_url'] ?? '')) === 0;
}

/** متغيّرات CSS للصفحة (اللون + الوضع) */
function landingStyleVars($page, $embedded = false)
{
	$s = $page['settings'];
	$color = $s['color'];
	// داخل القالب: يُترك لون القالب (--primary) ما لم تحدد الصفحة لوناً
	if ($color === '' && !$embedded) {
		$og = function_exists('ogThemeConfig') ? ogThemeConfig() : [];
		$brand = $og['colors']['brand'] ?? '';
		$color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $brand) ? $brand : '';
	}
	return $color !== '' ? '--ojl-color:' . $color . ';' : '';
}

/** المستند الكامل للوضع المستقل (بدون هيدر وفوتر القالب) */
function landingStandaloneDocument($page, $lang, $body, $opts = [])
{
	global $site;
	$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
	$s = $page['settings'];
	$siteUrl = (string) ($site['site_url'] ?? '');
	$title = formPick($s['seo_title'], $s['seo_title_en'], $lang) ?: formPick($page['title'], $page['title_en'], $lang);
	$desc = formPick($s['seo_desc'], $s['seo_desc_en'], $lang);
	$url = landingPageUrl($page);
	$og = $s['og_image'];
	if ($og === '') {
		foreach ($page['sections'] as $sec) {
			if (!empty($sec['data']['image'])) { $og = $sec['data']['image']; break; }
		}
	}
	$siteName = formPick($site['name'] ?? '', $site['name_en'] ?? '', $lang);
	$ogCfg = function_exists('ogThemeConfig') ? ogThemeConfig() : [];
	$fontCss = (string) ($ogCfg['fonts']['css'] ?? '');
	$font = (string) ($ogCfg['fonts']['body'] ?? '');
	$display = (string) ($ogCfg['fonts']['display'] ?? '');
	if ($fontCss === '' || $font === '' || $font === 'sans-serif') {
		$fontCss = 'https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;700&family=Readex+Pro:wght@500;700&display=swap';
		$font = 'IBM Plex Sans Arabic';
		$display = 'Readex Pro';
	}
	$v = @filemtime(getpath() . 'css/ojuba-landing.css') ?: 1;
	$vj = @filemtime(getpath() . 'js/ojuba-landing.js') ?: 1;
	$logoFile = $s['mode'] === 'dark' ? ($site['logo'] ?? '') : (($site['logo_color'] ?? '') ?: ($site['logo'] ?? ''));
	$logo = $logoFile !== '' && is_file(getpath() . 'files/images/' . $logoFile) ? $siteUrl . 'files/images/' . $logoFile : '';
	$fav = is_file(getpath() . 'files/images/favicon.ico') ? $siteUrl . 'files/images/favicon.ico' : '';
	$brand = $s['show_brand'] ? '<header class="ojl-top"><div class="ojl-in"><a class="ojl-brand" href="' . $h($siteUrl) . '">' . ($logo !== '' ? '<img src="' . $h($logo) . '" alt="' . $h($siteName) . '">' : '<b>' . $h($siteName) . '</b>') . '</a>'
		. (formPick($s['sticky'], $s['sticky_en'], $lang) !== '' ? '<a class="ojl-btn is-sm" href="' . $h($s['sticky_url'] ?: '#') . '">' . $h(formPick($s['sticky'], $s['sticky_en'], $lang)) . '</a>' : '') . '</div></header>' : '';
	$foot = $s['show_brand'] ? '<footer class="ojl-foot"><div class="ojl-in">© ' . date('Y') . ' ' . $h($siteName) . '</div></footer>' : '';
	$sticky = formPick($s['sticky'], $s['sticky_en'], $lang) !== '' ? '<a class="ojl-sticky" href="' . $h($s['sticky_url'] ?: '#') . '">' . $h(formPick($s['sticky'], $s['sticky_en'], $lang)) . '</a>' : '';
	$ga = '';
	return '<!doctype html><html lang="' . $lang . '" dir="' . ($lang === 'en' ? 'ltr' : 'rtl') . '" class="ojl-doc' . ($s['mode'] === 'dark' ? ' ojl-dark' : '') . '"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<title>' . $h($title) . '</title>'
		. ($desc !== '' ? '<meta name="description" content="' . $h($desc) . '">' : '')
		. ($s['noindex'] || !empty($opts['preview']) ? '<meta name="robots" content="noindex">' : '<link rel="canonical" href="' . $h($url) . '">')
		. '<meta property="og:type" content="website"><meta property="og:title" content="' . $h($title) . '"><meta property="og:url" content="' . $h($url) . '">'
		. ($desc !== '' ? '<meta property="og:description" content="' . $h($desc) . '">' : '')
		. ($og !== '' ? '<meta property="og:image" content="' . $h($og) . '"><meta name="twitter:card" content="summary_large_image">' : '')
		. ($fav !== '' ? '<link rel="icon" href="' . $h($fav) . '">' : '')
		. '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="' . $h($fontCss) . '">'
		. '<link rel="stylesheet" href="' . $h($siteUrl) . 'css/ojuba-landing.css?v=' . $v . '">'
		. '<style>:root{' . landingStyleVars($page) . '--ojl-font:"' . $h($font) . '",system-ui,sans-serif;--ojl-display:"' . $h($display ?: $font) . '",system-ui,sans-serif}</style>'
		. $ga . '</head><body class="ojl-body">' . $brand . '<main class="ojl is-standalone" id="main">' . $body . '</main>' . $foot . $sticky
		. '<script src="' . $h($siteUrl) . 'js/ojuba-landing.js?v=' . $vj . '"></script></body></html>';
}

/** يسجّل زيارة (مرة لكل زائر/صفحة كل 12 ساعة، بدون الزواحف) */
function landingTrackView($page)
{
	$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
	if ($ua === '' || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|curl|wget|headless/i', $ua)) {
		return;
	}
	$ck = 'ojl_v' . (int) $page['id'];
	if (!empty($_COOKIE[$ck])) {
		return;
	}
	if (!headers_sent()) {
		setcookie($ck, '1', ['expires' => time() + 43200, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true]);
	}
	global $con;
	try {
		$con->prepare('UPDATE landing_pages SET views = views + 1 WHERE id = ?')->execute([(int) $page['id']]);
		$con->prepare('INSERT INTO landing_views (page_id, day, views) VALUES (?, CURDATE(), 1) ON DUPLICATE KEY UPDATE views = views + 1')->execute([(int) $page['id']]);
	} catch (\Throwable $e) {
	}
}

/** إحصائيات صفحة: زيارات/تحويلات آخر 30 يوماً والإجمالي */
function landingStats($page)
{
	global $con;
	$r = ['views30' => 0, 'conv30' => 0, 'conv' => 0, 'rate' => null, 'days' => []];
	try {
		$st = $con->prepare('SELECT day, views FROM landing_views WHERE page_id = ? AND day >= (CURDATE() - INTERVAL 29 DAY)');
		$st->execute([(int) $page['id']]);
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
			$r['days'][$x['day']] = (int) $x['views'];
			$r['views30'] += (int) $x['views'];
		}
		if (function_exists('formsTableExists') && formsTableExists()) {
			$like = '%/lp/' . $page['slug'] . '%';
			$likeEnc = '%/lp/' . rawurlencode($page['slug']) . '%';
			$st = $con->prepare('SELECT COUNT(*) FROM form_entries WHERE (page_url LIKE ? OR page_url LIKE ?)');
			$st->execute([$like, $likeEnc]);
			$r['conv'] = (int) $st->fetchColumn();
			$st = $con->prepare('SELECT COUNT(*) FROM form_entries WHERE (page_url LIKE ? OR page_url LIKE ?) AND date >= (NOW() - INTERVAL 30 DAY)');
			$st->execute([$like, $likeEnc]);
			$r['conv30'] = (int) $st->fetchColumn();
		}
		if ($r['views30'] > 0) {
			$r['rate'] = round($r['conv30'] / $r['views30'] * 100, 1);
		}
	} catch (\Throwable $e) {
	}
	return $r;
}

/* =====================================================================
   صفحة الهبوط كصفحة رئيسية للموقع (settings.home_landing_id)
   ===================================================================== */
function landingHomeId()
{
	global $site;
	return (int) ($site['home_landing_id'] ?? 0);
}

/** صفحة الهبوط المعيّنة رئيسية (منشورة فقط)، أو null */
function landingHomePage()
{
	$id = landingHomeId();
	if (!$id || !moduleEnabled('landing') || !landingTableExists()) {
		return null;
	}
	global $rows, $countrows;
	dbSelect('landing_pages', '*', "WHERE id = ? AND status = 'active' LIMIT 1", [$id]);
	return $countrows == 1 ? landingDecodeRow($rows[0]) : null;
}

/** الرابط الأساسي للصفحة: جذر الموقع إن كانت هي الرئيسية، وإلا lp/slug */
function landingPageUrl($page)
{
	global $site;
	$root = (string) ($site['site_url'] ?? '');
	return (!empty($page['id']) && (int) $page['id'] === landingHomeId()) ? $root : $root . 'lp/' . (preg_match('/[^\x21-\x7e]/', (string) $page['slug']) ? rawurlencode($page['slug']) : $page['slug']);
}

/** يعرض صفحة الهبوط للزائر (مستقلة أو داخل القالب) — يُستدعى من landing.php و home.php */
function landingServe($page)
{
	global $site;
	landingTrackView($page);
	$lng = formsLang();
	$body = landingRenderSections($page, $lng);
	$s = $page['settings'];
	if ($s['standalone']) {
		echo pluginsInjectHtml(landingStandaloneDocument($page, $lng, $body));
		return;
	}
	$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
	$v = @filemtime(getpath() . 'css/ojuba-landing.css') ?: 1;
	$vj = @filemtime(getpath() . 'js/ojuba-landing.js') ?: 1;
	$html = '<link rel="stylesheet" href="' . $h($site['site_url']) . 'css/ojuba-landing.css?v=' . $v . '">'
		. '<div class="ojl is-embedded" style="' . $h(landingStyleVars($page, true)) . '">' . $body . '</div>'
		. '<script src="' . $h($site['site_url']) . 'js/ojuba-landing.js?v=' . $vj . '"></script>';
	$isHome = (int) $page['id'] === landingHomeId();
	$title = formPick($s['seo_title'], $s['seo_title_en'], $lng) ?: formPick($page['title'], $page['title_en'], $lng);
	$desc = formPick($s['seo_desc'], $s['seo_desc_en'], $lng);
	$vars = ['page_type' => 'website'];
	if (!$isHome) {
		$vars['page_title'] = $title;
		$vars['og_url'] = 'lp/' . $page['slug'];
	}
	if ($desc !== '') $vars['subPageDescription'] = $desc;
	if ($s['og_image'] !== '') $vars['basicIMG'] = $s['og_image'];
	$out = function_exists('safeRenderLanding') ? safeRenderLanding($html, $vars) : null;
	echo $out !== null ? $out : pluginsInjectHtml(landingStandaloneDocument($page, $lng, $body));
}
