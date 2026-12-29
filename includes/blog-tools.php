<?php
/**
 * أدوات محرر المقالات (دوال فقط، يُحمَّل دائماً من functions.php):
 *  - جدولة النشر: عمود blogs.publish_at + الحالة scheduled. المقال المجدول لا يظهر بالموقع
 *    (كل الاستعلامات العامة تشترط status = 'active')، و blogsPublishDue() تحوّله إلى active
 *    عند حلول موعده. الموعد الأقرب محفوظ في settings.blog_schedule_next فلا يكلّف أي طلب
 *    استعلاماً إضافياً قبل حلوله.
 *  - المراجعات: جدول blog_revisions — لقطة من المقال قبل كل تعديل يغيّر النص (آخر 25 لكل مقال).
 *  - الحفظ التلقائي محلي في المتصفح (abma/js/blog-tools.js) ولا يحتاج خادماً.
 */

define('BLOG_REVISIONS_KEEP', 25);

/** يجهّز العمود والجدول مرة واحدة (علامة settings.blog_tools_schema). */
function blogToolsEnsure()
{
	global $con, $site;
	static $done = false;
	if ($done) return true;
	$done = true;
	if (!empty($site['blog_tools_schema']) && (int) $site['blog_tools_schema'] >= 1) return true;
	try {
		try {
			$con->exec("ALTER TABLE `blogs` ADD COLUMN `publish_at` datetime DEFAULT NULL AFTER `status`");
		} catch (Exception $e) {
			if (stripos($e->getMessage(), 'duplicate column') === false) throw $e;
		}
		$con->exec("CREATE TABLE IF NOT EXISTS `blog_revisions` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`blog_id` int(11) NOT NULL,
			`admin_id` int(11) DEFAULT NULL,
			`name` varchar(255) DEFAULT NULL,
			`name_en` varchar(255) DEFAULT NULL,
			`description` longtext DEFAULT NULL,
			`description_en` longtext DEFAULT NULL,
			`tags` text DEFAULT NULL,
			`tags_en` varchar(255) DEFAULT NULL,
			`created_at` datetime NOT NULL,
			PRIMARY KEY (`id`),
			KEY `blog_id` (`blog_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		saveSetting('blog_tools_schema', '1');
		$site['blog_tools_schema'] = '1';
		return true;
	} catch (Exception $e) {
		return false;
	}
}

function blogsPublishAtColumnExists()
{
	global $con;
	static $r = null;
	if ($r !== null) return $r;
	try {
		$r = (bool) $con->query("SHOW COLUMNS FROM `blogs` LIKE 'publish_at'")->fetch();
	} catch (Exception $e) {
		$r = false;
	}
	return $r;
}

/** يعيد حساب أقرب موعد نشر مجدول ويحفظه. */
function blogsScheduleRefresh()
{
	global $con, $site;
	$next = '';
	try {
		$st = $con->query("SELECT MIN(publish_at) FROM blogs WHERE status = 'scheduled' AND publish_at IS NOT NULL");
		$next = (string) ($st->fetchColumn() ?: '');
	} catch (Exception $e) {
		$next = '';
	}
	if ((string) ($site['blog_schedule_next'] ?? '') !== $next) {
		saveSetting('blog_schedule_next', $next);
		$site['blog_schedule_next'] = $next;
	}
}

/** ينشر المقالات التي حلّ موعدها. تكلفته صفر قبل حلول أقرب موعد. */
function blogsPublishDue()
{
	global $con, $site;
	$next = (string) ($site['blog_schedule_next'] ?? '');
	if ($next === '' || strtotime($next) === false || strtotime($next) > time()) return 0;
	$n = 0;
	try {
		$now = date('Y-m-d H:i:s');
		$ids = $con->prepare("SELECT id FROM blogs WHERE status = 'scheduled' AND publish_at IS NOT NULL AND publish_at <= ?");
		$ids->execute([$now]);
		$list = $ids->fetchAll(PDO::FETCH_COLUMN);
		if ($list) {
			$up = $con->prepare("UPDATE blogs SET status = 'active', date = publish_at WHERE id = ? AND status = 'scheduled'");
			foreach ($list as $bid) {
				$up->execute([(int) $bid]);
				if ($up->rowCount()) {
					$n++;
					if (function_exists('do_action')) do_action('ojuba_blog_published', (int) $bid);
				}
			}
		}
	} catch (Exception $e) {
		return 0;
	}
	blogsScheduleRefresh();
	return $n;
}

/**
 * يحوّل قيمة النموذج (status + publish_at بصيغة datetime-local) إلى [الحالة, الموعد بتوقيت الخادم].
 * $tzOffset = new Date().getTimezoneOffset() من متصفح الكاتب (بالدقائق)، فيُفهم الموعد بتوقيته هو
 * لا بتوقيت الخادم. scheduled بموعد ماضٍ أو فارغ = نشر فوري.
 */
function blogsResolveSchedule($status, $publishAtRaw, $tzOffset = null)
{
	$status = in_array($status, ['active', 'disabled', 'scheduled'], true) ? $status : 'disabled';
	if ($status !== 'scheduled') return [$status, null];
	$raw = str_replace('T', ' ', trim((string) $publishAtRaw));
	if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw)) return ['active', null];
	if ($tzOffset !== null && $tzOffset !== '' && is_numeric($tzOffset) && abs((int) $tzOffset) <= 840) {
		$dt = DateTime::createFromFormat(strlen($raw) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s', $raw, new DateTimeZone('UTC'));
		$ts = $dt ? $dt->getTimestamp() + ((int) $tzOffset) * 60 : false;
	} else {
		$ts = strtotime($raw);
	}
	if (!$ts || $ts <= time() + 30) return ['active', null];
	return ['scheduled', date('Y-m-d H:i:s', $ts)];
}

/** «بعد 3 ساعات» — نص نسبي لا يتأثر بفرق التوقيت بين الخادم والكاتب. */
function blogsScheduleIn($datetime)
{
	$d = strtotime((string) $datetime) - time();
	$w = function ($n, $one, $two, $few, $many) {
		if ($n == 1) return $one;
		if ($n == 2) return $two;
		return $n . ' ' . ($n <= 10 ? $few : $many);
	};
	if ($d <= 60) return 'خلال دقيقة';
	if ($d < 3600) return 'بعد ' . $w((int) ceil($d / 60), 'دقيقة', 'دقيقتين', 'دقائق', 'دقيقة');
	if ($d < 86400) return 'بعد ' . $w((int) round($d / 3600), 'ساعة', 'ساعتين', 'ساعات', 'ساعة');
	$n = (int) round($d / 86400);
	return $n == 1 ? 'غداً' : 'بعد ' . $w($n, 'يوم', 'يومين', 'أيام', 'يوماً');
}

/** يحفظ لقطة من المقال قبل تعديله إن تغيّر النص. */
function blogRevisionSave(array $old, array $new)
{
	global $con;
	if (!blogToolsEnsure()) return false;
	$fields = ['name', 'name_en', 'description', 'description_en', 'tags', 'tags_en'];
	$changed = false;
	foreach ($fields as $f) {
		if ((string) ($old[$f] ?? '') !== (string) ($new[$f] ?? '')) { $changed = true; break; }
	}
	if (!$changed) return false;
	try {
		$st = $con->prepare("INSERT INTO blog_revisions (blog_id, admin_id, name, name_en, description, description_en, tags, tags_en, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
		$st->execute([
			(int) $old['id'], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
			$old['name'] ?? null, $old['name_en'] ?? null, $old['description'] ?? null, $old['description_en'] ?? null,
			$old['tags'] ?? null, $old['tags_en'] ?? null, date('Y-m-d H:i:s'),
		]);
		$keep = $con->prepare("SELECT id FROM blog_revisions WHERE blog_id = ? ORDER BY id DESC LIMIT " . (int) BLOG_REVISIONS_KEEP . ", 1000");
		$keep->execute([(int) $old['id']]);
		$drop = $keep->fetchAll(PDO::FETCH_COLUMN);
		if ($drop) {
			$con->exec("DELETE FROM blog_revisions WHERE id IN (" . implode(',', array_map('intval', $drop)) . ")");
		}
		return true;
	} catch (Exception $e) {
		return false;
	}
}

/** قائمة مراجعات مقال (بدون النص الكامل). */
function blogRevisionsList($blogId)
{
	global $con;
	if (!blogToolsEnsure()) return [];
	try {
		$st = $con->prepare("SELECT r.id, r.name, r.created_at, CHAR_LENGTH(r.description) AS len, a.username AS admin_name
			FROM blog_revisions r LEFT JOIN admins a ON a.id = r.admin_id WHERE r.blog_id = ? ORDER BY r.id DESC LIMIT " . (int) BLOG_REVISIONS_KEEP);
		$st->execute([(int) $blogId]);
		return $st->fetchAll(PDO::FETCH_ASSOC);
	} catch (Exception $e) {
		return [];
	}
}

function blogRevisionGet($revId)
{
	global $con;
	if (!blogToolsEnsure()) return null;
	try {
		$st = $con->prepare("SELECT * FROM blog_revisions WHERE id = ? LIMIT 1");
		$st->execute([(int) $revId]);
		$r = $st->fetch(PDO::FETCH_ASSOC);
		return $r ?: null;
	} catch (Exception $e) {
		return null;
	}
}

/** حذف مراجعات مقال (عند حذفه). */
function blogRevisionsDelete($blogId)
{
	global $con;
	try {
		$con->prepare("DELETE FROM blog_revisions WHERE blog_id = ?")->execute([(int) $blogId]);
	} catch (Exception $e) {
	}
}
