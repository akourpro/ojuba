<?php
/**
 * «تذكرني» لحسابات لوحة التحكم — دخول دائم 30 يوماً يتجدّد مع كل زيارة.
 *
 * لماذا لا نكتفي بجلسة PHP: ملفات الجلسات تُحذف من الخادم حسب session.gc_maxlifetime
 * (وعلى الاستضافات المشتركة غالباً 24 دقيقة لكل المواقع معاً)، فيخرج المدير بعد فترة
 * قصيرة مهما كانت مدة الكوكي. لذلك يُحفظ رمز مستقل في جدول admin_remember:
 *  - الكوكي = selector:validator، والجدول يحفظ sha256(validator) فقط (لا يُفيد تسريب القاعدة).
 *  - pw_sig = sha256(كلمة المرور المخزّنة): تغيير كلمة المرور يُلغي كل الأجهزة المتذكَّرة.
 *  - عند انتهاء الجلسة يُستعاد الدخول من الرمز (adminRememberRestore) دون طلب كلمة المرور،
 *    ومع كل زيارة تُمدَّد الصلاحية 30 يوماً جديدة (adminRememberTouch، مرة كل 6 ساعات كحد أقصى).
 *  - رمز صحيح الـselector وخاطئ الـvalidator = احتمال سرقة ← يُحذف الرمز.
 */

if (!defined('OJUBA_REMEMBER_DAYS')) {
	define('OJUBA_REMEMBER_DAYS', 30);
}

function adminRememberCookieName()
{
	return 'ojuba_rm';
}

/** مسار الكوكي = مجلد التركيبة (حتى لا يختلط موقعان على نفس النطاق) */
function adminRememberCookiePath()
{
	global $site;
	$p = (string) parse_url((string) ($site['site_url'] ?? ''), PHP_URL_PATH);
	$p = '/' . trim($p, '/');
	return $p === '/' ? '/' : $p . '/';
}

function adminRememberIsHttps()
{
	if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
		return true;
	}
	if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
		return true;
	}
	return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function adminRememberEnsure()
{
	static $ok = null;
	if ($ok !== null) {
		return $ok;
	}
	global $con, $site;
	if (!$con) {
		return $ok = false;
	}
	if ((string) ($site['admin_remember_schema'] ?? '') === '1') {
		return $ok = true;
	}
	try {
		$con->exec("CREATE TABLE IF NOT EXISTS `admin_remember` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`admin_id` int(11) NOT NULL,
			`selector` char(24) NOT NULL,
			`token_hash` char(64) NOT NULL,
			`pw_sig` char(64) NOT NULL,
			`device` varchar(190) NOT NULL DEFAULT '',
			`ip` varchar(64) NOT NULL DEFAULT '',
			`created_at` datetime NOT NULL,
			`last_used` datetime NOT NULL,
			`expires_at` datetime NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `selector` (`selector`),
			KEY `admin_id` (`admin_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		if (function_exists('saveSetting')) {
			saveSetting('admin_remember_schema', '1');
		}
		return $ok = true;
	} catch (Throwable $e) {
		return $ok = false;
	}
}

function adminRememberSetCookie($value, $expires)
{
	if (headers_sent()) {
		return false;
	}
	return setcookie(adminRememberCookieName(), $value, [
		'expires' => $expires,
		'path' => adminRememberCookiePath(),
		'secure' => adminRememberIsHttps(),
		'httponly' => true,
		'samesite' => 'Lax',
	]);
}

function adminRememberClearCookie()
{
	unset($_COOKIE[adminRememberCookieName()]);
	return adminRememberSetCookie('', time() - 3600);
}

/** [selector, validator] من الكوكي أو null */
function adminRememberRead()
{
	$raw = (string) ($_COOKIE[adminRememberCookieName()] ?? '');
	if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $raw, $m)) {
		return null;
	}
	return [$m[1], $m[2]];
}

function adminRememberDevice()
{
	$d = '';
	if (function_exists('getOS') && function_exists('getBrowser')) {
		$d = trim(getOS() . ' — ' . getBrowser());
	}
	if ($d === '' || $d === '—') {
		$d = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120);
	}
	return mb_substr(strip_tags($d), 0, 190);
}

function adminRememberIp()
{
	return function_exists('getIP') ? substr((string) getIP(), 0, 64) : substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

/** يُنشئ رمز «تذكرني» جديداً للحساب ويضع الكوكي (بعد نجاح الدخول) */
function adminRememberIssue($adminId)
{
	global $con;
	$adminId = (int) $adminId;
	if ($adminId < 1 || !adminRememberEnsure()) {
		return false;
	}
	$st = $con->prepare('SELECT password FROM admins WHERE id = ? LIMIT 1');
	$st->execute([$adminId]);
	$pw = $st->fetchColumn();
	if ($pw === false) {
		return false;
	}
	adminRememberForget(); // رمز هذا المتصفح السابق (إن وُجد) يُستبدل
	$selector = bin2hex(random_bytes(12));
	$validator = bin2hex(random_bytes(32));
	$now = date('Y-m-d H:i:s');
	$exp = time() + OJUBA_REMEMBER_DAYS * 86400;
	$con->prepare('INSERT INTO admin_remember (admin_id, selector, token_hash, pw_sig, device, ip, created_at, last_used, expires_at) VALUES (?,?,?,?,?,?,?,?,?)')
		->execute([$adminId, $selector, hash('sha256', $validator), hash('sha256', (string) $pw), adminRememberDevice(), adminRememberIp(), $now, $now, date('Y-m-d H:i:s', $exp)]);
	// حد أقصى 20 جهازاً لكل حساب + تنظيف المنتهي
	$con->prepare('DELETE FROM admin_remember WHERE expires_at < ?')->execute([$now]);
	$ids = $con->prepare('SELECT id FROM admin_remember WHERE admin_id = ? ORDER BY last_used DESC LIMIT 100 OFFSET 20');
	$ids->execute([$adminId]);
	foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $old) {
		$con->prepare('DELETE FROM admin_remember WHERE id = ?')->execute([(int) $old]);
	}
	adminRememberSetCookie($selector . ':' . $validator, $exp);
	$_SESSION['rm_touched'] = time();
	return true;
}

/** صف الرمز الصالح لهذا المتصفح أو null (يحذف الرمز المشبوه/المنتهي ويمسح الكوكي) */
function adminRememberLookup()
{
	global $con;
	$c = adminRememberRead();
	if (!$c) {
		if (isset($_COOKIE[adminRememberCookieName()])) {
			adminRememberClearCookie();
		}
		return null;
	}
	if (!adminRememberEnsure()) {
		return null;
	}
	$st = $con->prepare('SELECT r.*, a.password AS a_password, a.status AS a_status FROM admin_remember r JOIN admins a ON a.id = r.admin_id WHERE r.selector = ? LIMIT 1');
	$st->execute([$c[0]]);
	$row = $st->fetch(PDO::FETCH_ASSOC);
	if (!$row) {
		adminRememberClearCookie();
		return null;
	}
	$valid = hash_equals((string) $row['token_hash'], hash('sha256', $c[1]))
		&& strtotime((string) $row['expires_at']) > time()
		&& (string) $row['a_status'] === 'active'
		&& hash_equals((string) $row['pw_sig'], hash('sha256', (string) $row['a_password']));
	if (!$valid) {
		$con->prepare('DELETE FROM admin_remember WHERE id = ?')->execute([(int) $row['id']]);
		adminRememberClearCookie();
		return null;
	}
	return $row;
}

/** تمديد الصلاحية 30 يوماً من الآن (التجديد التلقائي مع كل زيارة) */
function adminRememberExtend(array $row)
{
	global $con;
	$c = adminRememberRead();
	if (!$c) {
		return;
	}
	$exp = time() + OJUBA_REMEMBER_DAYS * 86400;
	$con->prepare('UPDATE admin_remember SET last_used = ?, expires_at = ?, ip = ? WHERE id = ?')
		->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', $exp), adminRememberIp(), (int) $row['id']]);
	adminRememberSetCookie($c[0] . ':' . $c[1], $exp);
	$_SESSION['rm_touched'] = time();
}

/** عند غياب الجلسة: استعادة الدخول من رمز «تذكرني» */
function adminRememberRestore()
{
	if (!empty($_SESSION['user_id']) || !isset($_COOKIE[adminRememberCookieName()])) {
		return false;
	}
	$row = adminRememberLookup();
	if (!$row) {
		return false;
	}
	$_SESSION['user_id'] = (int) $row['admin_id'];
	$_SESSION['login_string'] = hash('sha512', $row['a_password'] . 1); // نفس صيغة login_admin()
	adminRememberExtend($row);
	if (function_exists('dbInsert')) {
		$sys = (function_exists('getOS') && function_exists('getBrowser')) ? safer(getOS()) . ' - ' . safer(getBrowser()) : '';
		@dbInsert('logs', 'user_id, date, ip, sys, action, description', [(int) $row['admin_id'], date('Y-m-d H:i:s'), safer(adminRememberIp()), $sys, 'login', 'دخول تلقائي من جهاز محفوظ (تذكرني)']);
	}
	if (function_exists('do_action')) {
		do_action('ojuba_admin_login', (int) $row['admin_id'], null);
	}
	return true;
}

/** أثناء جلسة صالحة: تجديد صلاحية الرمز (مرة كل 6 ساعات كحد أقصى) */
function adminRememberTouch()
{
	if (!isset($_COOKIE[adminRememberCookieName()]) || (time() - (int) ($_SESSION['rm_touched'] ?? 0)) < 21600) {
		return;
	}
	$row = adminRememberLookup();
	if ($row && (int) $row['admin_id'] === (int) ($_SESSION['user_id'] ?? 0)) {
		adminRememberExtend($row);
	} else {
		$_SESSION['rm_touched'] = time();
	}
}

/** حذف رمز هذا المتصفح (تسجيل الخروج) */
function adminRememberForget()
{
	global $con;
	$c = adminRememberRead();
	if ($c && adminRememberEnsure()) {
		$con->prepare('DELETE FROM admin_remember WHERE selector = ?')->execute([$c[0]]);
	}
	if (isset($_COOKIE[adminRememberCookieName()])) {
		adminRememberClearCookie();
	}
}

/** الأجهزة المتذكَّرة لحساب (لصفحة حسابي) */
function adminRememberList($adminId)
{
	global $con;
	if (!adminRememberEnsure()) {
		return [];
	}
	$st = $con->prepare('SELECT id, selector, device, ip, created_at, last_used, expires_at FROM admin_remember WHERE admin_id = ? AND expires_at > ? ORDER BY last_used DESC');
	$st->execute([(int) $adminId, date('Y-m-d H:i:s')]);
	$c = adminRememberRead();
	$rows = $st->fetchAll(PDO::FETCH_ASSOC);
	foreach ($rows as &$r) {
		$r['current'] = $c && hash_equals((string) $r['selector'], $c[0]);
		unset($r['selector']);
	}
	return $rows;
}

/** إلغاء كل الأجهزة المتذكَّرة لحساب (عدا هذا المتصفح إن طُلب) */
function adminRememberRevokeAll($adminId, $keepCurrent = true)
{
	global $con;
	if (!adminRememberEnsure()) {
		return 0;
	}
	$c = adminRememberRead();
	if ($keepCurrent && $c) {
		$st = $con->prepare('DELETE FROM admin_remember WHERE admin_id = ? AND selector <> ?');
		$st->execute([(int) $adminId, $c[0]]);
	} else {
		$st = $con->prepare('DELETE FROM admin_remember WHERE admin_id = ?');
		$st->execute([(int) $adminId]);
		if ($c) {
			adminRememberClearCookie();
		}
	}
	return $st->rowCount();
}
