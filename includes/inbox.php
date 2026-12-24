<?php
/**
 * صندوق الوارد الموحّد (abma/inbox) — يجمع رسائل نموذج التواصل (جدول contact) وردود باني النماذج (form_entries).
 * يُضمَّن من abma/header.php (العدّادات والإشعارات) و abma/api/inbox.php و abma/index.php.
 *
 * حالة رسالة التواصل محفوظة في contact.seen: 0 = جديد، 1 = مقروء، 2 = تمت المعالجة (بلا ترحيل؛ أي كود قديم يعدّ seen = 0 فقط غير مقروء).
 * حالة رد النموذج في form_entries.status: new | read | done.
 * معرّف أي عنصر بالصندوق: "c-{id}" للتواصل و "f-{id}" للنماذج.
 */

function inboxFormsReady()
{
	return function_exists('formsTableExists') && moduleEnabled('forms') && formsTableExists();
}

/** أسماء النماذج [id => name] */
function inboxFormNames()
{
	static $names = null;
	if ($names !== null) {
		return $names;
	}
	$names = [];
	if (!inboxFormsReady()) {
		return $names;
	}
	global $con;
	foreach ($con->query("SELECT id, name, name_en FROM forms ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$n = unescapeSafe($r['name']);
		$names[(int) $r['id']] = $n !== '' ? $n : unescapeSafe($r['name_en']);
	}
	return $names;
}

/** العدّادات: الجديد في التواصل، والجديد لكل نموذج، والإجمالي */
function inboxCounts()
{
	static $c = null;
	if ($c !== null) {
		return $c;
	}
	global $con;
	$c = ['contact' => 0, 'forms' => [], 'total' => 0];
	try {
		$c['contact'] = (int) $con->query("SELECT COUNT(*) FROM contact WHERE seen = 0")->fetchColumn();
	} catch (\Throwable $e) {
	}
	if (inboxFormsReady()) {
		foreach ($con->query("SELECT form_id, COUNT(*) n FROM form_entries WHERE status = 'new' GROUP BY form_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
			$c['forms'][(int) $r['form_id']] = (int) $r['n'];
		}
	}
	$c['total'] = $c['contact'] + array_sum($c['forms']);
	return $c;
}

/** يستخرج اسماً ومعاينة من بيانات رد نموذج */
function inboxEntrySummary($dataJson)
{
	$d = json_decode((string) $dataJson, true) ?: [];
	$name = '';
	$preview = '';
	$email = '';
	$phone = '';
	$firstText = '';
	foreach ($d as $k => $v) {
		$val = trim((string) ($v['value'] ?? ''));
		if ($val === '') {
			continue;
		}
		$type = $v['type'] ?? '';
		$label = mb_strtolower((string) ($v['label'] ?? '') . ' ' . $k, 'UTF-8');
		if ($name === '' && $type === 'text' && (preg_match('/name|اسم/u', $label))) {
			$name = $val;
		}
		if ($type === 'text' && $firstText === '') {
			$firstText = $val;
		}
		if ($type === 'email' && $email === '') {
			$email = $val;
		}
		if ($type === 'tel' && $phone === '') {
			$phone = $val;
		}
		if ($type === 'textarea' && $preview === '') {
			$preview = $val;
		}
	}
	if ($name === '') {
		$name = $firstText !== '' ? $firstText : ($email !== '' ? $email : '—');
	}
	if ($preview === '') {
		$parts = [];
		foreach ($d as $v) {
			$val = trim((string) ($v['value'] ?? ''));
			if ($val !== '' && $val !== $name && ($v['type'] ?? '') !== 'consent') {
				$parts[] = $val;
			}
		}
		$preview = implode(' · ', array_slice($parts, 0, 4));
	}
	return ['name' => $name, 'preview' => $preview, 'email' => $email, 'phone' => $phone, 'data' => $d];
}

function inboxContactStatus($seen)
{
	$seen = (int) $seen;
	return $seen === 0 ? 'new' : ($seen === 2 ? 'done' : 'read');
}

/** أحدث العناصر غير المقروءة (للجرس والرئيسية) */
function inboxLatestUnread($limit = 5)
{
	global $con;
	$items = [];
	try {
		$st = $con->query("SELECT id, first_name, last_name, email, message, date FROM contact WHERE seen = 0 ORDER BY id DESC LIMIT " . (int) $limit);
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
			$items[] = [
				'key' => 'c-' . $r['id'],
				'source' => 'رسالة تواصل',
				'name' => trim(unescapeSafe($r['first_name'] . ' ' . $r['last_name'])) ?: unescapeSafe($r['email']),
				'preview' => mb_substr(strip_tags(unescapeSafe($r['message'])), 0, 90, 'UTF-8'),
				'date' => $r['date'],
			];
		}
	} catch (\Throwable $e) {
	}
	if (inboxFormsReady()) {
		$names = inboxFormNames();
		$st = $con->query("SELECT id, form_id, data, date FROM form_entries WHERE status = 'new' ORDER BY id DESC LIMIT " . (int) $limit);
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
			$s = inboxEntrySummary($r['data']);
			$items[] = [
				'key' => 'f-' . $r['id'],
				'source' => $names[(int) $r['form_id']] ?? 'نموذج',
				'name' => $s['name'],
				'preview' => mb_substr($s['preview'], 0, 90, 'UTF-8'),
				'date' => $r['date'],
			];
		}
	}
	usort($items, function ($a, $b) {
		return strcmp((string) $b['date'], (string) $a['date']);
	});
	return array_slice($items, 0, $limit);
}

/* =====================================================================
   الملاحظات الداخلية + الإسناد + الردود الجاهزة (جداول تُنشأ تلقائياً عند أول استخدام)
   ===================================================================== */
function inboxEnsureTables()
{
	static $done = false;
	global $con, $site;
	if ($done || ($site['inbox_schema'] ?? '') === '1') {
		return $done = true;
	}
	$con->exec("CREATE TABLE IF NOT EXISTS inbox_meta (
		item_key varchar(20) NOT NULL PRIMARY KEY,
		assigned_to int(11) DEFAULT NULL,
		assigned_by int(11) DEFAULT NULL,
		updated datetime DEFAULT NULL,
		KEY assigned_to (assigned_to)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	$con->exec("CREATE TABLE IF NOT EXISTS inbox_notes (
		id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
		item_key varchar(20) NOT NULL,
		admin_id int(11) NOT NULL,
		note text NOT NULL,
		date datetime DEFAULT NULL,
		KEY item_key (item_key)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	$con->exec("CREATE TABLE IF NOT EXISTS inbox_replies (
		id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
		title varchar(190) NOT NULL,
		body text NOT NULL,
		admin_id int(11) DEFAULT NULL,
		date datetime DEFAULT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	saveSetting('inbox_schema', '1');
	return $done = true;
}

/** حسابات لوحة التحكم النشطة [id => name] (للإسناد) */
function inboxAdmins()
{
	static $list = null;
	if ($list !== null) {
		return $list;
	}
	global $con;
	$list = [];
	foreach ($con->query("SELECT id, username, email, role FROM admins WHERE status = 'active' OR status IS NULL ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$n = trim((string) unescapeSafe($r['username']));
		$list[(int) $r['id']] = $n !== '' ? $n : (string) $r['email'];
	}
	return $list;
}

/** بيانات الإسناد وعدد الملاحظات لمجموعة عناصر [key => ['assigned'=>id, 'notes'=>n]] */
function inboxMetaFor($keys)
{
	$out = [];
	if (!$keys) {
		return $out;
	}
	global $con;
	$in = implode(',', array_fill(0, count($keys), '?'));
	$st = $con->prepare("SELECT item_key, assigned_to FROM inbox_meta WHERE item_key IN ($in)");
	$st->execute(array_values($keys));
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$out[$r['item_key']]['assigned'] = (int) $r['assigned_to'];
	}
	$st = $con->prepare("SELECT item_key, COUNT(*) n FROM inbox_notes WHERE item_key IN ($in) GROUP BY item_key");
	$st->execute(array_values($keys));
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$out[$r['item_key']]['notes'] = (int) $r['n'];
	}
	return $out;
}

/** عدد العناصر غير المعالَجة المُسندة لحساب */
function inboxMineCount($adminId)
{
	global $con;
	try {
		$st = $con->prepare("SELECT m.item_key FROM inbox_meta m WHERE m.assigned_to = ?");
		$st->execute([(int) $adminId]);
		$n = 0;
		$c = [];
		$f = [];
		foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $k) {
			if (preg_match('/^c-(\d+)$/', $k, $m)) $c[] = (int) $m[1];
			elseif (preg_match('/^f-(\d+)$/', $k, $m)) $f[] = (int) $m[1];
		}
		if ($c) $n += (int) $con->query('SELECT COUNT(*) FROM contact WHERE seen <> 2 AND id IN (' . implode(',', $c) . ')')->fetchColumn();
		if ($f && inboxFormsReady()) $n += (int) $con->query("SELECT COUNT(*) FROM form_entries WHERE status <> 'done' AND id IN (" . implode(',', $f) . ')')->fetchColumn();
		return $n;
	} catch (\Throwable $e) {
		return 0;
	}
}
