<?php
/**
 * أدوات المحتوى المشتركة للمقالات والصفحات والخدمات والأعمال (دوال فقط، يُحمَّل دائماً من functions.php):
 *  - التحويل عند تغيير الرابط: جدول slug_redirects (النوع + الرابط القديم ← الجديد). صفحة العرض التي لا تجد العنصر
 *    تستدعي contentRedirectIfMoved() فتحوّل 301 للرابط الحالي.
 *  - المراجعات: جدول content_revisions — لقطة قبل كل تعديل يغيّر النص (آخر 25 لكل عنصر).
 *  - سلة المحذوفات: الحذف يضع status = 'trash' ويحفظ الحالة السابقة في content_trash؛ الاستعادة تعيدها، والحذف النهائي
 *    يزيل الصف وملفاته. ما مضى عليه 30 يوماً يُحذف نهائياً تلقائياً (contentTrashAutoPurge من لوحة التحكم، مرة يومياً).
 *  - التكرار والإجراءات الجماعية (abma/api/content.php).
 * كل الاستعلامات العامة تشترط status = 'active' فلا يظهر المحذوف/المجدول/بانتظار المراجعة للزوار.
 */

define('CONTENT_REVISIONS_KEEP', 25);
define('CONTENT_TRASH_DAYS', 30);

/** تعريف أنواع المحتوى المدعومة: مفتاح = اسم الجدول. */
function contentTypes()
{
	return [
		'blogs'     => ['route' => 'blog',      'label' => 'المقالات',     'one' => 'مقال',  'dir' => 'blogs',     'admin' => 'blogs',     'files' => ['image', 'image_en'], 'module' => 'blogs'],
		'pages'     => ['route' => 'page',      'label' => 'الصفحات',      'one' => 'صفحة',  'dir' => '',          'admin' => 'pages',     'files' => [],                    'module' => 'pages'],
		'services'  => ['route' => 'service',   'label' => 'الخدمات',      'one' => 'خدمة',  'dir' => 'services',  'admin' => 'services',  'files' => ['image'],             'module' => 'services'],
		'portfolio' => ['route' => 'portfolio', 'label' => 'معرض الأعمال', 'one' => 'عمل',   'dir' => 'portfolio', 'admin' => 'portfolio', 'files' => ['image'],             'module' => 'portfolio'],
	];
}

function contentType($table)
{
	$t = contentTypes();
	return $t[$table] ?? null;
}

/** يجهّز الجداول مرة واحدة (علامة settings.content_tools_schema). */
function contentToolsEnsure()
{
	global $con, $site;
	static $done = null;
	if ($done !== null) return $done;
	if (!empty($site['content_tools_schema']) && (int) $site['content_tools_schema'] >= 1) return $done = true;
	try {
		$con->exec("CREATE TABLE IF NOT EXISTS `slug_redirects` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`type` varchar(20) NOT NULL,
			`old_slug` varchar(255) NOT NULL,
			`new_slug` varchar(255) NOT NULL,
			`hits` int(11) NOT NULL DEFAULT 0,
			`created_at` datetime NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `type_old` (`type`, `old_slug`(190))
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$con->exec("CREATE TABLE IF NOT EXISTS `content_revisions` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`type` varchar(20) NOT NULL,
			`item_id` int(11) NOT NULL,
			`admin_id` int(11) DEFAULT NULL,
			`name` varchar(255) DEFAULT NULL,
			`name_en` varchar(255) DEFAULT NULL,
			`description` longtext DEFAULT NULL,
			`description_en` longtext DEFAULT NULL,
			`tags` text DEFAULT NULL,
			`tags_en` varchar(255) DEFAULT NULL,
			`created_at` datetime NOT NULL,
			PRIMARY KEY (`id`),
			KEY `type_item` (`type`, `item_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$con->exec("CREATE TABLE IF NOT EXISTS `content_trash` (
			`type` varchar(20) NOT NULL,
			`item_id` int(11) NOT NULL,
			`prev_status` varchar(30) DEFAULT NULL,
			`deleted_by` int(11) DEFAULT NULL,
			`deleted_at` datetime NOT NULL,
			PRIMARY KEY (`type`, `item_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		saveSetting('content_tools_schema', '1');
		$site['content_tools_schema'] = '1';
		return $done = true;
	} catch (Exception $e) {
		return $done = false;
	}
}

/** شرط SQL يستبعد المحذوف (للوحة التحكم). */
function contentNotTrashSql()
{
	return "(status IS NULL OR status != 'trash')";
}

/* ------------------------------------------------------------------ */
/* التحويل عند تغيير الرابط                                           */
/* ------------------------------------------------------------------ */

/** يُستدعى بعد حفظ عنصر تغيّر رابطه: يسجّل old ← new ويحدّث أي تحويل قديم يشير لـ old. */
function contentSlugChanged($table, $oldSlug, $newSlug)
{
	global $con;
	$oldSlug = (string) $oldSlug;
	$newSlug = (string) $newSlug;
	if ($oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug || !contentType($table) || !contentToolsEnsure()) return;
	try {
		// الرابط الجديد صار مستخدماً: لا تحويل منه
		$con->prepare("DELETE FROM slug_redirects WHERE type = ? AND old_slug = ?")->execute([$table, $newSlug]);
		// سلسلة: أ ← ب ثم ب ← ج  ⇒  أ ← ج
		$con->prepare("UPDATE slug_redirects SET new_slug = ? WHERE type = ? AND new_slug = ?")->execute([$newSlug, $table, $oldSlug]);
		$con->prepare("INSERT INTO slug_redirects (type, old_slug, new_slug, created_at) VALUES (?, ?, ?, ?)
			ON DUPLICATE KEY UPDATE new_slug = VALUES(new_slug)")->execute([$table, $oldSlug, $newSlug, date('Y-m-d H:i:s')]);
	} catch (Exception $e) {
	}
}

/** صفحة العرض لم تجد العنصر: إن كان الرابط قديماً لعنصر منشور، حوّل 301 وأنهِ الطلب. */
function contentRedirectIfMoved($table, $slug)
{
	global $con;
	$slug = (string) $slug;
	$type = contentType($table);
	if ($slug === '' || !$type || !contentToolsEnsure()) return;
	try {
		$st = $con->prepare("SELECT id, new_slug FROM slug_redirects WHERE type = ? AND old_slug = ? LIMIT 1");
		$st->execute([$table, $slug]);
		$r = $st->fetch(PDO::FETCH_ASSOC);
		if (!$r) return;
		$ok = $con->prepare("SELECT id FROM `$table` WHERE slug = ? AND status = 'active' LIMIT 1");
		$ok->execute([$r['new_slug']]);
		if (!$ok->fetch()) return;
		$con->prepare("UPDATE slug_redirects SET hits = hits + 1 WHERE id = ?")->execute([(int) $r['id']]);
	} catch (Exception $e) {
		return;
	}
	$url = routeUrl($type['route'], $r['new_slug']);
	if (!empty($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) $url .= '?lang=' . $_GET['lang'];
	header('Location: ' . $url, true, 301);
	exit;
}

/* ------------------------------------------------------------------ */
/* المراجعات                                                           */
/* ------------------------------------------------------------------ */

function contentRevisionSave($table, array $old, array $new)
{
	global $con;
	if (!contentType($table) || !contentToolsEnsure() || empty($old['id'])) return false;
	$fields = ['name', 'name_en', 'description', 'description_en', 'tags', 'tags_en'];
	$changed = false;
	foreach ($fields as $f) {
		if (!array_key_exists($f, $new)) continue;
		if ((string) ($old[$f] ?? '') !== (string) ($new[$f] ?? '')) { $changed = true; break; }
	}
	if (!$changed) return false;
	try {
		$st = $con->prepare("INSERT INTO content_revisions (type, item_id, admin_id, name, name_en, description, description_en, tags, tags_en, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
		$st->execute([
			$table, (int) $old['id'], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
			$old['name'] ?? null, $old['name_en'] ?? null, $old['description'] ?? null, $old['description_en'] ?? null,
			$old['tags'] ?? null, $old['tags_en'] ?? null, date('Y-m-d H:i:s'),
		]);
		$keep = $con->prepare("SELECT id FROM content_revisions WHERE type = ? AND item_id = ? ORDER BY id DESC LIMIT " . (int) CONTENT_REVISIONS_KEEP . ", 1000");
		$keep->execute([$table, (int) $old['id']]);
		$drop = $keep->fetchAll(PDO::FETCH_COLUMN);
		if ($drop) $con->exec("DELETE FROM content_revisions WHERE id IN (" . implode(',', array_map('intval', $drop)) . ")");
		return true;
	} catch (Exception $e) {
		return false;
	}
}

function contentRevisionsList($table, $itemId)
{
	global $con;
	if (!contentType($table) || !contentToolsEnsure()) return [];
	try {
		$st = $con->prepare("SELECT r.id, r.name, r.created_at, CHAR_LENGTH(r.description) AS len, a.username AS admin_name
			FROM content_revisions r LEFT JOIN admins a ON a.id = r.admin_id WHERE r.type = ? AND r.item_id = ? ORDER BY r.id DESC LIMIT " . (int) CONTENT_REVISIONS_KEEP);
		$st->execute([$table, (int) $itemId]);
		return $st->fetchAll(PDO::FETCH_ASSOC);
	} catch (Exception $e) {
		return [];
	}
}

function contentRevisionGet($table, $revId)
{
	global $con;
	if (!contentType($table) || !contentToolsEnsure()) return null;
	try {
		$st = $con->prepare("SELECT * FROM content_revisions WHERE id = ? AND type = ? LIMIT 1");
		$st->execute([(int) $revId, $table]);
		return $st->fetch(PDO::FETCH_ASSOC) ?: null;
	} catch (Exception $e) {
		return null;
	}
}

function contentRevisionsDelete($table, $itemId)
{
	global $con;
	if (!contentToolsEnsure()) return;
	try {
		$con->prepare("DELETE FROM content_revisions WHERE type = ? AND item_id = ?")->execute([$table, (int) $itemId]);
	} catch (Exception $e) {
	}
}

/* ------------------------------------------------------------------ */
/* سلة المحذوفات                                                      */
/* ------------------------------------------------------------------ */

function contentTrash($table, $id)
{
	global $con;
	if (!contentType($table) || !contentToolsEnsure()) return false;
	try {
		$st = $con->prepare("SELECT id, status FROM `$table` WHERE id = ? LIMIT 1");
		$st->execute([(int) $id]);
		$row = $st->fetch(PDO::FETCH_ASSOC);
		if (!$row) return false;
		if ($row['status'] === 'trash') return true;
		$con->prepare("REPLACE INTO content_trash (type, item_id, prev_status, deleted_by, deleted_at) VALUES (?, ?, ?, ?, ?)")
			->execute([$table, (int) $id, $row['status'], isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, date('Y-m-d H:i:s')]);
		$con->prepare("UPDATE `$table` SET status = 'trash' WHERE id = ? LIMIT 1")->execute([(int) $id]);
		if ($table === 'blogs' && function_exists('blogsScheduleRefresh')) blogsScheduleRefresh();
		if (function_exists('do_action')) do_action('ojuba_content_trashed', $table, (int) $id);
		return true;
	} catch (Exception $e) {
		return false;
	}
}

function contentRestore($table, $id)
{
	global $con;
	if (!contentType($table) || !contentToolsEnsure()) return false;
	try {
		$st = $con->prepare("SELECT prev_status FROM content_trash WHERE type = ? AND item_id = ? LIMIT 1");
		$st->execute([$table, (int) $id]);
		$prev = $st->fetchColumn();
		$prev = ($prev && $prev !== 'trash') ? $prev : 'disabled';
		$con->prepare("UPDATE `$table` SET status = ? WHERE id = ? AND status = 'trash' LIMIT 1")->execute([$prev, (int) $id]);
		$con->prepare("DELETE FROM content_trash WHERE type = ? AND item_id = ?")->execute([$table, (int) $id]);
		if ($table === 'blogs' && function_exists('blogsScheduleRefresh')) blogsScheduleRefresh();
		return true;
	} catch (Exception $e) {
		return false;
	}
}

/** حذف نهائي: الصف + ملفاته + مراجعاته وتحويلاته. لا يعمل إلا على عنصر داخل السلة. */
function contentPurge($table, $id)
{
	global $con;
	$type = contentType($table);
	if (!$type || !contentToolsEnsure()) return false;
	try {
		$st = $con->prepare("SELECT * FROM `$table` WHERE id = ? AND status = 'trash' LIMIT 1");
		$st->execute([(int) $id]);
		$row = $st->fetch(PDO::FETCH_ASSOC);
		if (!$row) return false;
		$dir = getpath() . 'files/' . $type['dir'] . '/';
		if ($type['dir'] !== '') {
			$files = [];
			foreach ($type['files'] as $col) if (!empty($row[$col])) $files[] = $row[$col];
			if ($table === 'portfolio') {
				foreach (['gallery', 'gallery_en'] as $g) {
					if (!empty($row[$g]) && function_exists('portfolioGalleryList')) $files = array_merge($files, portfolioGalleryList($row[$g]));
				}
			}
			foreach (array_unique($files) as $f) {
				$f = basename((string) $f);
				if ($f !== '' && contentFileUnused($table, $f, (int) $id) && is_file($dir . $f)) @unlink($dir . $f);
			}
		}
		$con->prepare("DELETE FROM `$table` WHERE id = ? LIMIT 1")->execute([(int) $id]);
		$con->prepare("DELETE FROM content_trash WHERE type = ? AND item_id = ?")->execute([$table, (int) $id]);
		contentRevisionsDelete($table, $id);
		if (!empty($row['slug'])) {
			$con->prepare("DELETE FROM slug_redirects WHERE type = ? AND new_slug = ?")->execute([$table, $row['slug']]);
		}
		if (function_exists('do_action')) do_action('ojuba_content_deleted', $table, (int) $id);
		return true;
	} catch (Exception $e) {
		return false;
	}
}

/** هل الملف غير مستخدم في عنصر آخر من نفس الجدول؟ (النسخ المكرّرة قد تشترك بملف قديم) */
function contentFileUnused($table, $file, $exceptId)
{
	global $con;
	$type = contentType($table);
	foreach ($type['files'] as $col) {
		try {
			$st = $con->prepare("SELECT id FROM `$table` WHERE `$col` = ? AND id != ? LIMIT 1");
			$st->execute([$file, (int) $exceptId]);
			if ($st->fetch()) return false;
		} catch (Exception $e) {
		}
	}
	return true;
}

/** العناصر داخل السلة لكل الأنواع (للعرض). */
function contentTrashList()
{
	global $con;
	if (!contentToolsEnsure()) return [];
	$out = [];
	foreach (contentTypes() as $table => $t) {
		try {
			$st = $con->query("SELECT x.id, x.name, x.name_en, x.slug, t.deleted_at, t.prev_status, a.username AS deleted_by
				FROM `$table` x JOIN content_trash t ON t.type = " . $con->quote($table) . " AND t.item_id = x.id
				LEFT JOIN admins a ON a.id = t.deleted_by WHERE x.status = 'trash'");
			foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
				$r['type'] = $table;
				$r['type_label'] = $t['one'];
				$out[] = $r;
			}
		} catch (Exception $e) {
		}
	}
	usort($out, function ($a, $b) { return strcmp($b['deleted_at'], $a['deleted_at']); });
	return $out;
}

function contentTrashCount()
{
	global $con, $site;
	if (empty($site['content_tools_schema'])) return 0;
	try {
		return (int) $con->query("SELECT COUNT(*) FROM content_trash")->fetchColumn();
	} catch (Exception $e) {
		return 0;
	}
}

/** حذف ما مضى عليه CONTENT_TRASH_DAYS نهائياً — مرة يومياً على الأكثر. */
function contentTrashAutoPurge()
{
	global $con, $site;
	if (empty($site['content_tools_schema'])) return;
	$last = (int) ($site['trash_purge_at'] ?? 0);
	if ($last > time() - 86400) return;
	saveSetting('trash_purge_at', (string) time());
	$site['trash_purge_at'] = (string) time();
	try {
		$st = $con->prepare("SELECT type, item_id FROM content_trash WHERE deleted_at < ? LIMIT 200");
		$st->execute([date('Y-m-d H:i:s', time() - CONTENT_TRASH_DAYS * 86400)]);
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) contentPurge($r['type'], $r['item_id']);
	} catch (Exception $e) {
	}
}

/* ------------------------------------------------------------------ */
/* التكرار والإجراءات الجماعية                                         */
/* ------------------------------------------------------------------ */

/** ينسخ عنصراً كمسودة (مخفي) بنسخ مستقلة من صوره. يُعيد رقم النسخة أو 0. */
function contentDuplicate($table, $id)
{
	global $con;
	$type = contentType($table);
	if (!$type) return 0;
	try {
		$st = $con->prepare("SELECT * FROM `$table` WHERE id = ? LIMIT 1");
		$st->execute([(int) $id]);
		$row = $st->fetch(PDO::FETCH_ASSOC);
		if (!$row || $row['status'] === 'trash') return 0;
		unset($row['id']);
		$suffix = ' (نسخة)';
		if (isset($row['name']) && $row['name'] !== '') $row['name'] = mb_substr($row['name'], 0, 240) . $suffix;
		if (isset($row['name_en']) && $row['name_en'] !== '') $row['name_en'] = mb_substr($row['name_en'], 0, 240) . ' (copy)';
		if (array_key_exists('slug', $row)) {
			$row['slug'] = ojubaUniqueSlug($table, ((string) $row['slug'] !== '' ? $row['slug'] . '-copy' : ''), [$row['name'] ?? '', $row['name_en'] ?? ''], 0);
		}
		$row['status'] = 'disabled';
		foreach (['views' => 0, 'featured' => 0, 'publish_at' => null] as $k => $v) if (array_key_exists($k, $row)) $row[$k] = $v;
		if (array_key_exists('date', $row)) $row['date'] = date('Y-m-d H:i:s');
		if (array_key_exists('last_update', $row)) $row['last_update'] = null;
		// نسخ الملفات حتى لا يحذف حذفُ أحدهما صورةَ الآخر
		if ($type['dir'] !== '') {
			$dir = getpath() . 'files/' . $type['dir'] . '/';
			$copy = function ($f) use ($dir) {
				$f = basename((string) $f);
				if ($f === '' || !is_file($dir . $f)) return $f;
				$ext = pathinfo($f, PATHINFO_EXTENSION);
				$n = pathinfo($f, PATHINFO_FILENAME) . '-c' . bin2hex(random_bytes(3)) . ($ext !== '' ? '.' . $ext : '');
				return @copy($dir . $f, $dir . $n) ? $n : $f;
			};
			foreach ($type['files'] as $col) if (!empty($row[$col])) $row[$col] = $copy($row[$col]);
			if ($table === 'portfolio') {
				foreach (['gallery', 'gallery_en'] as $g) {
					if (!empty($row[$g]) && function_exists('portfolioGalleryList')) {
						$row[$g] = json_encode(array_map($copy, portfolioGalleryList($row[$g])), JSON_UNESCAPED_UNICODE);
					}
				}
			}
		}
		$cols = array_keys($row);
		$sql = "INSERT INTO `$table` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
		$con->prepare($sql)->execute(array_values($row));
		$newId = (int) $con->lastInsertId();
		if ($newId && function_exists('do_action')) do_action('ojuba_content_duplicated', $table, (int) $id, $newId);
		return $newId;
	} catch (Exception $e) {
		return 0;
	}
}

/** تغيير حالة مجموعة عناصر: publish | hide | trash | restore | purge */
function contentBulk($table, array $ids, $op)
{
	global $con;
	if (!contentType($table)) return 0;
	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	$n = 0;
	foreach (array_slice($ids, 0, 500) as $id) {
		try {
			if ($op === 'publish' || $op === 'hide') {
				$st = $con->prepare("UPDATE `$table` SET status = ? WHERE id = ? AND status != 'trash' LIMIT 1");
				$st->execute([$op === 'publish' ? 'active' : 'disabled', $id]);
				$n += $st->rowCount();
			} elseif ($op === 'trash') {
				$n += contentTrash($table, $id) ? 1 : 0;
			} elseif ($op === 'restore') {
				$n += contentRestore($table, $id) ? 1 : 0;
			} elseif ($op === 'purge') {
				$n += contentPurge($table, $id) ? 1 : 0;
			}
		} catch (Exception $e) {
		}
	}
	if ($table === 'blogs' && function_exists('blogsScheduleRefresh')) blogsScheduleRefresh();
	return $n;
}
