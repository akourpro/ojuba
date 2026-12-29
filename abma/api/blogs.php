<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (!login_check_admin()) {
  http_response_code(403);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['status' => false, 'message' => 'غير مصرح لك بالوصول']);
  exit;
}
// DB CONFIG & FUNCTIONS
include_once 'includes/config.php';
include_once 'includes/functions.php';

// POST DATA
$request_body = file_get_contents('php://input');
$data = json_decode($request_body);
$action = safer($data->action);

if (!empty($action)) {
    if ($action === "check_slug") {
        $slug = ojubaSlug($data->slug ?? '');
        $id = safer($data->id) ?? 0;
        // Check msg Exist
        dbSelect("blogs", "id", "WHERE slug = ? AND id != ? LIMIT 1", [$slug, $id]);
        if ($countrows == 0) {
            if (!empty($slug)) {
                echo json_encode(array('status' => true, "message" => "اسم الرابط متاح"));
            } else {
                echo json_encode(array('status' => false, "message" => "اسم  الرابط فارغ"));
            }
        } else {
            echo json_encode(array('status' => false, "message" => "اسم الرابط موجود مسبقًا"));
            die();
        }
    }

    if ($action === "link_suggest") {
        $csrf->verify('ajax');
        $exclude = (int) ($data->id ?? 0);
        $text = mb_strtolower(trim((string) ($data->q ?? '')), 'UTF-8');
        $stop = ['من', 'في', 'على', 'إلى', 'الى', 'عن', 'مع', 'هذا', 'هذه', 'التي', 'الذي', 'كيف', 'لماذا', 'ماذا', 'the', 'and', 'for', 'with', 'how', 'what', 'your', 'you', 'are', 'from'];
        $words = [];
        foreach (preg_split('/[\s,،.؛;:!?؟"\'()\[\]\-–—|\/]+/u', $text) as $w) {
            $w = preg_replace('/^(وال|بال|فال|كال|لل|ال)/u', '', $w);
            if (mb_strlen($w, 'UTF-8') >= 5) $w = preg_replace('/^و/u', '', $w);
            if (mb_strlen($w, 'UTF-8') >= 3 && !in_array($w, $stop, true)) $words[$w] = mb_strlen($w, 'UTF-8');
        }
        arsort($words);
        $words = array_slice(array_keys($words), 0, 6);
        $found = [];
        if ($words) {
            $sources = [['blogs', 'blog', 'مقال'], ['pages', 'page', 'صفحة'], ['services', 'service', 'خدمة']];
            foreach ($sources as [$table, $route, $label]) {
                if ($table !== 'blogs' && !moduleEnabled($table)) continue;
                $cols = $table === 'blogs' ? ['name', 'name_en', 'tags'] : ['name', 'name_en'];
                $where = []; $params = [];
                foreach ($words as $w) {
                    $where[] = '(' . implode(' OR ', array_map(function ($c) { return "`$c` LIKE ?"; }, $cols)) . ')';
                    foreach ($cols as $c) $params[] = "%$w%";
                }
                $sql = "SELECT id, name, name_en, slug FROM `$table` WHERE status = 'active'" . ($table === 'blogs' ? " AND id != " . $exclude : "") . " AND (" . implode(' OR ', $where) . ") ORDER BY id DESC LIMIT 30";
                try { $st = $con->prepare($sql); $st->execute($params); $rowsLS = $st->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) { $rowsLS = []; }
                foreach ($rowsLS as $r) {
                    $hay = mb_strtolower(htmlspecialchars_decode($r['name'] . ' ' . $r['name_en'], ENT_QUOTES), 'UTF-8');
                    $score = 0; foreach ($words as $w) { if (mb_strpos($hay, $w) !== false) $score++; }
                    if (!$score || empty($r['slug'])) continue;
                    $found[] = ['score' => $score, 'type' => $label, 'title' => htmlspecialchars_decode((string) ($r['name'] ?: $r['name_en']), ENT_QUOTES), 'url' => routeUrl($route, $r['slug'])];
                }
            }
            usort($found, function ($a, $b) { return $b['score'] <=> $a['score']; });
        }
        echo json_encode(['status' => true, 'words' => $words, 'items' => array_slice($found, 0, 8)]);
        die();
    }

    if ($action === "revisions") {
        $csrf->verify('ajax');
        $out = [];
        foreach (blogRevisionsList((int) ($data->id ?? 0)) as $r) {
            $out[] = ['id' => (int) $r['id'], 'date' => $r['created_at'], 'ago' => ago($r['created_at']), 'by' => (string) ($r['admin_name'] ?? ''), 'len' => (int) $r['len'], 'name' => htmlspecialchars_decode((string) $r['name'], ENT_QUOTES)];
        }
        echo json_encode(['status' => true, 'revisions' => $out]);
        die();
    }

    if ($action === "revision") {
        $csrf->verify('ajax');
        $r = blogRevisionGet((int) ($data->id ?? 0));
        if (!$r || (int) $r['blog_id'] !== (int) ($data->blog ?? 0)) {
            echo json_encode(['status' => false, 'message' => 'المراجعة غير موجودة']);
            die();
        }
        $dec = function ($v) { return htmlspecialchars_decode((string) $v, ENT_QUOTES); };
        echo json_encode(['status' => true, 'revision' => [
            'name' => $dec($r['name']), 'name_en' => $dec($r['name_en']),
            'description' => (string) $r['description'], 'description_en' => (string) $r['description_en'],
            'tags' => $dec($r['tags']), 'tags_en' => $dec($r['tags_en']), 'date' => $r['created_at'],
        ]]);
        die();
    }

    if ($action === "delete") {
        $csrf->verify('ajax');
        $id = safer($data->id);
        // Check msg Exist
        dbSelect("blogs", "id, image", "WHERE id=? LIMIT 1", [$id]);
        if ($countrows === 1) { // 
            if (!empty($rows[0]['image']) && is_file("../../files/blogs/" . basename($rows[0]['image']))) {
                @unlink("../../files/blogs/" . basename($rows[0]['image'])); // حذف الصورة
            }
            dbDelete("blogs", "WHERE id = ? LIMIT 1", [$id]);
            blogRevisionsDelete((int) $id);
            blogsScheduleRefresh();
            echo json_encode(array('status' => true, "message" => "تم حذف المقالة بنجاح"));
            die();
        } else {
            echo json_encode(array('status' => false, "message" => "المقالة غير موجودة"));
            die();
        }
    }
} else {
    echo json_encode(array('status' => false));
    die();
}
