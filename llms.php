<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
/**
 * llms.php — يولّد ملف llms.txt ديناميكياً من قاعدة البيانات.
 *
 * يُقرأ عبر الرابط /llms.txt (انظر قاعدة إعادة الكتابة في .htaccess). الغرض منه
 * أن تجد نماذج الذكاء الاصطناعي خريطةً نصيّة موجزة للموقع: ما هو، وأين كل شيء
 * فيه — بدل أن تزحف على HTML كامل مليء بالتنسيق. المواصفة: https://llmstxt.org
 *
 * لماذا ديناميكي لا ملف نصّي ثابت: المحتوى (الصفحات، المقالات، الخدمات، الأعمال،
 * الباقات، الأسئلة) يتغيّر من لوحة التحكم، وأي ملف ثابت يتقادم بصمت. هذا الملف
 * يبني نفسه من نفس الجداول التي تبني الموقع، فلا يحتاج تحديثاً يدوياً أبداً.
 *
 * الجزء الوحيد الذي لا تعرفه قاعدة البيانات هو أقسام الصفحة الرئيسية، لأنها
 * مكتوبة يدوياً داخل home.twig وتختلف من قالب لآخر. لذلك يقرؤها هذا الملف — إن
 * وُجدت — من ملف اختياري داخل القالب النشط: templates/<القالب>/llms.json،
 * وهو قابل للتحرير من «تحرير القالب» بلوحة التحكم. وإن لم يوجد يُتخطّى بصمت.
 *
 * يُخرَج القسمان العربي والإنجليزي معاً في ملف واحد، ولا يعتمد على كوكي اللغة،
 * لأن النموذج يقرأ الملف مرّة واحدة وقد يُسأل بأي من اللغتين.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');

/** تنظيف نصّ قادم من المحرّر: فكّ الترميز المزدوج، إزالة الوسوم، ضغط المسافات، ثم قصّ. */
function llmsText($value, $max = 220)
{
    if ($value === null) {
        return '';
    }
    $text = function_exists('unescapeSafe') ? unescapeSafe((string) $value) : (string) $value;
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('#</(p|li|div|h[1-6]|td|tr)>|<br\s*/?>#i', ' ', $text); // حتى لا تلتصق الفقرات والبنود ببعضها
    $text = strip_tags($text);
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim($text);
    if ($max > 0 && mb_strlen($text, 'UTF-8') > $max) {
        $text = rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…';
    }
    // السطر الواحد في llms.txt لا يحتمل كسر سطر ولا قوساً مربعاً يكسر رابط ماركداون
    return str_replace(['[', ']'], ['(', ')'], $text);
}

/** يعيد العربي والإنجليزي مفصولَين بفاصلة إن اختلفا، وإلا يعيد المتوفّر منهما. */
function llmsPair($ar, $en)
{
    $ar = llmsText($ar, 0);
    $en = llmsText($en, 0);
    if ($ar !== '' && $en !== '' && $ar !== $en) {
        return $ar . ' / ' . $en;
    }
    return $ar !== '' ? $ar : $en;
}

/** تنظيف الـslug بنفس منطق sitemap.php حتى تتطابق الروابط حرفاً بحرف. */
function llmsSlug($slug)
{
    $slug = str_replace(' ', '-', (string) $slug);
    return preg_replace('/[^\p{Arabic}a-zA-Z0-9_-]+/u', '', $slug);
}

/** استعلام آمن: يعيد مصفوفة صفوف، أو مصفوفة فارغة إن كان الجدول غير موجود. */
function llmsRows($table, $selects, $where = null, $vars = null)
{
    global $rows, $countrows;
    try {
        dbSelect($table, $selects, $where, $vars);
        return ($countrows >= 1) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

$url  = rtrim($site['site_url'], '/') . '/';
$out  = [];

/* ── ملف القالب الاختياري ─────────────────────────────────────────────────── */
/* أقسام الصفحة الرئيسية وهوية المنتج مكتوبة داخل القالب لا في قاعدة البيانات،
   فتُقرأ من templates/<القالب>/llms.json إن وُجد. الملف كلّه اختياري. */

$themeDir = __DIR__ . '/templates/' . ($site['theme'] ?? 'default');
$llmsJson = $themeDir . '/llms.json';
$cfg = [];
if (is_readable($llmsJson)) {
    $decoded = json_decode((string) file_get_contents($llmsJson), true);
    if (is_array($decoded)) {
        $cfg = $decoded;
    }
}
$product = is_array($cfg['product'] ?? null) ? $cfg['product'] : [];

/* عناوين الأقسام قابلة للتخصيص من llms.json ← "labels": {"facts": {...}, "services": {...}, "portfolio": {...}}
   (مثال: قالب سيرة ذاتية يعرض وحدة «الخدمات» كخبرات عملية). */
function llmsLabel($cfg, $key, $defAr, $defEn)
{
    $l = $cfg['labels'][$key] ?? null;
    return is_array($l) ? llmsPair($l['ar'] ?? $defAr, $l['en'] ?? $defEn) : llmsPair($defAr, $defEn);
}

/* ── الترويسة ─────────────────────────────────────────────────────────────── */
/* العنوان H1 هو اسم المنتج مجرّداً لا اسم الموقع الكامل: اسم الموقع في الإعدادات
   مكتوب لمحركات البحث فهو جملة طويلة، وH1 هنا وظيفته تعريف الكيان للنموذج. */

$nameAr = llmsText($site['name'] ?? '', 0);
$nameEn = llmsText($site['name_en'] ?? '', 0);
$h1 = llmsText($product['h1'] ?? '', 0);
if ($h1 === '') {
    $h1 = ($nameEn !== '' ? $nameEn : $nameAr);
}
$out[] = '# ' . $h1;
$out[] = '';

$sumAr = llmsText($product['summary']['ar'] ?? ($site['description'] ?? ''), 0);
$sumEn = llmsText($product['summary']['en'] ?? ($site['description_en'] ?? ''), 0);
if ($sumAr !== '') {
    $out[] = '> ' . $sumAr;
}
if ($sumEn !== '' && $sumEn !== $sumAr) {
    $out[] = '> ' . $sumEn;
}
$out[] = '';

/* ── معلومات أساسية ───────────────────────────────────────────────────────── */

$facts = [];
$facts[] = '- الموقع / Website: ' . $url;
if (!empty($site['site_mail'])) {
    $facts[] = '- البريد / Email: ' . llmsText($site['site_mail'], 0);
}
if (!empty($site['site_phone'])) {
    $facts[] = '- الهاتف / Phone: ' . llmsText($site['site_phone'], 0);
}
$loc = llmsPair($site['location'] ?? '', $site['location_en'] ?? '');
if ($loc !== '') {
    $facts[] = '- العنوان / Location: ' . $loc;
}
if (($site['language_mode'] ?? 'both') === 'both') {
    $facts[] = '- اللغات / Languages: العربية هي الافتراضية، والإنجليزية بإضافة `?lang=en` إلى أي رابط. Arabic is the default; append `?lang=en` to any URL for English.';
}
$facts[] = '- تاريخ التوليد / Generated: ' . date('Y-m-d');

/* هوية المنتج: أول ما يحتاجه النموذج هو «ما هذا ومن يخدم»، قبل أي رابط.
   تُعرَّف في llms.json لأنها لا توجد في قاعدة البيانات. */
if (!empty($product['identity']) && is_array($product['identity'])) {
    foreach ($product['identity'] as $item) {
        $label = llmsPair($item['label']['ar'] ?? '', $item['label']['en'] ?? '');
        $value = llmsPair($item['value']['ar'] ?? ($item['value'] ?? ''), $item['value']['en'] ?? '');
        if ($label !== '' && $value !== '') {
            $facts[] = '- ' . $label . ': ' . $value;
        }
    }
}

$out[] = llmsLabel($cfg, 'facts', 'هوية المنتج ومعلومات أساسية', 'Product identity and key facts') . ':';
$out[] = '';
$out = array_merge($out, $facts);
$out[] = '';

/* ── أقسام يدوية من القالب النشط (اختياري) ────────────────────────────────── */

$extraTail = [];

if ($cfg) {
    {
        foreach (($cfg['sections'] ?? []) as $sec) {
            $title = llmsPair($sec['title']['ar'] ?? '', $sec['title']['en'] ?? '');
            if ($title === '') {
                continue;
            }
            $block = ['## ' . $title, ''];
            foreach (($sec['links'] ?? []) as $link) {
                $href  = (string) ($link['url'] ?? '');
                $label = llmsPair($link['label']['ar'] ?? '', $link['label']['en'] ?? '');
                $desc  = llmsPair($link['desc']['ar'] ?? '', $link['desc']['en'] ?? '');
                if ($href === '' || $label === '') {
                    continue;
                }
                // رابط نسبي أو مرساة → يُبنى على جذر الموقع
                if (!preg_match('#^https?://#i', $href)) {
                    $href = $url . ltrim($href, '/');
                }
                $block[] = '- [' . $label . '](' . $href . ')' . ($desc !== '' ? ': ' . $desc : '');
            }
            $block[] = '';
            // القسم المعلَّم tail يُؤخَّر إلى نهاية الملف (مثل قسم Optional)
            if (!empty($sec['tail'])) {
                $extraTail = array_merge($extraTail, $block);
            } else {
                $out = array_merge($out, $block);
            }
        }
    }
}

/* ── الصفحات ──────────────────────────────────────────────────────────────── */

if (moduleEnabled('pages')) {
    $pages = llmsRows('pages', 'slug, name, name_en, description, description_en', 'WHERE status = ? ORDER BY id ASC', ['active']);
    if ($pages) {
        $out[] = '## الصفحات / Pages';
        $out[] = '';
        foreach ($pages as $p) {
            $label = llmsPair($p['name'], $p['name_en']);
            $desc  = llmsText($p['description'] ?: $p['description_en'], 200);
            $out[] = '- [' . $label . '](' . routeUrl('page', llmsSlug($p['slug'])) . ')' . ($desc !== '' ? ': ' . $desc : '');
        }
        $out[] = '';
    }
}

/* ── الخدمات ──────────────────────────────────────────────────────────────── */

if (moduleEnabled('services')) {
    $svcOrder = (($cfg['services_order'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
    $services = llmsRows('services', 'slug, name, name_en, description, description_en, icon', 'WHERE status = ? ORDER BY id ' . $svcOrder, ['active']);
    if ($services) {
        $out[] = '## ' . llmsLabel($cfg, 'services', 'الخدمات', 'Services');
        $out[] = '';
        foreach ($services as $s) {
            $label = llmsPair($s['name'], $s['name_en']);
            $desc  = llmsText($s['description'] ?: $s['description_en'], 180);
            // حقل الأيقونة يُستخدم في بعض القوالب كفترة زمنية (مثل "2025 – 2026" أو "2015 – now") — يُعرض فقط إن احتوى سنة
            $when  = preg_match('/\d{4}/', (string) ($s['icon'] ?? '')) ? ' (' . str_ireplace('now', 'الآن / present', llmsText($s['icon'], 0)) . ')' : '';
            $out[] = '- [' . $label . '](' . routeUrl('service', llmsSlug($s['slug'])) . ')' . $when . ($desc !== '' ? ': ' . $desc : '');
        }
        $out[] = '';
    }
}

/* ── معرض الأعمال ─────────────────────────────────────────────────────────── */

if (moduleEnabled('portfolio')) {
    $works = llmsRows('portfolio', 'id, slug, name, name_en, description, description_en, url', 'WHERE status = ? ORDER BY id DESC', ['active']);
    if ($works) {
        $out[] = '## ' . llmsLabel($cfg, 'portfolio', 'معرض الأعمال', 'Portfolio');
        $out[] = '';
        foreach ($works as $w) {
            $label = llmsPair($w['name'], $w['name_en']);
            $ident = !empty($w['slug']) ? llmsSlug($w['slug']) : $w['id'];
            $desc  = llmsText($w['description'] ?: $w['description_en'], 160);
            $live  = (!empty($w['url']) && preg_match('#^https?://#i', $w['url'])) ? ' (' . llmsText($w['url'], 0) . ')' : '';
            $out[] = '- [' . $label . '](' . routeUrl('portfolio', $ident) . ')' . $live . ($desc !== '' ? ': ' . $desc : '');
        }
        $out[] = '';
    }
}

/* ── الباقات والأسعار ─────────────────────────────────────────────────────── */

if (moduleEnabled('pricing')) {
    $pricingEnabled = true;
    $ps = llmsRows('pricing_page_settings', 'enabled, description, description_en', 'LIMIT 1');
    if ($ps) {
        $pricingEnabled = (bool) $ps[0]['enabled'];
    }

    $plans = llmsRows(
        'pricing',
        'id, name, name_en, price, currency, period, period_en, features, features_en, is_featured',
        'WHERE status = ? ORDER BY ordering ASC, id ASC',
        ['active']
    );

    if ($plans) {
        $out[] = '## الباقات والأسعار / Pricing';
        $out[] = '';
        if ($ps && !empty($ps[0]['description'])) {
            $out[] = llmsPair($ps[0]['description'], $ps[0]['description_en'] ?? '');
            $out[] = '';
        }

        $pricingUrl = $pricingEnabled ? $url . 'pricing' : $url;

        foreach ($plans as $plan) {
            $label  = llmsPair($plan['name'], $plan['name_en']);
            $price  = trim(llmsText($plan['price'], 0) . ' ' . llmsText($plan['currency'] ?? '', 0));
            $period = llmsPair($plan['period'] ?? '', $plan['period_en'] ?? '');
            $head   = $label . ' — ' . $price . ($period !== '' ? ' (' . $period . ')' : '');
            if (!empty($plan['is_featured'])) {
                $head .= ' [الأكثر اختياراً / most popular]';
            }

            $featAr = array_filter(array_map('trim', explode("\n", (string) $plan['features'])));
            $featEn = array_filter(array_map('trim', explode("\n", (string) $plan['features_en'])));
            $feat   = [];
            foreach ($featAr as $f) {
                $feat[] = llmsText($f, 0);
            }
            foreach ($featEn as $f) {
                $feat[] = llmsText($f, 0);
            }

            $out[] = '- [' . $head . '](' . $pricingUrl . ')' . ($feat ? ': ' . implode(' · ', $feat) : '');
        }
        $out[] = '';

        /* جدول المقارنة — يُسطَّح إلى أسطر لأن الجداول لا تُقرأ جيداً في llms.txt */
        $features = llmsRows('pricing_compare_features', 'id, feature, feature_en', 'WHERE status = ? ORDER BY ordering ASC, id ASC', ['active']);
        if ($features && $pricingEnabled) {
            $ids = array_column($features, 'id');
            $ph  = implode(',', array_fill(0, count($ids), '?'));
            $vals = llmsRows('pricing_compare_values', 'feature_id, plan_id, value, value_en', "WHERE feature_id IN ($ph)", $ids);

            $byFeature = [];
            foreach ($vals as $v) {
                $byFeature[$v['feature_id']][$v['plan_id']] = llmsPair($v['value'], $v['value_en'] ?? '');
            }

            $planNames = [];
            foreach ($plans as $plan) {
                $planNames[$plan['id']] = llmsPair($plan['name'], $plan['name_en']);
            }

            $lines = [];
            foreach ($features as $f) {
                $cells = [];
                foreach ($planNames as $pid => $pname) {
                    $cell = $byFeature[$f['id']][$pid] ?? '';
                    if ($cell !== '') {
                        $cells[] = $pname . ': ' . $cell;
                    }
                }
                if ($cells) {
                    $lines[] = '- ' . llmsPair($f['feature'], $f['feature_en']) . ' — ' . implode(' · ', $cells);
                }
            }

            if ($lines) {
                $out[] = 'مقارنة الباقات / Plan comparison (' . $pricingUrl . '#compare):';
                $out[] = '';
                $out = array_merge($out, $lines);
                $out[] = '';
            }
        }
    }
}

/* ── المدوّنة ─────────────────────────────────────────────────────────────── */

if (moduleEnabled('blogs')) {
    $posts = llmsRows('blogs', 'slug, name, name_en, description, description_en, date', 'WHERE status = ? ORDER BY date DESC LIMIT 50', ['active']);
    if ($posts) {
        $out[] = '## المدوّنة / Blog';
        $out[] = '';
        $out[] = '- [كل المقالات / All articles](' . routeUrl('blog') . ')';
        foreach ($posts as $b) {
            $label = llmsPair($b['name'], $b['name_en']);
            $desc  = llmsText($b['description'] ?: $b['description_en'], 180);
            $when  = !empty($b['date']) ? date('Y-m-d', strtotime($b['date'])) : '';
            $out[] = '- [' . $label . '](' . routeUrl('blog', llmsSlug($b['slug'])) . ')'
                . ($when !== '' ? ' (' . $when . ')' : '')
                . ($desc !== '' ? ': ' . $desc : '');
        }
        $out[] = '';
    }
}

/* ── الأسئلة الشائعة ──────────────────────────────────────────────────────── */

$faqLines = [];
if (moduleEnabled('faq')) {
    foreach (llmsRows('faq', 'question, question_en, answer, answer_en', 'WHERE status = ? ORDER BY ordering ASC, id ASC', ['active']) as $q) {
        $faqLines[] = '- ' . llmsPair($q['question'], $q['question_en']) . ' — ' . llmsText($q['answer'] ?: $q['answer_en'], 260);
    }
}
foreach (llmsRows('pricing_faqs', 'question, question_en, answer, answer_en', 'WHERE status = ? ORDER BY ordering ASC, id ASC', ['active']) as $q) {
    $faqLines[] = '- ' . llmsPair($q['question'], $q['question_en']) . ' — ' . llmsText($q['answer'] ?: $q['answer_en'], 260);
}
if ($faqLines) {
    $out[] = '## الأسئلة الشائعة / FAQ';
    $out[] = '';
    $out = array_merge($out, $faqLines);
    $out[] = '';
}

/* ── التواصل ──────────────────────────────────────────────────────────────── */

if (moduleEnabled('contact')) {
    $out[] = '## التواصل / Contact';
    $out[] = '';
    $out[] = '- [نموذج التواصل / Contact form](' . routeUrl('contact') . ')'
        . (!empty($site['site_mail']) ? ': ' . llmsText($site['site_mail'], 0) : '')
        . (!empty($site['site_phone']) ? ' · ' . llmsText($site['site_phone'], 0) : '');
    $out[] = '';
}

/* ── أقسام مؤجَّلة من القالب + مراجع ──────────────────────────────────────── */

if ($extraTail) {
    $out = array_merge($out, $extraTail);
}

$out[] = '## Optional';
$out[] = '';
$out[] = '- [sitemap.xml](' . $url . 'sitemap.xml): كل الروابط القابلة للفهرسة بتواريخ آخر تعديل. / Every indexable URL with last-modified dates.';
$out[] = '- [robots.txt](' . $url . 'robots.txt): قواعد الزحف. / Crawl rules.';
$out[] = '';

echo implode("\n", $out);
