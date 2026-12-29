<?php
/**
 * أدوات محرر المقالات (دوال فقط، يُحمَّل دائماً من functions.php):
 *  - جدولة النشر: عمود blogs.publish_at + الحالة scheduled. المقال المجدول لا يظهر بالموقع
 *    (كل الاستعلامات العامة تشترط status = 'active')، و blogsPublishDue() تحوّله إلى active
 *    عند حلول موعده. الموعد الأقرب محفوظ في settings.blog_schedule_next فلا يكلّف أي طلب
 *    استعلاماً إضافياً قبل حلوله.
 *  - المراجعات: انتقلت لـ includes/content-tools.php (لكل أنواع المحتوى).
 *  - الحفظ التلقائي محلي في المتصفح (abma/js/blog-tools.js) ولا يحتاج خادماً.
 */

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
	$status = in_array($status, ['active', 'disabled', 'scheduled', 'pending'], true) ? $status : 'disabled';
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

/* المراجعات عامة لكل أنواع المحتوى الآن: includes/content-tools.php (contentRevision*) */
function blogRevisionSave(array $old, array $new) { return contentRevisionSave('blogs', $old, $new); }
function blogRevisionsDelete($blogId) { contentRevisionsDelete('blogs', $blogId); }
