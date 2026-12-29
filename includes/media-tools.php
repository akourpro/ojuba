<?php
/**
 * أدوات مكتبة الوسائط (دوال فقط، يُحمَّل دائماً من functions.php):
 *  - النص البديل: عمود media.alt يُستخدم تلقائياً عند إدراج الصورة في المحرر.
 *  - «غير مستخدمة»: mediaFileUsed() تبحث عن اسم الملف في المحتوى والإعدادات وصفحات الهبوط.
 *  - تحويل الصور الحالية إلى WebP دفعات: mediaWebpCandidates() + mediaWebpConvertOne() — يحدّث عمود الصورة
 *    ويستبدل الرابط داخل النصوص، ويُبقي الملف الأصلي (قد يستخدمه رابط خارجي أو قالب).
 */

/** أعمدة الصور في جداول المحتوى: جدول => [مجلد داخل files/, [أعمدة]] */
function mediaImageColumns()
{
	return [
		'blogs'        => ['blogs', ['image', 'image_en']],
		'services'     => ['services', ['image']],
		'portfolio'    => ['portfolio', ['image']],
		'team'         => ['team', ['image']],
		'testimonials' => ['testimonials', ['image']],
		'clients'      => ['clients', ['logo']],
		'certificates' => ['certificates', ['image']],
		'media'        => ['media', ['filename']],
	];
}

/** النصوص التي قد تحوي روابط صور: جدول => [أعمدة] */
function mediaTextColumns()
{
	return [
		'blogs'         => ['description', 'description_en'],
		'pages'         => ['description', 'description_en'],
		'services'      => ['description', 'description_en'],
		'portfolio'     => ['description', 'description_en', 'gallery', 'gallery_en'],
		'team'          => ['bio', 'bio_en'],
		'landing_pages' => ['sections', 'settings'],
		'settings'      => ['value'],
	];
}

function mediaToolsEnsure()
{
	global $con, $site;
	static $done = null;
	if ($done !== null) return $done;
	if (!empty($site['media_tools_schema'])) return $done = true;
	try {
		try {
			$con->exec("ALTER TABLE `media` ADD COLUMN `alt` varchar(255) DEFAULT NULL AFTER `original_name`");
		} catch (Exception $e) {
			if (stripos($e->getMessage(), 'duplicate column') === false) throw $e;
		}
		saveSetting('media_tools_schema', '1');
		$site['media_tools_schema'] = '1';
		return $done = true;
	} catch (Exception $e) {
		return $done = false;
	}
}

/** أعمدة موجودة فعلاً (الجداول الاختيارية قد لا تكون مُنشأة). */
function mediaExistingColumns($table, array $cols)
{
	global $con;
	static $cache = [];
	if (!isset($cache[$table])) {
		$cache[$table] = [];
		try {
			foreach ($con->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $c) $cache[$table][] = $c['Field'];
		} catch (Exception $e) {
		}
	}
	return array_values(array_intersect($cols, $cache[$table]));
}

/** هل اسم الملف مذكور في أي محتوى أو إعداد؟ */
function mediaFileUsed($filename)
{
	global $con;
	$filename = (string) $filename;
	if ($filename === '') return false;
	$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filename) . '%';
	foreach (mediaTextColumns() as $table => $cols) {
		$cols = mediaExistingColumns($table, $cols);
		if (!$cols) continue;
		$where = implode(' OR ', array_map(function ($c) { return "`$c` LIKE ?"; }, $cols));
		try {
			$st = $con->prepare("SELECT 1 FROM `$table` WHERE $where LIMIT 1");
			$st->execute(array_fill(0, count($cols), $like));
			if ($st->fetch()) return true;
		} catch (Exception $e) {
		}
	}
	foreach (mediaImageColumns() as $table => [$dir, $cols]) {
		if ($table === 'media') continue;
		$cols = mediaExistingColumns($table, $cols);
		foreach ($cols as $c) {
			try {
				$st = $con->prepare("SELECT 1 FROM `$table` WHERE `$c` = ? LIMIT 1");
				$st->execute([$filename]);
				if ($st->fetch()) return true;
			} catch (Exception $e) {
			}
		}
	}
	return false;
}

/** قائمة صور JPG/PNG قابلة للتحويل (جدول، عمود، معرّف، مجلد، ملف). */
function mediaWebpCandidates($limit = 5000)
{
	global $con;
	$out = [];
	foreach (mediaImageColumns() as $table => [$dir, $cols]) {
		$cols = mediaExistingColumns($table, $cols);
		foreach ($cols as $c) {
			try {
				$st = $con->query("SELECT id, `$c` AS f FROM `$table` WHERE `$c` REGEXP '\\\\.(jpe?g|png)$' ORDER BY id");
				foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
					$f = basename((string) $r['f']);
					if ($f !== '' && is_file(getpath() . 'files/' . $dir . '/' . $f)) {
						$out[] = ['t' => $table, 'c' => $c, 'id' => (int) $r['id'], 'd' => $dir, 'f' => $f];
						if (count($out) >= $limit) return $out;
					}
				}
			} catch (Exception $e) {
			}
		}
	}
	return $out;
}

/** يحوّل صورة واحدة ويحدّث كل المراجع إليها. يُعيد [ok, saved_bytes, message]. */
function mediaWebpConvertOne(array $c)
{
	global $con;
	if (!function_exists('imagewebp')) return [false, 0, 'الاستضافة لا تدعم WebP'];
	$map = mediaImageColumns();
	if (!isset($map[$c['t']]) || $map[$c['t']][0] !== $c['d'] || !in_array($c['c'], $map[$c['t']][1], true)) return [false, 0, 'مدخل غير صالح'];
	$dir = getpath() . 'files/' . $c['d'] . '/';
	$f = basename((string) $c['f']);
	$src = $dir . $f;
	if (!is_file($src)) return [false, 0, 'الملف غير موجود'];
	$new = preg_replace('/\.(jpe?g|png)$/i', '.webp', $f);
	if ($new === $f) return [false, 0, 'ليست JPG/PNG'];
	$dst = $dir . $new;
	if (!is_file($dst)) {
		$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
		$img = $ext === 'png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src);
		if (!$img) return [false, 0, 'تعذّرت قراءة الصورة'];
		if ($ext === 'png') {
			if (function_exists('imagepalettetotruecolor')) @imagepalettetotruecolor($img);
			imagealphablending($img, true);
			imagesavealpha($img, true);
		}
		$ok = @imagewebp($img, $dst, 80);
		imagedestroy($img);
		if (!$ok || !is_file($dst) || filesize($dst) === 0) { @unlink($dst); return [false, 0, 'فشل التحويل']; }
		if (filesize($dst) >= filesize($src)) { @unlink($dst); return [false, 0, 'WebP ليست أصغر — بقيت الصورة كما هي']; }
	}
	$saved = max(0, filesize($src) - filesize($dst));
	try {
		$con->prepare("UPDATE `{$c['t']}` SET `{$c['c']}` = ? WHERE id = ? AND `{$c['c']}` = ? LIMIT 1")->execute([$new, (int) $c['id'], $f]);
		if ($c['t'] === 'media') {
			$con->prepare("UPDATE media SET mime_type = 'image/webp', size = ? WHERE id = ? LIMIT 1")->execute([filesize($dst), (int) $c['id']]);
		}
		$oldRef = 'files/' . $c['d'] . '/' . $f;
		$newRef = 'files/' . $c['d'] . '/' . $new;
		foreach (mediaTextColumns() as $table => $cols) {
			$cols = mediaExistingColumns($table, $cols);
			foreach ($cols as $col) {
				$con->prepare("UPDATE `$table` SET `$col` = REPLACE(`$col`, ?, ?) WHERE `$col` LIKE ?")->execute([$oldRef, $newRef, '%' . $oldRef . '%']);
				if ($c['t'] === 'portfolio' && strpos($col, 'gallery') === 0) {
					$con->prepare("UPDATE `$table` SET `$col` = REPLACE(`$col`, ?, ?) WHERE `$col` LIKE ?")->execute(['"' . $f . '"', '"' . $new . '"', '%"' . $f . '"%']);
				}
			}
		}
	} catch (Exception $e) {
		return [false, 0, 'تعذّر تحديث قاعدة البيانات'];
	}
	return [true, $saved, ''];
}
