<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
// صفحة مستقلة لنموذج من باني النماذج: site.com/f/{slug}
// تُعرض داخل قالب الصفحات الثابتة (pages.twig) الموجود في كل القوالب، فتأخذ هوية القالب النشط تلقائياً.
$slug = formSlug($_GET['slug'] ?? '');
$form = $slug !== '' ? getFormBySlug($slug) : null;

if (!$form) {
    http_response_code(404);
    echo safeRender('404.twig', [
        "error_type" => "404",
        "error_message" => $lang['page_not_found'],
        "error_description" => $lang['page_not_found_desc'],
    ]);
    die();
}

$lng = formsLang();
$title = formPick($form['name'], $form['name_en'], $lng);
$intro = formPick($form['intro'], $form['intro_en'], $lng);

echo safeRender('pages.twig', [
    'no_header' => true,
    'page' => [
        'name' => $title,
        // الوصف بالـ meta = المقدّمة، والمتن = النموذج نفسه (يُستبدل الكود المختصر داخل safeRender)
        'description' => '[form:' . $form['slug'] . ']',
        'slug' => $form['slug'],
        'ago' => '',
        'date' => $form['date'],
    ],
    'subPageDescription' => mb_substr($intro !== '' ? $intro : $title, 0, 160),
    'pages' => [],
]);
