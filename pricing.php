<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// إعدادات صفحة الأسعار المستقلة (تفعيل/إيقاف + عنوان ووصف الهيدر) — قابلة للتعديل
// من لوحة التحكم عبر "باقات الأسعار". محاطة بـ try/catch لأن الجدول قد لا يكون
// موجوداً بعد إن لم تُشغَّل صفحة الترحيل abma/pricing/migrate بعد.
$pricingPageEnabled = true;
// pricingPage: العنوان الرئيسي (H1) والوصف الظاهران فوق بطاقات الأسعار في الصفحة نفسها
$pricingPage = [
    "title" => "الأسعار والباقات",
    "title_en" => "Pricing & Plans",
    "description" => "اختر الباقة المناسبة لاحتياجك، أو تواصل معنا للحصول على عرض سعر مخصص.",
    "description_en" => "Choose the plan that fits your needs, or contact us for a custom quote.",
];
// pricingSeo: عنوان ووصف الصفحة (SEO) — منفصل عن عنوان الهيدر أعلاه، يُستخدم فقط في
// وسم <title> وميتا description وOpen Graph (لا يظهر على الصفحة نفسها للزائر)
// القيم الافتراضية عامة ومبنية على اسم الموقع — لا تذكر أي منتج أو عملة بعينها.
$pricingSeo = [
    "title" => "الأسعار والباقات",
    "title_en" => "Pricing & Plans",
    "description" => "أسعار وباقات " . unescapeSafe($site['name']) . ": قارن بين الباقات واختر الأنسب لك، أو اطلب عرض سعر مخصص.",
    "description_en" => "Pricing and plans for " . unescapeSafe(($site['name_en'] ?? '') ?: $site['name']) . ": compare the plans, pick the right one, or request a custom quote.",
];
try {
    dbSelect("pricing_page_settings", "*", "LIMIT 1");
    if ($countrows === 1) {
        $pricingPageEnabled = (bool) $rows[0]['enabled'];
        if (!empty($rows[0]['title'])) {
            $pricingPage['title'] = $rows[0]['title'];
        }
        if (!empty($rows[0]['title_en'])) {
            $pricingPage['title_en'] = $rows[0]['title_en'];
        }
        if (!empty($rows[0]['description'])) {
            $pricingPage['description'] = $rows[0]['description'];
        }
        if (!empty($rows[0]['description_en'])) {
            $pricingPage['description_en'] = $rows[0]['description_en'];
        }
        if (!empty($rows[0]['seo_title'])) {
            $pricingSeo['title'] = $rows[0]['seo_title'];
        }
        if (!empty($rows[0]['seo_title_en'])) {
            $pricingSeo['title_en'] = $rows[0]['seo_title_en'];
        }
        if (!empty($rows[0]['seo_description'])) {
            $pricingSeo['description'] = $rows[0]['seo_description'];
        }
        if (!empty($rows[0]['seo_description_en'])) {
            $pricingSeo['description_en'] = $rows[0]['seo_description_en'];
        }
    }
} catch (Exception $e) {
    // الجدول غير موجود بعد — استخدم القيم الافتراضية أعلاه
}

if (!moduleEnabled('pricing') || !$pricingPageEnabled) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

// Get pricing plans (نفس منطق الرئيسية)
$pricing = [];
dbSelect("pricing", "id, name, name_en, price, currency, period, period_en, features, features_en, is_featured", "WHERE status = ? ORDER BY ordering ASC, id DESC", ["active"]);
if ($countrows >= 1) {
    foreach ($rows as $row) {
        if ($_COOKIE['lang'] == "ar") {
            $row['name'] = $row['name'];
            $row['period'] = $row['period'];
            $row['features'] = array_filter(array_map('trim', explode("\n", (string)$row['features'])));
        } else {
            $row['name'] = $row['name_en'] ?? $row['name'];
            $row['period'] = $row['period_en'] ?? $row['period'];
            $row['features'] = array_filter(array_map('trim', explode("\n", (string)($row['features_en'] ?: $row['features']))));
        }
        $row['name'] = unescapeSafe($row['name']);
        $pricing[] = $row;
    }
}

// رمز العملة كما يكتبه صاحب الموقع (مثل "ر.س" أو "$") → رمز ISO 4217 الذي تتطلبه Schema.org.
// عملة غير معروفة = لا تُدرج الباقة في بيانات Schema (تبقى ظاهرة بالصفحة عادياً)، بدل افتراض عملة خاطئة.
function pricingIsoCurrency($currency)
{
    $c = trim(unescapeSafe((string) $currency));
    if ($c === '') {
        return '';
    }
    if (preg_match('/^[A-Za-z]{3}$/', $c)) {
        return strtoupper($c);
    }
    $map = [
        'ر.س' => 'SAR', 'ر س' => 'SAR', 'ريال' => 'SAR', 'ريال سعودي' => 'SAR', '﷼' => 'SAR', 'SR' => 'SAR',
        'د.إ' => 'AED', 'درهم' => 'AED', 'درهم إماراتي' => 'AED',
        'د.ك' => 'KWD', 'دينار كويتي' => 'KWD',
        'ر.ق' => 'QAR', 'ريال قطري' => 'QAR',
        'د.ب' => 'BHD', 'دينار بحريني' => 'BHD',
        'ر.ع' => 'OMR', 'ريال عماني' => 'OMR',
        'د.أ' => 'JOD', 'د.ا' => 'JOD', 'دينار أردني' => 'JOD', 'دينار' => 'JOD',
        'ج.م' => 'EGP', 'جنيه' => 'EGP', 'جنيه مصري' => 'EGP',
        'ل.س' => 'SYP', 'ليرة سورية' => 'SYP',
        'د.ع' => 'IQD', 'دينار عراقي' => 'IQD',
        'د.م' => 'MAD', 'درهم مغربي' => 'MAD',
        'ل.ت' => 'TRY', '₺' => 'TRY',
        '$' => 'USD', 'دولار' => 'USD', 'US$' => 'USD',
        '€' => 'EUR', 'يورو' => 'EUR',
        '£' => 'GBP', 'جنيه إسترليني' => 'GBP',
    ];
    return $map[$c] ?? '';
}

// Schema.org: كتالوج عروض (OfferCatalog) يقدّمه صاحب الموقع نفسه، بعرض (Offer) لكل باقة لها سعر رقمي وعملة معروفة.
// الباقات ذات السعر المخصص ("حسب الطلب" مثلاً) تُستثنى عمداً بدل وضع سعر غير حقيقي.
$pricingUrl = schemaPageUrl($site['site_url'] . 'pricing');
$offers = [];
foreach ($pricing as $plan) {
    $price = str_replace([',', '٬', ' '], '', (string) $plan['price']);
    $iso = pricingIsoCurrency($plan['currency'] ?? '');
    if (!is_numeric($price) || $iso === '') {
        continue;
    }
    $offer = [
        "@type" => "Offer",
        "name" => $plan['name'],
        "price" => (string) (0 + $price),
        "priceCurrency" => $iso,
        "url" => $pricingUrl,
        "availability" => "https://schema.org/InStock",
        "seller" => schemaOrgRef(),
        "itemOffered" => ["@type" => "Service", "name" => $plan['name'], "provider" => schemaOrgRef()],
    ];
    if (!empty($plan['period'])) {
        $offer["priceSpecification"] = [
            "@type" => "UnitPriceSpecification",
            "price" => (string) (0 + $price),
            "priceCurrency" => $iso,
            "unitText" => unescapeSafe($plan['period']),
        ];
    }
    $offers[] = $offer;
}
$pricingTitleForSchema = ($_COOKIE['lang'] == "ar") ? $pricingSeo['title'] : $pricingSeo['title_en'];
$pricingDescForSchema = ($_COOKIE['lang'] == "ar") ? $pricingSeo['description'] : $pricingSeo['description_en'];
$catalogNode = $offers ? [
    "@type" => "OfferCatalog",
    "@id" => $pricingUrl . "#offers",
    "name" => $pricingTitleForSchema,
    "provider" => schemaOrgRef(),
    "itemListElement" => $offers,
] : null;

// FAQ خاص بصفحة الأسعار + Schema FAQPage (لفرصة ظهور Rich Results)
// قابلة للتعديل من لوحة التحكم عبر "باقات الأسعار" > "الأسئلة الشائعة لصفحة الأسعار"
// لا أسئلة افتراضية: تظهر فقط الأسئلة التي يضيفها صاحب الموقع (أسئلة ثابتة عن منتج بعينه كانت تظهر خطأً بكل موقع)
$pricingFaqs = [];
try {
    dbSelect("pricing_faqs", "question, question_en, answer, answer_en", "WHERE status = ? ORDER BY ordering ASC, id ASC", ["active"]);
    if ($countrows >= 1) {
        $dbFaqs = [];
        foreach ($rows as $r) {
            if ($_COOKIE['lang'] == "ar") {
                $dbFaqs[] = ["q" => $r['question'], "a" => $r['answer']];
            } else {
                $dbFaqs[] = ["q" => $r['question_en'] ?: $r['question'], "a" => $r['answer_en'] ?: $r['answer']];
            }
        }
        $pricingFaqs = $dbFaqs;
    }
} catch (Exception $e) {
    // الجدول غير موجود بعد — استخدم الأسئلة الافتراضية أعلاه
}

// إعدادات + صفوف جدول المقارنة — قابلة للتعديل من لوحة التحكم عبر "باقات الأسعار" > "جدول مقارنة الباقات"
// الأعمدة نفسها ديناميكية بالكامل: تُبنى مباشرة من مصفوفة $pricing أعلاه (نفس باقات الأسعار
// الفعّالة، بنفس ترتيبها وأسمائها المترجمة) بدل أسماء أعمدة ثابتة، بحيث لو أُضيفت أو حُذفت
// باقة، أو تغيّر اسمها، ينعكس تلقائياً على عناوين جدول المقارنة بدون أي تعديل يدوي.
$pricingCompare = [
    "eyebrow" => "مقارنة تفصيلية",
    "eyebrow_en" => "Detailed Comparison",
    "title" => "أي باقة تناسبك؟",
    "title_en" => "Which plan is right for you?",
    "description" => "مقارنة سريعة لأبرز الفروقات بين الباقات.",
    "description_en" => "A quick comparison of the key differences between the plans.",
];
try {
    dbSelect("pricing_compare_settings", "*", "LIMIT 1");
    if ($countrows === 1) {
        foreach ($rows[0] as $k => $v) {
            if ($k !== 'id' && !empty($v)) {
                $pricingCompare[$k] = $v;
            }
        }
    }
} catch (Exception $e) {
    // الجدول غير موجود بعد — استخدم القيم الافتراضية أعلاه
}

// لا صفوف افتراضية: الجدول يظهر فقط إن أضاف صاحب الموقع ميزات للمقارنة من لوحة التحكم
$pricingCompareRows = [];

// الصفوف والقيم الفعلية من قاعدة البيانات — تحل محل الافتراضية أعلاه إن وُجدت
try {
    dbSelect("pricing_compare_features", "id, feature, feature_en", "WHERE status = ? ORDER BY ordering ASC, id ASC", ["active"]);
    if ($countrows >= 1) {
        $featureRows = $rows;
        $featureIds = array_column($featureRows, 'id');
        $valueMap = []; // [feature_id][plan_id] = القيمة الظاهرة بلغة الزائر الحالية
        if (!empty($featureIds)) {
            $placeholders = implode(',', array_fill(0, count($featureIds), '?'));
            dbSelect("pricing_compare_values", "feature_id, plan_id, value, value_en", "WHERE feature_id IN ($placeholders)", $featureIds);
            if ($countrows >= 1) {
                foreach ($rows as $v) {
                    $valueMap[$v['feature_id']][$v['plan_id']] = ($_COOKIE['lang'] == "ar") ? $v['value'] : ($v['value_en'] ?: $v['value']);
                }
            }
        }
        $dbCompareRows = [];
        foreach ($featureRows as $f) {
            $rowValues = [];
            foreach ($pricing as $plan) {
                $rowValues[$plan['id']] = $valueMap[$f['id']][$plan['id']] ?? '';
            }
            $dbCompareRows[] = [
                "feature" => ($_COOKIE['lang'] == "ar") ? $f['feature'] : ($f['feature_en'] ?: $f['feature']),
                "values" => $rowValues,
            ];
        }
        $pricingCompareRows = $dbCompareRows;
    }
} catch (Exception $e) {
    // الجداول غير موجودة بعد — استخدم الصفوف الافتراضية أعلاه
}

$faqNode = null;
if (!empty($pricingFaqs)) {
    $faqNode = [
        "@type" => "FAQPage",
        "@id" => $pricingUrl . "#faq",
        "mainEntity" => array_map(function ($item) {
            return [
                "@type" => "Question",
                "name" => schemaText($item['q'], 300),
                "acceptedAnswer" => ["@type" => "Answer", "text" => schemaText($item['a'], 1000)],
            ];
        }, $pricingFaqs),
    ];
}
$pageExtra = ["about" => schemaOrgRef(), "breadcrumb" => ["@id" => $pricingUrl . "#breadcrumb"]];
if ($catalogNode) {
    $pageExtra["mainEntity"] = ["@id" => $pricingUrl . "#offers"];
}
$combined_schema = schemaGraphJson([
    schemaOrganization(),
    schemaWebSite(),
    schemaWebPage($pricingUrl, $pricingTitleForSchema . ' - ' . schemaSiteName(), $pricingDescForSchema, 'WebPage', $pageExtra),
    schemaBreadcrumb($pricingUrl, [[$pricingTitleForSchema, null]]),
    $catalogNode,
    $faqNode,
]);

// default pricing page with language
if ($_COOKIE['lang'] == "ar") {
    $pricingTemplate = 'pricing.twig';
} else {
    $pricingTemplate = 'pricing_en.twig';
}

echo safeRender($pricingTemplate, [
    'pricing' => $pricing,
    'pricing_faqs' => $pricingFaqs,
    'pricingPage' => $pricingPage,
    'pricingSeo' => $pricingSeo,
    'pricingCompare' => $pricingCompare,
    'pricingCompareRows' => $pricingCompareRows,
    'schema_json' => $combined_schema,
]);
