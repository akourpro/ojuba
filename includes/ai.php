<?php
defined('OJUBA_BOOT') || exit;
/**
 * ترجمة المحتوى بالذكاء الاصطناعي (لوحة التحكم): Google Gemini / OpenAI / Anthropic Claude / DeepSeek.
 * صاحب الموقع يضع مفتاح API الخاص به في الإعدادات (settings.ai_provider / ai_api_key / ai_model).
 * لا يُرسل أي شيء إلا عند ضغط زر الترجمة، ويُرسل النص المطلوب ترجمته فقط إلى المزوّد المختار.
 */

function aiProviders()
{
	return [
		'gemini' => ['label' => 'Google Gemini', 'model' => 'gemini-2.5-flash', 'keys_url' => 'https://aistudio.google.com/app/apikey'],
		'openai' => ['label' => 'OpenAI (ChatGPT)', 'model' => 'gpt-4o-mini', 'keys_url' => 'https://platform.openai.com/api-keys'],
		'anthropic' => ['label' => 'Anthropic Claude', 'model' => 'claude-haiku-5-5', 'keys_url' => 'https://console.anthropic.com/settings/keys'],
		'deepseek' => ['label' => 'DeepSeek', 'model' => 'deepseek-chat', 'keys_url' => 'https://platform.deepseek.com/api_keys'],
	];
}

function aiConfig()
{
	global $site;
	$p = (string) ($site['ai_provider'] ?? '');
	$list = aiProviders();
	if (!isset($list[$p])) return null;
	$key = trim((string) ($site['ai_api_key'] ?? ''));
	if ($key === '') return null;
	$model = trim((string) ($site['ai_model'] ?? ''));
	if ($model === '' || !preg_match('/^[a-zA-Z0-9._:\/-]{2,80}$/', $model)) $model = $list[$p]['model'];
	return ['provider' => $p, 'key' => $key, 'model' => $model];
}

function aiEnabled()
{
	return aiConfig() !== null;
}

/** طلب HTTPS بصيغة JSON. يُعيد [code, decoded|null, raw]. */
function aiHttpJson($url, array $headers, array $body, $timeout = 90)
{
	$payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$headers[] = 'Content-Type: application/json';
	if (function_exists('curl_init')) {
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $payload,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => $timeout,
			CURLOPT_CONNECTTIMEOUT => 15,
		]);
		$raw = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$err = curl_error($ch);
		curl_close($ch);
		if ($raw === false) return [0, null, $err];
	} else {
		$ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $payload, 'timeout' => $timeout, 'ignore_errors' => true]]);
		$raw = @file_get_contents($url, false, $ctx);
		$code = 0;
		foreach ($http_response_header ?? [] as $h) {
			if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int) $m[1];
		}
		if ($raw === false) return [0, null, 'connection failed'];
	}
	return [$code, json_decode((string) $raw, true), (string) $raw];
}

/** يرسل تعليمات + نصاً للمزوّد ويُعيد ['ok'=>bool, 'text'=>..., 'error'=>...]. */
function aiComplete($system, $user, $maxTokens = 8000)
{
	$cfg = aiConfig();
	if (!$cfg) return ['ok' => false, 'error' => 'لم يُضبط مزوّد الذكاء الاصطناعي ومفتاحه في الإعدادات'];
	$p = $cfg['provider'];
	if ($p === 'openai' || $p === 'deepseek') {
		$url = $p === 'openai' ? 'https://api.openai.com/v1/chat/completions' : 'https://api.deepseek.com/chat/completions';
		[$code, $j, $raw] = aiHttpJson($url, ['Authorization: Bearer ' . $cfg['key']], [
			'model' => $cfg['model'],
			'temperature' => 0.2,
			'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
		]);
		$text = $j['choices'][0]['message']['content'] ?? null;
		$err = $j['error']['message'] ?? null;
	} elseif ($p === 'anthropic') {
		[$code, $j, $raw] = aiHttpJson('https://api.anthropic.com/v1/messages', ['x-api-key: ' . $cfg['key'], 'anthropic-version: 2023-06-01'], [
			'model' => $cfg['model'],
			'max_tokens' => $maxTokens,
			'system' => $system,
			'messages' => [['role' => 'user', 'content' => $user]],
		]);
		$text = null;
		foreach ((array) ($j['content'] ?? []) as $blk) {
			if (($blk['type'] ?? '') === 'text') $text = ($text ?? '') . $blk['text'];
		}
		$err = $j['error']['message'] ?? null;
	} else { // gemini
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($cfg['model']) . ':generateContent';
		[$code, $j, $raw] = aiHttpJson($url, ['x-goog-api-key: ' . $cfg['key']], [
			'systemInstruction' => ['parts' => [['text' => $system]]],
			'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
			'generationConfig' => ['temperature' => 0.2],
		]);
		$text = null;
		foreach ((array) ($j['candidates'][0]['content']['parts'] ?? []) as $part) {
			if (isset($part['text'])) $text = ($text ?? '') . $part['text'];
		}
		$err = $j['error']['message'] ?? null;
	}
	if ($code >= 200 && $code < 300 && is_string($text) && trim($text) !== '') {
		return ['ok' => true, 'text' => $text];
	}
	if ($code === 0) return ['ok' => false, 'error' => 'تعذّر الاتصال بخدمة الذكاء الاصطناعي: ' . mb_substr((string) $raw, 0, 160)];
	if ($code === 401 || $code === 403) return ['ok' => false, 'error' => 'مفتاح API غير صحيح أو لا يملك صلاحية لهذا النموذج'];
	if ($code === 429) return ['ok' => false, 'error' => 'تجاوزت حدّ الاستخدام لدى المزوّد، حاول بعد قليل'];
	return ['ok' => false, 'error' => 'ردّ المزوّد بخطأ (' . $code . ')' . ($err ? ': ' . mb_substr((string) $err, 0, 200) : '')];
}

/** ترجمة نص أو HTML بين العربية والإنجليزية مع الحفاظ على الوسوم. */
function aiTranslate($text, $from = 'ar', $to = 'en', $isHtml = false)
{
	$names = ['ar' => 'Arabic', 'en' => 'English'];
	if (!isset($names[$from], $names[$to]) || $from === $to) return ['ok' => false, 'error' => 'اتجاه ترجمة غير صالح'];
	$text = (string) $text;
	if (trim(strip_tags($text)) === '') return ['ok' => false, 'error' => 'لا يوجد نص لترجمته'];
	if (mb_strlen($text) > 60000) return ['ok' => false, 'error' => 'النص طويل جداً للترجمة دفعة واحدة'];
	global $site;
	$siteName = trim(strip_tags((string) ($site['name'] ?? '')));
	$system = 'You are a professional translator for a website content management system. Translate the user content from '
		. $names[$from] . ' to ' . $names[$to] . '. Use a natural, fluent, professional tone suitable for a public website. '
		. ($isHtml
			? 'The content is HTML: keep every tag, attribute, URL, image, class and the structure exactly as is, and translate only the human-readable text (including alt and title attributes). '
			: 'The content is plain text: keep line breaks. ')
		. 'Keep brand names, product names, numbers, emails and URLs unchanged' . ($siteName !== '' ? ' (the site name is "' . $siteName . '")' : '') . '. '
		. 'Return ONLY the translated content, with no explanations, no quotes and no code fences.';
	$r = aiComplete($system, $text);
	if (!$r['ok']) return $r;
	$out = trim($r['text']);
	$out = preg_replace('/^```[a-zA-Z]*\s*\n?|\n?```\s*$/', '', $out);
	return ['ok' => true, 'text' => trim($out)];
}
