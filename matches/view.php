<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!moduleEnabled('matches') || !matchesTableExists()) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

$id = isset($_GET['id']) ? (int) numer($_GET['id']) : 0;
$match = $id > 0 ? getMatchById($id) : null;

if (!$match) {
    echo safeRender('404.twig', [
        "error_type"        => "404",
        "error_message"     => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

$match['url'] = routeUrl('matches', $match['id']);

// المقالات المرتبطة بهذه المباراة (البحث العكسي عبر blogs.related_match_id) —
// نفس العمود المستخدم بصندوق "ملخص المباراة" أعلى صفحة المقال، هنا نعرض
// الاتجاه المعاكس: كل الأخبار التي رُبطت بهذه المباراة تحديداً.
$related_articles = [];
if (moduleEnabled('blogs') && blogsRelatedMatchColumnExists()) {
    dbSelect(
        "blogs",
        "id, slug, name, name_en, " . blogsImageCols(),
        "WHERE status = ? AND related_match_id = ? ORDER BY id DESC LIMIT 6",
        ["active", $match['id']]
    );
    if ($countrows >= 1) {
        foreach ($rows as $row) {
            $row['name'] = unescapeSafe(($_COOKIE['lang'] == "ar") ? $row['name'] : ($row['name_en'] ?? $row['name']));
            $row['image'] = !empty($row['image']) ? $site['site_url'] . "files/blogs/" . blogImageFor($row) : "";
            $row['url'] = routeUrl('blog', $row['slug']);
            $related_articles[] = $row;
        }
    }
}

function utf8izeMatchView($mixed)
{
    if (is_array($mixed)) {
        foreach ($mixed as $key => $value) {
            $mixed[$key] = utf8izeMatchView($value);
        }
    } elseif (is_string($mixed)) {
        $mixed = mb_convert_encoding($mixed, 'UTF-8', 'UTF-8');
    }
    return $mixed;
}

// حالة SportsEvent المقابلة لحالة المباراة الداخلية — راجع
// https://schema.org/EventStatusType
$eventStatusMap = [
    'live'     => 'https://schema.org/EventScheduled',
    'upcoming' => 'https://schema.org/EventScheduled',
    'finished' => 'https://schema.org/EventScheduled', // انتهت فعلياً، ليست ملغاة
];

$schema = [
    "@context" => "https://schema.org",
    "@type" => "SportsEvent",
    "name" => $match['team_home'] . ' × ' . $match['team_away'],
    "startDate" => date('Y-m-d\TH:i:sP', strtotime($match['match_date'])),
    "eventStatus" => $eventStatusMap[$match['match_status']] ?? 'https://schema.org/EventScheduled',
    "eventAttendanceMode" => "https://schema.org/OfflineEventAttendanceMode",
    "homeTeam" => [
        "@type" => "SportsTeam",
        "name" => $match['team_home'],
    ],
    "awayTeam" => [
        "@type" => "SportsTeam",
        "name" => $match['team_away'],
    ],
    "url" => schemaPageUrl($match['url']),
    "@id" => schemaPageUrl($match['url']) . "#event",
    "organizer" => schemaOrgRef(),
    "mainEntityOfPage" => ["@id" => schemaPageUrl($match['url']) . "#webpage"],
];
if (!empty($match['team_home_logo'])) $schema['homeTeam']['logo'] = $match['team_home_logo'];
if (!empty($match['team_away_logo'])) $schema['awayTeam']['logo'] = $match['team_away_logo'];

if (!empty($match['competition'])) {
    $schema['superEvent'] = [
        "@type" => "SportsEvent",
        "name" => $match['competition'],
    ];
}

if (!empty($match['venue'])) {
    $schema['location'] = [
        "@type" => "Place",
        "name" => $match['venue'],
    ];
} else {
    // location مطلوب من Google لبطاقات SportsEvent — نستخدم الموقع نفسه كقيمة
    // احتياطية إن لم يُدخَل اسم الملعب
    $schema['location'] = [
        "@type" => "Place",
        "name" => $site['name'],
    ];
}

if ($match['match_status'] === 'finished' && $match['score_home'] !== null && $match['score_away'] !== null) {
    $schema['description'] = ($_COOKIE['lang'] == "ar")
        ? "انتهت المباراة بنتيجة {$match['score_home']} - {$match['score_away']}"
        : "Final score: {$match['score_home']} - {$match['score_away']}";
}

// @graph موحّد: الجهة + الموقع + الصفحة + مسار التنقل + الحدث
$mUrl = schemaPageUrl($match['url']);
$matchesLabel = ($_COOKIE['lang'] == "ar") ? 'المباريات' : 'Matches';
$schema_json = schemaGraphJson([
    schemaOrganization(),
    schemaWebSite(),
    schemaWebPage($mUrl, $schema['name'] . ' - ' . schemaSiteName(), $schema['description'] ?? '', 'WebPage', [
        "mainEntity" => ["@id" => $mUrl . "#event"],
        "breadcrumb" => ["@id" => $mUrl . "#breadcrumb"],
    ]),
    schemaBreadcrumb($mUrl, [[$matchesLabel, routeUrl('matches')], [$schema['name'], null]]),
    $schema,
]);


echo safeRender('matches/view.twig', [
    'match' => $match,
    'related_articles' => $related_articles,
    'schema_json' => $schema_json,
]);
