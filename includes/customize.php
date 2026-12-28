<?php
defined('OJUBA_BOOT') || exit;
/**
 * محرّر الألوان والخطوط للقوالب (Theme Customizer).
 *
 * أي قالب يعلن مفتاح "customize" في theme.json يظهر له محرّر في لوحة التحكم (المظهر ▸ تخصيص القالب):
 *
 * "customize": {
 *   "dark_selector": "html.dark",            // اختياري: محدِّد الوضع الليلي إن كان القالب يدعمه
 *   "controls": [
 *     {"key": "accent", "type": "color", "label": "اللون الرئيسي", "label_en": "Accent",
 *      "vars": ["--accent"], "default": "#7c5cff", "dark_default": "#a996ff"},
 *     {"key": "accent_soft", "type": "derived", "from": "accent", "mix": 14, "vars": ["--accent-soft"]},
 *     {"key": "font_head", "type": "font", "label": "خط العناوين", "vars": ["--f-head"], "default": "Readex Pro"},
 *     {"key": "radius", "type": "range", "label": "استدارة الزوايا", "vars": ["--radius"], "min": 0, "max": 32, "unit": "px", "default": 18}
 *   ]
 * }
 *
 * القيم تُحفظ في settings.theme_custom_{slug} (JSON) وتُحقن كـ <style id="ojCustomize"> قبل </head>
 * في كل صفحة تمر عبر safeRender()/safeRenderLanding() — بلا أي تعديل على ملفات Twig.
 * القيمة المطابقة للافتراضي لا تُكتب، فالقالب بلا تخصيص يبقى كما هو تماماً.
 */

/** قائمة الخطوط العربية المتاحة في المحرّر (Google Fonts) مع الأوزان المتوفرة فعلاً لكل خط. */
function customizeFontList()
{
	return [
		'IBM Plex Sans Arabic' => ['weights' => '300;400;500;600;700', 'fallback' => 'system-ui, sans-serif'],
		'Tajawal' => ['weights' => '300;400;500;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Cairo' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Almarai' => ['weights' => '300;400;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Readex Pro' => ['weights' => '300;400;500;600;700', 'fallback' => 'system-ui, sans-serif'],
		'Alexandria' => ['weights' => '300;400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Noto Kufi Arabic' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Noto Sans Arabic' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Noto Naskh Arabic' => ['weights' => '400;500;600;700', 'fallback' => 'serif'],
		'Vazirmatn' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Changa' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Baloo Bhaijaan 2' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Rubik' => ['weights' => '400;500;600;700;800', 'fallback' => 'system-ui, sans-serif'],
		'Mada' => ['weights' => '400;500;700', 'fallback' => 'system-ui, sans-serif'],
		'Harmattan' => ['weights' => '400;500;600;700', 'fallback' => 'sans-serif'],
		'Reem Kufi' => ['weights' => '400;500;600;700', 'fallback' => 'system-ui, sans-serif'],
		'El Messiri' => ['weights' => '400;500;600;700', 'fallback' => 'serif'],
		'Amiri' => ['weights' => '400;700', 'fallback' => 'serif'],
		'Markazi Text' => ['weights' => '400;500;600;700', 'fallback' => 'serif'],
		'Scheherazade New' => ['weights' => '400;500;600;700', 'fallback' => 'serif'],
		'Aref Ruqaa' => ['weights' => '400;700', 'fallback' => 'serif'],
		'Lalezar' => ['weights' => '400', 'fallback' => 'system-ui, sans-serif'],
	];
}

/** مواصفات التخصيص للقالب (null إن لم يعلن "customize"). */
function themeCustomizeSpec($slug)
{
	static $cache = [];
	$slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $slug);
	if ($slug === '') return null;
	if (array_key_exists($slug, $cache)) return $cache[$slug];
	$file = getpath() . 'templates/' . $slug . '/theme.json';
	$spec = null;
	if (is_file($file)) {
		$json = json_decode((string) @file_get_contents($file), true);
		if (is_array($json) && !empty($json['customize']['controls']) && is_array($json['customize']['controls'])) {
			$controls = [];
			foreach ($json['customize']['controls'] as $c) {
				if (!is_array($c) || empty($c['key']) || empty($c['type']) || empty($c['vars'])) continue;
				$c['key'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $c['key']));
				if ($c['key'] === '' || !in_array($c['type'], ['color', 'derived', 'font', 'range'], true)) continue;
				$c['vars'] = array_values(array_filter((array) $c['vars'], function ($v) {
					return is_string($v) && preg_match('/^--[a-zA-Z0-9_-]+$/', $v);
				}));
				if (!$c['vars']) continue;
				$controls[$c['key']] = $c;
			}
			$dark = (string) ($json['customize']['dark_selector'] ?? '');
			if ($dark !== '' && !preg_match('/^[a-zA-Z0-9_\-\.#\[\]="\' :]+$/', $dark)) $dark = '';
			$spec = $controls ? ['controls' => $controls, 'dark_selector' => $dark] : null;
		}
	}
	return $cache[$slug] = $spec;
}

function customizeSettingName($slug)
{
	return 'theme_custom_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $slug);
}

/** القيم المحفوظة للقالب (مصفوفة: key => قيمة، key__dark => قيمة الوضع الليلي، custom_css). */
function customizeValues($slug)
{
	global $site;
	$raw = $site[customizeSettingName($slug)] ?? '';
	$v = $raw !== '' ? json_decode((string) $raw, true) : [];
	return is_array($v) ? $v : [];
}

function customizeHex($v)
{
	$v = strtolower(trim((string) $v));
	if (preg_match('/^#([0-9a-f]{3})$/', $v, $m)) {
		$v = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : '';
}

/** تنظيف ما يُرسل من المحرّر قبل الحفظ (لا يُحفظ إلا ما يطابق المواصفات). */
function customizeSanitize(array $spec, array $input)
{
	$out = [];
	$fonts = customizeFontList();
	foreach ($spec['controls'] as $key => $c) {
		if ($c['type'] === 'color') {
			$val = customizeHex($input[$key] ?? '');
			if ($val !== '' && $val !== customizeHex($c['default'] ?? '')) $out[$key] = $val;
			if ($spec['dark_selector'] !== '' && isset($c['dark_default'])) {
				$dv = customizeHex($input[$key . '__dark'] ?? '');
				if ($dv !== '' && $dv !== customizeHex($c['dark_default'])) $out[$key . '__dark'] = $dv;
			}
		} elseif ($c['type'] === 'font') {
			$val = (string) ($input[$key] ?? '');
			if (isset($fonts[$val]) && $val !== ($c['default'] ?? '')) $out[$key] = $val;
		} elseif ($c['type'] === 'range') {
			if (!isset($input[$key]) || $input[$key] === '' || !is_numeric($input[$key])) continue;
			$n = max((float) ($c['min'] ?? 0), min((float) ($c['max'] ?? 100), (float) $input[$key]));
			if ($n != (float) ($c['default'] ?? -99999)) $out[$key] = $n;
		}
	}
	$css = (string) ($input['custom_css'] ?? '');
	// CSS إضافي: يُمنع إغلاق وسم style أو فتح وسم HTML من داخله
	$css = str_ireplace(['</style', '<script', '<!--'], '', $css);
	$css = mb_substr(trim($css), 0, 20000);
	if ($css !== '') $out['custom_css'] = $css;
	return $out;
}

/** يبني CSS التخصيص فقط (بدون وسوم)، ومعه قائمة الخطوط غير الافتراضية المطلوب تحميلها. */
function customizeBuild($slug, ?array $values = null)
{
	$spec = themeCustomizeSpec($slug);
	if (!$spec) return ['css' => '', 'fonts' => []];
	$values = $values ?? customizeValues($slug);
	if (!$values) return ['css' => '', 'fonts' => []];
	$fontList = customizeFontList();
	$light = [];   // ألوان: على :root فقط حتى لا تغلب ألوان الوضع الليلي للقالب
	$global = [];  // خطوط ومقاسات: :root,html[lang] لتغلب أي تخصيص للقالب حسب اللغة
	$dark = [];
	$fonts = [];
	foreach ($spec['controls'] as $key => $c) {
		if ($c['type'] === 'color' && !empty($values[$key])) {
			foreach ($c['vars'] as $var) $light[] = $var . ':' . $values[$key];
		}
		if ($c['type'] === 'color' && !empty($values[$key . '__dark']) && $spec['dark_selector'] !== '') {
			foreach ($c['vars'] as $var) $dark[] = $var . ':' . $values[$key . '__dark'];
		}
		if ($c['type'] === 'derived' && !empty($c['from'])) {
			$mix = max(1, min(100, (int) ($c['mix'] ?? 14)));
			$mode = !empty($c['transparent']) || !isset($c['base']) ? 'transparent' : (string) $c['base'];
			if (!preg_match('/^(transparent|#[0-9a-fA-F]{3,8}|var\(--[a-zA-Z0-9_-]+\))$/', $mode)) $mode = 'transparent';
			if (!empty($values[$c['from']])) {
				foreach ($c['vars'] as $var) $light[] = $var . ':color-mix(in srgb,' . $values[$c['from']] . ' ' . $mix . '%,' . $mode . ')';
			}
			if (!empty($values[$c['from'] . '__dark']) && $spec['dark_selector'] !== '') {
				foreach ($c['vars'] as $var) $dark[] = $var . ':color-mix(in srgb,' . $values[$c['from'] . '__dark'] . ' ' . $mix . '%,' . $mode . ')';
			}
		}
		if ($c['type'] === 'font' && !empty($values[$key]) && isset($fontList[$values[$key]])) {
			$f = $values[$key];
			$fonts[$f] = $fontList[$f]['weights'];
			foreach ($c['vars'] as $var) $global[] = $var . ':"' . $f . '",' . $fontList[$f]['fallback'];
		}
		if ($c['type'] === 'range' && isset($values[$key]) && is_numeric($values[$key])) {
			$unit = preg_match('/^(px|rem|em|%)$/', (string) ($c['unit'] ?? 'px')) ? $c['unit'] : 'px';
			foreach ($c['vars'] as $var) $global[] = $var . ':' . ((float) $values[$key]) . $unit;
		}
	}
	$css = '';
	if ($light) $css .= ':root{' . implode(';', $light) . '}';
	if ($global) $css .= ':root,html[lang]{' . implode(';', $global) . '}';
	if ($dark) $css .= $spec['dark_selector'] . '{' . implode(';', $dark) . '}';
	if (!empty($values['custom_css'])) $css .= "\n" . $values['custom_css'];
	return ['css' => $css, 'fonts' => $fonts];
}

/** وسوم <link>/<style> الجاهزة للحقن قبل </head>. */
function customizeHeadHtml($slug, ?array $values = null)
{
	$b = customizeBuild($slug, $values);
	if ($b['css'] === '') return '';
	$html = '';
	if ($b['fonts']) {
		$fam = [];
		foreach ($b['fonts'] as $f => $w) $fam[] = 'family=' . str_replace(' ', '+', $f) . ':wght@' . $w;
		$html .= '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
			. '<link rel="stylesheet" id="ojCustomizeFonts" href="https://fonts.googleapis.com/css2?' . htmlspecialchars(implode('&', $fam), ENT_QUOTES, 'UTF-8') . '&display=swap">';
	}
	return $html . '<style id="ojCustomize">' . $b['css'] . '</style>';
}

/** يُستدعى من twigload.php: يحقن تخصيص القالب النشط في الصفحة (قبل </head> حتى يغلب ملفات القالب). */
function maybeInjectCustomize($html)
{
	global $site;
	if (!is_string($html) || stripos($html, '</head>') === false || strpos($html, 'id="ojCustomize"') !== false) {
		return $html;
	}
	$head = customizeHeadHtml($site['theme'] ?? '');
	if ($head === '') return $html;
	return preg_replace('/<\/head>/i', str_replace(['\\', '$'], ['\\\\', '\\$'], $head) . '</head>', $html, 1);
}
