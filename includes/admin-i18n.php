<?php

/**
 * لغة واجهة لوحة التحكم (عربي / English) — لكل حساب على حدة.
 *
 * لوحة التحكم مكتوبة بالعربية. عند اختيار English:
 *  - يُترجم ناتج الصفحة في الخادم (نصوص HTML + سمات placeholder/title/aria-label + نصوص السكربتات المضمّنة)
 *    من قاموس واحد: abma/assets/js/i18n-en.js (نفس الملف يحمّله المتصفح لترجمة ما يُبنى بالـJS والنوافذ).
 *  - المطابقة تامة فقط (لا تُستبدل كلمات داخل نص المستخدم): النص كاملاً، ثم كل مقطع عربي بين الفواصل
 *    والعلامات (« » " : ، أرقام...) إن طابق مفتاحاً كاملاً.
 *  - الاتجاه LTR وملفات CSS غير المعكوسة، و$lang بالإنجليزية (لـ ago() وغيرها).
 *
 * التخزين: كوكي oj_admin_lang + عمود admins.lang (يُستعاد عند الدخول من جهاز آخر).
 * إضافة نص جديد للوحة التحكم = أضف ترجمته في i18n-en.js (المفتاح = النص العربي كما يظهر، بعد قص المسافات).
 */

defined('OJUBA_BOOT') || exit;

function adminLangCookieName()
{
	return 'oj_admin_lang';
}

function adminLangEnsure()
{
	global $site, $con;
	if (!empty($site['admin_i18n_schema'])) return;
	try {
		$has = $con->query("SHOW COLUMNS FROM `admins` LIKE 'lang'")->fetch();
		if (!$has) $con->exec("ALTER TABLE `admins` ADD `lang` VARCHAR(5) NULL DEFAULT NULL");
		saveSetting('admin_i18n_schema', '1');
		$site['admin_i18n_schema'] = '1';
	} catch (Throwable $e) {
	}
}

/** لغة واجهة لوحة التحكم للطلب الحالي: ar | en */
function adminLang()
{
	static $l = null;
	if ($l !== null) return $l;
	$c = $_COOKIE[adminLangCookieName()] ?? '';
	$l = ($c === 'en') ? 'en' : 'ar';
	return $l;
}

function adminLangSetCookie($l)
{
	global $site;
	$path = '/';
	if (!empty($site['site_url'])) {
		$p = parse_url($site['site_url'], PHP_URL_PATH);
		if ($p) $path = rtrim($p, '/') . '/';
	}
	$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	setcookie(adminLangCookieName(), $l, ['expires' => time() + 31536000, 'path' => $path, 'secure' => $secure, 'httponly' => false, 'samesite' => 'Lax']);
	$_COOKIE[adminLangCookieName()] = $l;
}

/** بعد الدخول: إن اختار المستخدم لغة (كوكي) تُحفظ لحسابه، وإلا تُستعاد لغة الحساب المحفوظة. */
function adminLangFromAccount($adminId)
{
	global $con;
	adminLangEnsure();
	try {
		$c = $_COOKIE[adminLangCookieName()] ?? '';
		if ($c === 'en' || $c === 'ar') {
			$con->prepare("UPDATE `admins` SET `lang` = ? WHERE `id` = ?")->execute([$c, (int) $adminId]);
			return;
		}
		$st = $con->prepare("SELECT `lang` FROM `admins` WHERE `id` = ?");
		$st->execute([(int) $adminId]);
		$v = (string) $st->fetchColumn();
		if ($v === 'en' || $v === 'ar') adminLangSetCookie($v);
	} catch (Throwable $e) {
	}
}

if (function_exists('add_action')) {
	add_action('ojuba_admin_login', function ($adminId) {
		adminLangFromAccount($adminId);
	});
}

/** ?oj_lang=en|ar — يحفظ الاختيار ثم يعيد التوجيه لنفس الرابط بدون المعامل. */
function adminLangHandleSwitch($adminId = 0)
{
	global $con;
	if (!isset($_GET['oj_lang'])) return;
	$l = $_GET['oj_lang'] === 'en' ? 'en' : 'ar';
	adminLangSetCookie($l);
	if ($adminId) {
		adminLangEnsure();
		try {
			$con->prepare("UPDATE `admins` SET `lang` = ? WHERE `id` = ?")->execute([$l, (int) $adminId]);
		} catch (Throwable $e) {
		}
	}
	$uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
	$uri = preg_replace('/([?&])oj_lang=[^&]*(&|$)/', '$1', $uri);
	$uri = rtrim($uri, '?&');
	header('Location: ' . ($uri !== '' ? $uri : './'));
	exit;
}

/** رابط تبديل اللغة للصفحة الحالية. */
function adminLangSwitchUrl($to)
{
	$uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
	$uri = preg_replace('/([?&])oj_lang=[^&]*(&|$)/', '$1', $uri);
	$uri = rtrim($uri, '?&');
	return $uri . (strpos($uri, '?') === false ? '?' : '&') . 'oj_lang=' . $to;
}

/** ترجمات إضافية من الإضافات: add_filter('ojuba_admin_i18n', fn($t) => $t + ['نص عربي' => 'English']). */
function adminI18nExtra()
{
	static $x = null;
	if ($x !== null) return $x;
	$x = [];
	if (function_exists('apply_filters')) {
		$r = apply_filters('ojuba_admin_i18n', []);
		if (is_array($r)) {
			foreach ($r as $k => $v) {
				if (is_string($k) && is_string($v) && $v !== '') $x[$k] = $v;
			}
		}
	}
	// قاموس كل إضافة مثبّتة: plugins/{slug}/i18n/en.json + اسمها ووصفها من plugin.json (name_en/description_en)
	$pdir = dirname(__DIR__) . '/plugins/';
	foreach ((glob($pdir . '*', GLOB_ONLYDIR) ?: []) as $d) {
		$f = $d . '/i18n/en.json';
		if (is_file($f)) {
			$j = json_decode((string) file_get_contents($f), true);
			if (is_array($j)) {
				foreach ($j as $k => $v) {
					if (is_string($k) && is_string($v) && $v !== '' && !isset($x[$k])) $x[$k] = $v;
				}
			}
		}
		$m = is_file($d . '/plugin.json') ? json_decode((string) file_get_contents($d . '/plugin.json'), true) : null;
		if (is_array($m)) {
			foreach (['name', 'description'] as $fk) {
				if (!empty($m[$fk]) && !empty($m[$fk . '_en']) && is_string($m[$fk]) && is_string($m[$fk . '_en'])) $x[$m[$fk]] = $m[$fk . '_en'];
			}
		}
	}
	return $x;
}

/** القاموس (مفتاح عربي => إنجليزي) من نفس ملف المتصفح. */
function adminI18nDict()
{
	static $d = null;
	if ($d !== null) return $d;
	$d = [];
	$f = dirname(__DIR__) . '/abma/assets/js/i18n-en.js';
	if (!is_file($f)) return $d;
	$s = (string) file_get_contents($f);
	$a = strpos($s, '{');
	$b = strrpos($s, '}');
	if ($a === false || $b === false) return $d;
	$j = json_decode(substr($s, $a, $b - $a + 1), true);
	if (is_array($j)) {
		foreach ($j as $k => $v) {
			if (is_string($v) && $v !== '') $d[adminI18nNorm($k)] = $v;
		}
	}
	foreach (adminI18nExtra() as $k => $v) $d[adminI18nNorm($k)] = $v;
	return $d;
}

function adminI18nNorm($s)
{
	$s = preg_replace('/\s+/u', ' ', (string) $s);
	return trim($s);
}

/** ترجمة نص واحد (مطابقة تامة أو بالمقاطع). يُعيد النص كما هو إن لم يُعرف. */
function adminI18nText($text)
{
	if ($text === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $text)) return $text;
	$d = adminI18nDict();
	if (!$d) return $text;
	// المسافات المحيطة تبقى كما هي
	if (!preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m)) return $text;
	$core = adminI18nNorm($m[2]);
	if (isset($d[$core])) return $m[1] . $d[$core] . $m[3];
	// قص علامات الطرفين ثم المحاولة
	if (preg_match('/^([\s\-–—|·•:,،*]*)(.*?)([\s\-–—|·•:,،*]*)$/su', $core, $p) && $p[2] !== '' && isset($d[$p[2]])) {
		return $m[1] . $p[1] . $d[$p[2]] . $p[3] . $m[3];
	}
	// قالب بفراغات: «#» مكان أي نص بين «» و# مكان كل رقم (مثال: «تم حذف «#»» أو «تم تحديث #»)
	$vals = [];
	$GLOBALS['__ojI18nD'] = $d;
	$tk = preg_replace_callback('/«([^»]{1,80})»|\d+(?:[.,:]\d+)*/u', function ($mm) use (&$vals) {
		if (isset($mm[1]) && $mm[1] !== '') { $q = adminI18nNorm($mm[1]); $vals[] = $GLOBALS['__ojI18nD'][$q] ?? $mm[1]; return '«#»'; }
		$vals[] = $mm[0];
		return '#';
	}, $core);
	if ($vals && isset($d[$tk])) {
		$i = 0;
		return $m[1] . preg_replace_callback('/#/', function () use (&$i, $vals) { return $vals[$i++] ?? ''; }, $d[$tk]) . $m[3];
	}
	// أجزاء مفصولة بـ « — » تُترجم كل منها على حدة
	if (preg_match('/ [—·|] /u', $core)) {
		$segs = preg_split('/( [—·|] )/u', $core, -1, PREG_SPLIT_DELIM_CAPTURE);
		foreach ($segs as $i => $sg) {
			if ($i % 2 === 0) $segs[$i] = adminI18nText($sg);
		}
		return $m[1] . implode('', $segs) . $m[3];
	}
	// بالمقاطع: كل جزء عربي متصل (بين الفواصل والأرقام والعلامات) يُترجم فقط إن طابق مفتاحاً كاملاً
	$out = preg_replace_callback('/[\x{0621}-\x{064A}\x{064B}-\x{065F}\x{0640}\x{0670}-\x{06D3}][\x{0621}-\x{064A}\x{064B}-\x{065F}\x{0640}\x{0670}-\x{06D3}\s\/]*[\x{0621}-\x{064A}\x{064B}-\x{065F}\x{0640}\x{0670}-\x{06D3}]|[\x{0621}-\x{064A}\x{064B}-\x{065F}\x{0640}\x{0670}-\x{06D3}]/u', function ($r) use ($d) {
		$k = adminI18nNorm($r[0]);
		if (isset($d[$k])) return $d[$k];
		return $r[0];
	}, $core);
	return $m[1] . $out . $m[3];
}

function adminI18nHtmlText($raw)
{
	if (!preg_match('/[\x{0600}-\x{06FF}]/u', $raw)) return $raw;
	$plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$tr = adminI18nText($plain);
	if ($tr === $plain) return $raw;
	return htmlspecialchars($tr, ENT_NOQUOTES, 'UTF-8', false);
}

/** نصوص السكربت المضمّن: كل نص بين علامات تنصيص يحوي عربياً ويطابق مفتاحاً كاملاً. */
function adminI18nScript($js)
{
	$d = adminI18nDict();
	return preg_replace_callback('/(["\'`])((?:\\\\.|(?!\1)[^\\\\\n])*)\1/u', function ($m) use ($d) {
		if (!preg_match('/[\x{0600}-\x{06FF}]/u', $m[2]) || strpos($m[2], '${') !== false) return $m[0];
		$raw = str_replace(['\\' . $m[1], '\\n'], [$m[1], "\n"], $m[2]);
		$tr = adminI18nText($raw);
		if ($tr === $raw) return $m[0];
		$tr = str_replace(['\\', $m[1], "\n"], ['\\\\', '\\' . $m[1], '\\n'], $tr);
		if ($m[1] === '"' || $m[1] === "'") $tr = str_replace('</', '<\\/', $tr);
		return $m[1] . $tr . $m[1];
	}, $js);
}

function adminI18nTag($tag)
{
	if (!preg_match('/[\x{0600}-\x{06FF}]/u', $tag)) return $tag;
	$isBtn = preg_match('/^<(button|input)\b/i', $tag) && (stripos($tag, '<button') === 0 || preg_match('/\btype\s*=\s*["\']?(submit|button|reset)/i', $tag));
	$attrs = 'placeholder|title|aria-label|alt|data-bs-original-title|data-title|data-original-title|data-label|data-confirm|data-text' . ($isBtn ? '|value' : '');
	return preg_replace_callback('/(\s(?:' . $attrs . ')\s*=\s*)(["\'])(.*?)\2/isu', function ($m) {
		$plain = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$tr = adminI18nText($plain);
		if ($tr === $plain) return $m[0];
		return $m[1] . $m[2] . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8', false) . $m[2];
	}, $tag);
}

/** ترجمة صفحة HTML كاملة (للعرض بالإنجليزية). */
function adminI18nTranslateHtml($html)
{
	if ($html === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $html)) return $html;
	if (!adminI18nDict()) return $html;
	// لا تمسّ ردود JSON أو غير HTML
	$h = ltrim($html);
	if ($h !== '' && ($h[0] === '{' || $h[0] === '[')) return $html;
	$parts = preg_split('/(<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<textarea\b[^>]*>.*?<\/textarea>|<!--.*?-->|<[^>]+>)/isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
	if ($parts === false) return $html;
	$out = '';
	$skipNext = false; // نص عنصر يحمل data-oj-noi18n (مثل زر «العربية») يبقى كما هو
	foreach ($parts as $p) {
		if ($p === '') continue;
		if ($p[0] === '<') {
			if (stripos($p, '<script') === 0) {
				if (stripos($p, 'data-oj-noi18n') !== false) { $out .= $p; continue; }
				if (preg_match('/^<script\b[^>]*\btype\s*=\s*["\']?(application\/(ld\+)?json|text\/template)/i', $p)) { $out .= $p; continue; }
				$out .= preg_replace_callback('/^(<script\b[^>]*>)(.*)(<\/script>)$/isu', function ($m) {
					return $m[1] . adminI18nScript($m[2]) . $m[3];
				}, $p);
				continue;
			}
			if (stripos($p, '<style') === 0 || stripos($p, '<textarea') === 0 || strpos($p, '<!--') === 0) {
				if (stripos($p, '<textarea') === 0) {
					$out .= preg_replace_callback('/^<textarea\b[^>]*>/i', function ($m) { return adminI18nTag($m[0]); }, $p);
				} else {
					$out .= $p;
				}
				continue;
			}
			if (stripos($p, 'data-oj-noi18n') !== false) {
				$skipNext = true;
				$out .= $p;
				continue;
			}
			$skipNext = false;
			$out .= adminI18nTag($p);
			continue;
		}
		$out .= $skipNext ? $p : adminI18nHtmlText($p);
	}
	return $out;
}

/** تجهيز لغة لوحة التحكم للطلب (يُستدعى من abma/autoload.php وabma/auth/login.php). */
function adminI18nStart()
{
	global $lang;
	if (adminLang() !== 'en') return;
	// نصوص الدوال المشتركة (ago() وغيرها) بالإنجليزية
	$f = dirname(__DIR__) . '/includes/lang/en.php';
	if (is_file($f)) include $f;
	if (!headers_sent()) header('Content-Language: en');
	ob_start(function ($buf, $phase) {
		static $acc = '';
		$acc .= $buf;
		if (!($phase & PHP_OUTPUT_HANDLER_FINAL) && !($phase & PHP_OUTPUT_HANDLER_END)) return '';
		$all = $acc;
		$acc = '';
		foreach (headers_list() as $hd) {
			if (stripos($hd, 'content-type:') === 0 && stripos($hd, 'text/html') === false) return $all;
		}
		try {
			return adminI18nTranslateHtml($all);
		} catch (Throwable $e) {
			return $all;
		}
	});
}
