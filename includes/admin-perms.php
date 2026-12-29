<?php
/**
 * صلاحيات المحرّر (دوال فقط، يُحمَّل دائماً من functions.php):
 *  - عمود admins.perms (JSON): {"sections": ["blogs","pages",...] أو غياب المفتاح = كل أقسام المحتوى, "review": 0|1}
 *  - adminCan($section): المالك دائماً نعم؛ المحرّر حسب sections. الأقسام: adminSections().
 *  - adminNeedsReview(): محرّر مقالاته تُرسل «بانتظار المراجعة» (status = pending) بدل النشر المباشر.
 *  - adminGuardPage(): يُستدعى من abma/autoload.php لكل صفحة إدارية؛ يمنع فتح قسم غير مسموح.
 * الوحدات المتقدمة (owner فقط) لا تتأثر — ما زالت محمية بـ requireOwner().
 */

function adminSections()
{
	return [
		'blogs' => 'المقالات', 'pages' => 'الصفحات', 'services' => 'الخدمات', 'portfolio' => 'معرض الأعمال',
		'media' => 'مكتبة الوسائط', 'inbox' => 'صندوق الوارد', 'team' => 'فريق العمل', 'testimonials' => 'آراء العملاء',
		'clients' => 'العملاء', 'faq' => 'الأسئلة الشائعة', 'stats' => 'الإحصائيات', 'pricing' => 'باقات الأسعار',
		'branches' => 'الفروع', 'certificates' => 'الشهادات والجوائز',
	];
}

/** مجلد/ملف لوحة التحكم ← القسم (للحماية وإخفاء القائمة). */
function adminSectionForPath($path)
{
	$path = trim(strtolower((string) $path), '/');
	$path = preg_replace('/\.php$/', '', $path);
	$first = explode('/', $path)[0];
	$alias = [
		'blog-categories' => 'blogs', 'blog_categories' => 'blogs', 'feeds' => 'blogs',
		'categories' => 'portfolio', 'contacts' => 'inbox', 'pricing_compare' => 'pricing', 'pricing_faqs' => 'pricing',
	];
	if (isset($alias[$first])) return $alias[$first];
	return isset(adminSections()[$first]) ? $first : '';
}

function adminPermsEnsure()
{
	global $con, $site;
	static $done = null;
	if ($done !== null) return $done;
	if (!empty($site['admin_perms_schema'])) return $done = true;
	try {
		try {
			$con->exec("ALTER TABLE `admins` ADD COLUMN `perms` text DEFAULT NULL AFTER `role`");
		} catch (Exception $e) {
			if (stripos($e->getMessage(), 'duplicate column') === false) throw $e;
		}
		saveSetting('admin_perms_schema', '1');
		$site['admin_perms_schema'] = '1';
		return $done = true;
	} catch (Exception $e) {
		return $done = false;
	}
}

/** صلاحيات حساب (مصفوفة مطبَّعة). */
function adminPermsOf($adminId)
{
	global $con, $site;
	static $cache = [];
	$adminId = (int) $adminId;
	if (isset($cache[$adminId])) return $cache[$adminId];
	$p = ['sections' => null, 'review' => 0];
	if (!empty($site['admin_perms_schema'])) {
		try {
			$st = $con->prepare("SELECT perms FROM admins WHERE id = ? LIMIT 1");
			$st->execute([$adminId]);
			$raw = json_decode((string) $st->fetchColumn(), true);
			if (is_array($raw)) {
				if (isset($raw['sections']) && is_array($raw['sections'])) $p['sections'] = array_values(array_intersect(array_keys(adminSections()), $raw['sections']));
				$p['review'] = !empty($raw['review']) ? 1 : 0;
			}
		} catch (Exception $e) {
		}
	}
	return $cache[$adminId] = $p;
}

function adminPermsSanitize($sections, $review, $allSections)
{
	if ($allSections) return ['review' => $review ? 1 : 0];
	return ['sections' => array_values(array_intersect(array_keys(adminSections()), (array) $sections)), 'review' => $review ? 1 : 0];
}

function adminCan($section)
{
	if (isOwner()) return true;
	$a = currentAdmin();
	if (!$a) return false;
	if ($section === '' || !isset(adminSections()[$section])) return true;
	$p = adminPermsOf($a['id']);
	return $p['sections'] === null || in_array($section, $p['sections'], true);
}

function adminNeedsReview()
{
	if (isOwner()) return false;
	$a = currentAdmin();
	return $a ? (bool) adminPermsOf($a['id'])['review'] : false;
}

/** يمنع المحرّر من فتح صفحة قسم غير مسموح له. */
function adminGuardPage()
{
	if (isOwner()) return;
	$self = (string) ($_SERVER['PHP_SELF'] ?? '');
	$pos = strpos($self, '/abma/');
	if ($pos === false) return;
	$section = adminSectionForPath(substr($self, $pos + 6));
	if ($section !== '' && !adminCan($section)) {
		http_response_code(403);
		die('<div style="padding:80px 20px;text-align:center;font-family:sans-serif;direction:rtl"><h2>غير مسموح</h2><p style="color:#666">حسابك لا يملك صلاحية قسم «' . htmlspecialchars(adminSections()[$section], ENT_QUOTES, 'UTF-8') . '». اطلب الصلاحية من مالك الموقع.</p><p><a href="' . htmlspecialchars((string) ($GLOBALS['site']['site_url'] ?? '/'), ENT_QUOTES, 'UTF-8') . 'abma/">العودة للرئيسية</a></p></div>');
	}
}

/** لنقاط abma/api/* : 403 JSON إن لم يُسمح بالقسم. */
function adminApiGuard($section)
{
	if (adminCan($section)) return;
	http_response_code(403);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['status' => false, 'message' => 'حسابك لا يملك صلاحية هذا القسم'], JSON_UNESCAPED_UNICODE);
	exit;
}

/** عدد المقالات بانتظار المراجعة (لشارة المالك). */
function blogsPendingCount()
{
	global $con;
	try {
		return (int) $con->query("SELECT COUNT(*) FROM blogs WHERE status = 'pending'")->fetchColumn();
	} catch (Exception $e) {
		return 0;
	}
}
