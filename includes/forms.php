<?php
/**
 * باني النماذج (forms) — المنطق المشترك بين لوحة التحكم والموقع العام.
 * يُحمَّل دائماً من نهاية includes/functions.php (ملف صغير ودوال فقط، بلا أي تنفيذ عند التحميل).
 *
 * الاستخدام بالموقع:
 *   - داخل أي محتوى غني (صفحة/مقال/خدمة/عمل): الكود المختصر [form:slug]
 *   - داخل أي ملف Twig: {{ form('slug') }}
 *   - رابط مستقل: site.com/f/slug
 * الإرسال: api/form.php (multipart) عبر js/ojuba-forms.js، والتنسيق المحايد css/ojuba-forms.css.
 */

/** أنواع الحقول المدعومة: النوع => [عربي, إنجليزي, هل يملك خيارات] */
function formFieldTypes()
{
	return [
		'text'     => ['نص قصير', 'Short text', false],
		'email'    => ['بريد إلكتروني', 'Email', false],
		'tel'      => ['رقم جوال', 'Phone', false],
		'number'   => ['رقم', 'Number', false],
		'url'      => ['رابط', 'URL', false],
		'textarea' => ['نص طويل', 'Long text', false],
		'select'   => ['قائمة منسدلة', 'Dropdown', true],
		'radio'    => ['اختيار واحد', 'Single choice', true],
		'checkbox' => ['اختيار متعدد', 'Multiple choice', true],
		'date'     => ['تاريخ', 'Date', false],
		'file'     => ['ملف مرفق', 'File upload', false],
		'consent'  => ['موافقة (مربع اختيار)', 'Consent checkbox', false],
		'heading'  => ['عنوان فاصل', 'Section heading', false],
		'step'     => ['فاصل خطوة', 'Step break', false],
	];
}

/** أنواع لا تحمل قيمة (عرض فقط) */
function formLayoutTypes()
{
	return ['heading', 'step'];
}

/** امتدادات المرفقات المسموحة => أنواع MIME المقبولة لها */
function formAllowedUploads()
{
	return [
		'jpg'  => ['image/jpeg'],
		'jpeg' => ['image/jpeg'],
		'png'  => ['image/png'],
		'webp' => ['image/webp'],
		'gif'  => ['image/gif'],
		'pdf'  => ['application/pdf'],
		'doc'  => ['application/msword', 'application/octet-stream'],
		'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
		'xls'  => ['application/vnd.ms-excel', 'application/octet-stream'],
		'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
		'txt'  => ['text/plain'],
		'zip'  => ['application/zip', 'application/x-zip-compressed'],
	];
}

function formsTableExists()
{
	static $exists = null;
	if ($exists !== null) {
		return $exists;
	}
	global $con;
	try {
		$chk = $con->query("SHOW TABLES LIKE 'form_entries'");
		$exists = $chk && $chk->rowCount() > 0;
	} catch (Exception $e) {
		$exists = false;
	}
	return $exists;
}

function formsRequireModule()
{
	if (!moduleEnabled('forms')) {
		sweet("error", "الوحدة غير مفعّلة", "وحدة باني النماذج غير مفعّلة حالياً لهذا القالب. يمكنك تفعيلها من صفحة الإضافات.", "addons");
		exit;
	}
}

/** لغة الزائر الحالية (ar|en) */
function formsLang()
{
	global $language;
	$l = $language ?? ($_COOKIE['lang'] ?? 'ar');
	return $l === 'en' ? 'en' : 'ar';
}

/** يختار النص حسب اللغة مع رجوع للعربي */
function formPick($ar, $en, $lang = null)
{
	$lang = $lang ?: formsLang();
	if ($lang === 'en' && trim((string) $en) !== '') {
		return (string) $en;
	}
	// عربي فارغ وإنجليزي موجود: اعرض الإنجليزي بدل الفراغ
	if (trim((string) $ar) === '' && trim((string) $en) !== '') {
		return (string) $en;
	}
	return (string) $ar;
}

/** نص نظيف: بلا وسوم، مقصوص */
function formClean($v, $max = 500)
{
	$v = trim(strip_tags((string) $v));
	$v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v);
	return mb_substr($v, 0, $max, 'UTF-8');
}

/** slug آمن: أحرف لاتينية/عربية وأرقام وشرطة (عبر ojubaSlug إن وُجدت) */
function formSlug($v)
{
	if (function_exists('ojubaSlug')) {
		return trim(mb_substr(ojubaSlug($v), 0, 120, 'UTF-8'), '-');
	}
	$v = strtolower(trim((string) $v));
	$v = preg_replace('/[^a-z0-9-]+/', '-', $v);
	return trim(preg_replace('/-+/', '-', $v), '-');
}

/** يطبّع مصفوفة الحقول القادمة من الباني (JSON) */
function formsSanitizeFields($fields)
{
	$types = formFieldTypes();
	$out = [];
	$used = [];
	if (!is_array($fields)) {
		return $out;
	}
	foreach ($fields as $f) {
		if (!is_array($f)) {
			continue;
		}
		$type = isset($types[$f['type'] ?? '']) ? $f['type'] : 'text';
		$key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($f['key'] ?? '')));
		if ($key === '' || isset($used[$key])) {
			$key = 'f' . substr(bin2hex(random_bytes(4)), 0, 6);
		}
		$used[$key] = true;
		$item = [
			'key'            => $key,
			'type'           => $type,
			'label'          => formClean($f['label'] ?? '', 200),
			'label_en'       => formClean($f['label_en'] ?? '', 200),
			'placeholder'    => formClean($f['placeholder'] ?? '', 200),
			'placeholder_en' => formClean($f['placeholder_en'] ?? '', 200),
			'help'           => formClean($f['help'] ?? '', 400),
			'help_en'        => formClean($f['help_en'] ?? '', 400),
			'required'       => !empty($f['required']) && !in_array($type, formLayoutTypes(), true),
			'width'          => (($f['width'] ?? 'full') === 'half' && !in_array($type, ['textarea', 'heading', 'step', 'checkbox', 'radio', 'consent'], true)) ? 'half' : 'full',
			'options'        => [],
			'cond'           => null,
		];
		// شرط الظهور: يعتمد على حقل سابق فقط
		$c = $f['cond'] ?? null;
		if (is_array($c) && $type !== 'step') {
			$src = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($c['field'] ?? '')));
			$op = in_array($c['op'] ?? '', ['is', 'not', 'filled', 'empty'], true) ? $c['op'] : 'is';
			if ($src !== '' && isset($used[$src]) && $src !== $key) {
				$item['cond'] = ['field' => $src, 'op' => $op, 'value' => formClean($c['value'] ?? '', 200)];
			}
		}
		if (!empty($types[$type][2]) && !empty($f['options']) && is_array($f['options'])) {
			foreach ($f['options'] as $o) {
				$ar = formClean(is_array($o) ? ($o['ar'] ?? '') : $o, 200);
				$en = formClean(is_array($o) ? ($o['en'] ?? '') : '', 200);
				if ($ar !== '' || $en !== '') {
					$item['options'][] = ['ar' => $ar !== '' ? $ar : $en, 'en' => $en];
				}
			}
		}
		if ($item['label'] === '' && $item['label_en'] === '') {
			$item['label'] = $types[$type][0];
		}
		$out[] = $item;
	}
	return array_slice($out, 0, 60);
}

/** يطبّع إعدادات النموذج */
function formsSanitizeSettings($s)
{
	$s = is_array($s) ? $s : [];
	$emails = [];
	foreach (preg_split('/[\s,;]+/', (string) ($s['notify'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $e) {
		if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
			$emails[] = strtolower($e);
		}
	}
	$redirect = trim((string) ($s['redirect'] ?? ''));
	if ($redirect !== '' && !preg_match('#^(https?://|/)#i', $redirect)) {
		$redirect = '';
	}
	return [
		'submit'            => formClean($s['submit'] ?? '', 80),
		'submit_en'         => formClean($s['submit_en'] ?? '', 80),
		'success'           => formClean($s['success'] ?? '', 600),
		'success_en'        => formClean($s['success_en'] ?? '', 600),
		'redirect'          => mb_substr($redirect, 0, 400),
		'notify'            => implode(', ', array_unique(array_slice($emails, 0, 10))),
		'notify_wa'         => !empty($s['notify_wa']),
		'autoreply'         => !empty($s['autoreply']),
		'autoreply_subject' => formClean($s['autoreply_subject'] ?? '', 200),
		'autoreply_body'    => formClean($s['autoreply_body'] ?? '', 4000),
		'list_id'           => (int) ($s['list_id'] ?? 0),
		'max_entries'       => max(0, (int) ($s['max_entries'] ?? 0)),
		'close_at'          => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) ($s['close_at'] ?? '')) ? (string) $s['close_at'] : '',
		'closed'            => formClean($s['closed'] ?? '', 600),
		'closed_en'         => formClean($s['closed_en'] ?? '', 600),
		'step_next'         => formClean($s['step_next'] ?? '', 60),
		'step_next_en'      => formClean($s['step_next_en'] ?? '', 60),
	];
}

/** هل النموذج مغلق (تاريخ إغلاق أو حد ردود)؟ يُعيد '' أو سبب الإغلاق (date|limit) */
function formClosedReason($form)
{
	$s = $form['settings'] ?? [];
	if (!empty($s['close_at'])) {
		$ts = strtotime(str_replace('T', ' ', $s['close_at']));
		if ($ts && time() >= $ts) {
			return 'date';
		}
	}
	if (!empty($s['max_entries'])) {
		global $con;
		try {
			$st = $con->prepare('SELECT COUNT(*) FROM form_entries WHERE form_id = ?');
			$st->execute([(int) $form['id']]);
			if ((int) $st->fetchColumn() >= (int) $s['max_entries']) {
				return 'limit';
			}
		} catch (\Throwable $e) {
		}
	}
	return '';
}

/** هل الحقل ظاهر وفق شرطه؟ $raw = القيم الخام المرسلة، $visible = خريطة ظهور الحقول السابقة */
function formCondMet($f, $raw, $visible, $byKey)
{
	$c = $f['cond'] ?? null;
	if (!$c) {
		return true;
	}
	$src = $c['field'];
	if (empty($visible[$src]) || !isset($byKey[$src])) {
		return false;
	}
	$sf = $byKey[$src];
	$v = $raw[$src] ?? '';
	$vals = is_array($v) ? array_map('strval', $v) : [trim((string) $v)];
	$vals = array_values(array_filter($vals, function ($x) { return $x !== ''; }));
	if ($sf['type'] === 'consent') {
		$vals = !empty($v) ? ['1'] : [];
	}
	$filled = count($vals) > 0;
	switch ($c['op']) {
		case 'filled': return $filled;
		case 'empty': return !$filled;
		case 'not': return !formCondValueMatch($sf, $vals, $c['value']);
		default: return formCondValueMatch($sf, $vals, $c['value']);
	}
}
function formCondValueMatch($sf, $vals, $want)
{
	if (in_array($sf['type'], ['select', 'radio', 'checkbox'], true)) {
		return in_array((string) $want, $vals, true);
	}
	foreach ($vals as $x) {
		if (mb_strtolower($x, 'UTF-8') === mb_strtolower((string) $want, 'UTF-8')) {
			return true;
		}
	}
	return false;
}

/** يفك JSON الحقول/الإعدادات لصف نموذج */
function formDecodeRow($row)
{
	$row['fields'] = json_decode((string) ($row['fields'] ?? ''), true) ?: [];
	$row['settings'] = formsSanitizeSettings(json_decode((string) ($row['settings'] ?? ''), true) ?: []);
	foreach (['name', 'name_en', 'intro', 'intro_en'] as $k) {
		$row[$k] = unescapeSafe($row[$k] ?? '');
	}
	return $row;
}

/** جلب نموذج بالـ slug (أو id) */
function getFormBySlug($slug, $activeOnly = true)
{
	static $cache = [];
	if (!moduleEnabled('forms') || !formsTableExists()) {
		return null;
	}
	$k = $slug . '|' . (int) $activeOnly;
	if (array_key_exists($k, $cache)) {
		return $cache[$k];
	}
	global $rows, $countrows;
	if (ctype_digit((string) $slug)) {
		dbSelect('forms', '*', 'WHERE id = ? ' . ($activeOnly ? "AND status = 'active' " : '') . 'LIMIT 1', [(int) $slug]);
	} else {
		dbSelect('forms', '*', 'WHERE slug = ? ' . ($activeOnly ? "AND status = 'active' " : '') . 'LIMIT 1', [formSlug($slug)]);
	}
	$cache[$k] = $countrows == 1 ? formDecodeRow($rows[0]) : null;
	return $cache[$k];
}

/** نصوص واجهة النموذج الثابتة */
function formsUiText($key, $lang = null)
{
	$t = [
		'submit'    => ['إرسال', 'Submit'],
		'success'   => ['تم استلام رسالتك بنجاح، شكراً لك.', 'Thank you — your submission has been received.'],
		'required'  => ['هذا الحقل مطلوب', 'This field is required'],
		'email'     => ['أدخل بريداً إلكترونياً صحيحاً', 'Enter a valid email address'],
		'tel'       => ['أدخل رقماً صحيحاً', 'Enter a valid phone number'],
		'number'    => ['أدخل رقماً', 'Enter a number'],
		'url'       => ['أدخل رابطاً صحيحاً يبدأ بـ https://', 'Enter a valid URL starting with https://'],
		'date'      => ['أدخل تاريخاً صحيحاً', 'Enter a valid date'],
		'option'    => ['اختر من الخيارات المتاحة', 'Choose one of the available options'],
		'file_type' => ['نوع الملف غير مسموح', 'This file type is not allowed'],
		'file_size' => ['حجم الملف أكبر من 5 ميجابايت', 'File is larger than 5 MB'],
		'file_fail' => ['تعذّر رفع الملف', 'The file could not be uploaded'],
		'check'     => ['راجع الحقول المحددة', 'Please check the highlighted fields'],
		'later'     => ['حاولت مرات كثيرة، حاول لاحقاً', 'Too many attempts — please try again later'],
		'invalid'   => ['النموذج غير متاح', 'This form is not available'],
		'error'     => ['حدث خطأ غير متوقع، حاول مرة أخرى', 'Something went wrong — please try again'],
		'choose'    => ['— اختر —', '— Choose —'],
		'sending'   => ['جارٍ الإرسال…', 'Sending…'],
		'files'     => ['PDF أو صور أو مستندات، حتى 5 ميجابايت', 'PDF, images or documents, up to 5 MB'],
		'closed'    => ['هذا النموذج لا يستقبل ردوداً حالياً.', 'This form is no longer accepting responses.'],
		'next'      => ['التالي', 'Next'],
		'prev'      => ['السابق', 'Back'],
		'step_of'   => ['الخطوة %1$d من %2$d', 'Step %1$d of %2$d'],
	];
	$i = ($lang ?: formsLang()) === 'en' ? 1 : 0;
	return $t[$key][$i] ?? $key;
}

/** يبني HTML النموذج للعرض العام */
function renderFormHtml($slug)
{
	static $assets = false;
	global $site;
	$form = is_array($slug) ? $slug : getFormBySlug($slug);
	if (!$form) {
		return '';
	}
	$lang = formsLang();
	$h = function ($v) {
		return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
	};
	$uid = 'ojf' . (int) $form['id'] . substr(bin2hex(random_bytes(3)), 0, 4);
	$siteUrl = $site['site_url'] ?? '';
	$accept = '.' . implode(',.', array_keys(formAllowedUploads()));

	$o = '';
	if (!$assets) {
		$v = @filemtime(getpath() . 'css/ojuba-forms.css') ?: 1;
		$o .= '<link rel="stylesheet" href="' . $h($siteUrl) . 'css/ojuba-forms.css?v=' . $v . '">';
	}
	$closed = formClosedReason($form);
	if ($closed !== '') {
		$cm = formPick($form['settings']['closed'] ?? '', $form['settings']['closed_en'] ?? '', $lang) ?: formsUiText('closed', $lang);
		return $o . '<div class="ojf-wrap"><div class="ojf-closed" role="status">' . nl2br($h($cm)) . '</div></div>';
	}
	$steps = count(array_filter($form['fields'], function ($f) { return $f['type'] === 'step'; }));
	$o .= '<div class="ojf-wrap"><form class="ojf' . ($steps ? ' ojf-multi' : '') . '" id="' . $uid . '" data-ojf="' . $h($form['slug']) . '" action="' . $h($siteUrl) . 'api/form" method="post" enctype="multipart/form-data" novalidate>';
	$o .= '<input type="hidden" name="_form" value="' . $h($form['slug']) . '"><input type="hidden" name="_t" value="' . time() . '"><input type="hidden" name="_lang" value="' . $lang . '">';
	$o .= '<div class="ojf-hp" aria-hidden="true"><label>Website<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>';
	$intro = formPick($form['intro'], $form['intro_en'], $lang);
	if (trim($intro) !== '') {
		$o .= '<p class="ojf-intro">' . nl2br($h($intro)) . '</p>';
	}
	if ($steps) {
		$o .= '<div class="ojf-progress" hidden><div class="ojf-progress-txt" data-tpl="' . $h(formsUiText('step_of', $lang)) . '"></div><div class="ojf-progress-bar"><span></span></div></div>';
	}
	$o .= '<div class="ojf-step"><div class="ojf-grid">';
	$stepNo = 0;
	foreach ($form['fields'] as $f) {
		$id = $uid . '_' . $f['key'];
		$condAttr = !empty($f['cond']) ? ' data-cond="' . $h(json_encode($f['cond'], JSON_UNESCAPED_UNICODE)) . '"' : '';
		if ($f['type'] === 'step') {
			$stepNo++;
			$sl = formPick($f['label'], $f['label_en'], $lang);
			$o .= '</div></div><div class="ojf-step"><div class="ojf-grid">';
			if (trim($sl) !== '') {
				$sh = formPick($f['help'], $f['help_en'], $lang);
				$o .= '<div class="ojf-f ojf-t-heading"><h3 class="ojf-h">' . $h($sl) . '</h3>' . ($sh !== '' ? '<p class="ojf-help">' . $h($sh) . '</p>' : '') . '</div>';
			}
			continue;
		}
		$label = formPick($f['label'], $f['label_en'], $lang);
		$ph = formPick($f['placeholder'], $f['placeholder_en'], $lang);
		$help = formPick($f['help'], $f['help_en'], $lang);
		$req = !empty($f['required']);
		$name = 'f[' . $f['key'] . ']';
		$cls = 'ojf-f ojf-t-' . $f['type'] . ($f['width'] === 'half' ? ' ojf-half' : '');
		$ra = $req ? ' required aria-required="true"' : '';
		$star = $req ? ' <span class="ojf-req" aria-hidden="true">*</span>' : '';
		$desc = $help !== '' ? ' aria-describedby="' . $id . '_h"' : '';
		$helpHtml = $help !== '' ? '<small class="ojf-help" id="' . $id . '_h">' . $h($help) . '</small>' : '';
		$err = '<div class="ojf-err" data-err="' . $h($f['key']) . '"></div>';

		if ($f['type'] === 'heading') {
			$o .= '<div class="ojf-f ojf-t-heading"' . $condAttr . '><h3 class="ojf-h">' . $h($label) . '</h3>' . ($help !== '' ? '<p class="ojf-help">' . $h($help) . '</p>' : '') . '</div>';
			continue;
		}
		$o .= '<div class="' . $cls . '" data-key="' . $h($f['key']) . '"' . $condAttr . '>';
		switch ($f['type']) {
			case 'textarea':
				$o .= '<label for="' . $id . '">' . $h($label) . $star . '</label><textarea id="' . $id . '" name="' . $name . '" rows="5" maxlength="5000" placeholder="' . $h($ph) . '"' . $ra . $desc . '></textarea>';
				break;
			case 'select':
				$o .= '<label for="' . $id . '">' . $h($label) . $star . '</label><select id="' . $id . '" name="' . $name . '"' . $ra . $desc . '><option value="">' . $h($ph !== '' ? $ph : formsUiText('choose', $lang)) . '</option>';
				foreach ($f['options'] as $i => $opt) {
					$o .= '<option value="' . $i . '">' . $h(formPick($opt['ar'], $opt['en'], $lang)) . '</option>';
				}
				$o .= '</select>';
				break;
			case 'radio':
			case 'checkbox':
				$o .= '<fieldset' . $desc . '><legend>' . $h($label) . $star . '</legend><div class="ojf-opts">';
				foreach ($f['options'] as $i => $opt) {
					$o .= '<label class="ojf-opt"><input type="' . $f['type'] . '" name="' . $name . ($f['type'] === 'checkbox' ? '[]' : '') . '" value="' . $i . '"' . ($req && $f['type'] === 'radio' ? ' required' : '') . '><span>' . $h(formPick($opt['ar'], $opt['en'], $lang)) . '</span></label>';
				}
				$o .= '</div></fieldset>';
				break;
			case 'consent':
				$o .= '<label class="ojf-opt ojf-consent"><input type="checkbox" id="' . $id . '" name="' . $name . '" value="1"' . $ra . $desc . '><span>' . $h($label) . $star . '</span></label>';
				break;
			case 'file':
				$o .= '<label for="' . $id . '">' . $h($label) . $star . '</label><input type="file" id="' . $id . '" name="file_' . $h($f['key']) . '" accept="' . $accept . '"' . $ra . $desc . '>';
				if ($help === '') {
					$helpHtml = '<small class="ojf-help" id="' . $id . '_h">' . $h(formsUiText('files', $lang)) . '</small>';
				}
				break;
			default:
				$type = in_array($f['type'], ['email', 'tel', 'number', 'url', 'date'], true) ? $f['type'] : 'text';
				$extra = $type === 'email' ? ' autocomplete="email" dir="ltr"' : ($type === 'tel' ? ' autocomplete="tel" dir="ltr" inputmode="tel"' : ($type === 'url' ? ' dir="ltr"' : ''));
				$o .= '<label for="' . $id . '">' . $h($label) . $star . '</label><input type="' . $type . '" id="' . $id . '" name="' . $name . '" maxlength="500" placeholder="' . $h($ph) . '"' . $extra . $ra . $desc . '>';
		}
		$o .= $helpHtml . $err . '</div>';
	}
	$o .= '</div></div>';
	$submit = formPick($form['settings']['submit'], $form['settings']['submit_en'], $lang) ?: formsUiText('submit', $lang);
	$next = formPick($form['settings']['step_next'] ?? '', $form['settings']['step_next_en'] ?? '', $lang) ?: formsUiText('next', $lang);
	$o .= '<div class="ojf-actions">';
	if ($steps) {
		$o .= '<button type="button" class="ojf-btn ojf-prev" data-step="prev" hidden>' . $h(formsUiText('prev', $lang)) . '</button><button type="button" class="ojf-btn ojf-next btn btn-primary" data-step="next" hidden>' . $h($next) . '</button>';
	}
	$o .= '<button type="submit" class="ojf-btn ojf-submit btn btn-primary" data-sending="' . $h(formsUiText('sending', $lang)) . '">' . $h($submit) . '</button></div>';
	$o .= '<div class="ojf-msg" role="status" aria-live="polite"></div>';
	$o .= '</form></div>';
	if (!$assets) {
		$v = @filemtime(getpath() . 'js/ojuba-forms.js') ?: 1;
		$o .= '<script src="' . $h($siteUrl) . 'js/ojuba-forms.js?v=' . $v . '"></script>';
		$assets = true;
	}
	return $o;
}

/** دالة Twig: {{ form('slug') }} */
function twigFormFunction($slug)
{
	return renderFormHtml((string) $slug);
}

/** يستبدل [form:slug] داخل HTML (يبتلع فقرة <p> المحيطة إن كان الكود وحده فيها) */
function formsShortcodes($html)
{
	$html = (string) $html;
	if (strpos($html, '[form:') === false) {
		return $html;
	}
	return preg_replace_callback('#(?:<p[^>]*>\s*)?\[form:([^\]\s<>"\x27]+)\](?:\s*</p>)?#u', function ($m) {
		$out = renderFormHtml($m[1]);
		return $out !== '' ? $out : '';
	}, $html);
}

/** يقرأ قيمة نصية من الحقل مع إعادة القيمة المعروضة للخيارات */
function formOptionLabel($f, $idx, $lang = 'ar')
{
	$o = $f['options'][(int) $idx] ?? null;
	if (!$o) {
		return null;
	}
	return $o['ar'] !== '' ? $o['ar'] : $o['en'];
}

/**
 * معالجة الإرسال (api/form.php). يُعيد ['status'=>bool, 'message'=>..., 'errors'=>[], 'redirect'=>...]
 */
function formsHandleSubmit()
{
	global $site, $rows, $countrows;
	$lang = (($_POST['_lang'] ?? '') === 'en') ? 'en' : 'ar';
	$fail = function ($msgKey, $errors = []) use ($lang) {
		return ['status' => false, 'message' => formsUiText($msgKey, $lang), 'errors' => $errors];
	};

	$form = getFormBySlug((string) ($_POST['_form'] ?? ''));
	if (!$form) {
		return $fail('invalid');
	}
	if (formClosedReason($form) !== '') {
		return ['status' => false, 'message' => formPick($form['settings']['closed'], $form['settings']['closed_en'], $lang) ?: formsUiText('closed', $lang), 'errors' => []];
	}
	$success = formPick($form['settings']['success'], $form['settings']['success_en'], $lang) ?: formsUiText('success', $lang);
	$ok = ['status' => true, 'message' => $success, 'redirect' => $form['settings']['redirect']];

	// بوت: الحقل المخفي ممتلئ ← نجاح وهمي
	if (trim((string) ($_POST['_website'] ?? '')) !== '') {
		return $ok;
	}
	$t = (int) ($_POST['_t'] ?? 0);
	if ($t > 0 && (time() - $t) < 2) {
		return $fail('later');
	}
	$ip = getIP();
	dbSelect('form_entries', 'id', 'WHERE ip = ? AND date >= (NOW() - INTERVAL 10 MINUTE)', [$ip]);
	if ($countrows >= 8) {
		return $fail('later');
	}

	$in = isset($_POST['f']) && is_array($_POST['f']) ? $_POST['f'] : [];
	$data = [];
	$errors = [];
	$email = '';
	$uploads = [];
	$byKey = [];
	$visible = [];
	foreach ($form['fields'] as $f) {
		$byKey[$f['key']] = $f;
		$visible[$f['key']] = formCondMet($f, $in, $visible, $byKey);
		if (in_array($f['type'], formLayoutTypes(), true) || !$visible[$f['key']]) {
			continue;
		}
		$k = $f['key'];
		$label = $f['label'] !== '' ? $f['label'] : $f['label_en'];
		$value = '';
		switch ($f['type']) {
			case 'checkbox':
				$picked = [];
				foreach ((array) ($in[$k] ?? []) as $idx) {
					$lbl = formOptionLabel($f, $idx);
					if ($lbl !== null) {
						$picked[] = $lbl;
					}
				}
				$value = implode('، ', array_unique($picked));
				if ($value === '' && isset($in[$k]) && !empty($in[$k])) {
					$errors[$k] = formsUiText('option', $lang);
				}
				break;
			case 'select':
			case 'radio':
				$raw = (string) ($in[$k] ?? '');
				if ($raw !== '') {
					$lbl = formOptionLabel($f, $raw);
					if ($lbl === null) {
						$errors[$k] = formsUiText('option', $lang);
					} else {
						$value = $lbl;
					}
				}
				break;
			case 'consent':
				$value = !empty($in[$k]) ? ($lang === 'en' ? 'Yes' : 'نعم') : '';
				break;
			case 'file':
				$fi = $_FILES['file_' . $k] ?? null;
				if ($fi && ($fi['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
					if ($fi['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fi['tmp_name'])) {
						$errors[$k] = formsUiText('file_fail', $lang);
						break;
					}
					if ($fi['size'] > 5 * 1024 * 1024) {
						$errors[$k] = formsUiText('file_size', $lang);
						break;
					}
					$ext = strtolower(pathinfo($fi['name'], PATHINFO_EXTENSION));
					$allowed = formAllowedUploads();
					$mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $fi['tmp_name']) : '';
					if (!isset($allowed[$ext]) || ($mime !== '' && !in_array($mime, $allowed[$ext], true))) {
						$errors[$k] = formsUiText('file_type', $lang);
						break;
					}
					$uploads[$k] = ['tmp' => $fi['tmp_name'], 'ext' => $ext, 'orig' => formClean($fi['name'], 150)];
					$value = $uploads[$k]['orig'];
				}
				break;
			case 'textarea':
				$value = formClean($in[$k] ?? '', 5000);
				break;
			default:
				$value = formClean($in[$k] ?? '', 500);
				if ($value !== '') {
					if ($f['type'] === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
						$errors[$k] = formsUiText('email', $lang);
					} elseif ($f['type'] === 'tel' && !preg_match('/^\+?[0-9\s\-()]{6,20}$/', $value)) {
						$errors[$k] = formsUiText('tel', $lang);
					} elseif ($f['type'] === 'number' && !is_numeric($value)) {
						$errors[$k] = formsUiText('number', $lang);
					} elseif ($f['type'] === 'url' && !preg_match('#^https?://[^\s]+$#i', $value)) {
						$errors[$k] = formsUiText('url', $lang);
					} elseif ($f['type'] === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
						$errors[$k] = formsUiText('date', $lang);
					}
				}
		}
		if (!isset($errors[$k]) && !empty($f['required']) && $value === '') {
			$errors[$k] = formsUiText('required', $lang);
		}
		if ($f['type'] === 'email' && $email === '' && $value !== '' && !isset($errors[$k])) {
			$email = strtolower($value);
		}
		$data[$k] = ['label' => $label, 'type' => $f['type'], 'value' => $value];
	}
	if ($errors) {
		return $fail('check', $errors);
	}

	// حفظ المرفقات بأسماء عشوائية
	if ($uploads) {
		$dir = getpath() . 'files/forms/';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		foreach ($uploads as $k => $u) {
			$name = bin2hex(random_bytes(12)) . '.' . $u['ext'];
			if (@move_uploaded_file($u['tmp'], $dir . $name)) {
				$data[$k]['file'] = $name;
			} else {
				return $fail('check', [$k => formsUiText('file_fail', $lang)]);
			}
		}
	}

	$pageUrl = mb_substr(formClean($_SERVER['HTTP_REFERER'] ?? '', 500), 0, 500);
	$entryId = dbInsert('form_entries', 'form_id, data, email, lang, page_url, ip, status, date', [
		(int) $form['id'], json_encode($data, JSON_UNESCAPED_UNICODE), $email ?: null, $lang, $pageUrl, $ip, 'new', date('Y-m-d H:i:s'),
	]);

	$s = $form['settings'];

	// إضافة البريد لقائمة بريدية
	if ($s['list_id'] > 0 && $email !== '' && moduleEnabled('mailing')) {
		try {
			dbSelect('email_lists', 'id', 'WHERE id = ? LIMIT 1', [$s['list_id']]);
			if ($countrows == 1) {
				dbSelect('email_list_contacts', 'id', 'WHERE list_id = ? AND email = ? LIMIT 1', [$s['list_id'], $email]);
				if ($countrows == 0) {
					dbInsert('email_list_contacts', 'list_id, email, status, date', [$s['list_id'], $email, 1, date('Y-m-d H:i:s')]);
				}
			}
		} catch (\Throwable $e) {
		}
	}

	// إشعار صاحب الموقع
	$table = '';
	$plain = '';
	foreach ($data as $d) {
		$val = $d['value'] !== '' ? $d['value'] : '—';
		if (!empty($d['file'])) {
			$val = '<a href="' . htmlspecialchars(($site['site_url'] ?? '') . 'files/forms/' . $d['file']) . '">' . htmlspecialchars($d['value']) . '</a>';
			$plain .= '*' . $d['label'] . ':* ' . ($site['site_url'] ?? '') . 'files/forms/' . $d['file'] . "\n";
		} else {
			$plain .= '*' . $d['label'] . ':* ' . $d['value'] . "\n";
			$val = nl2br(htmlspecialchars($val, ENT_QUOTES, 'UTF-8'));
		}
		$table .= '<tr><th style="text-align:right;padding:8px 12px;background:#f6f6f8;border:1px solid #e6e6ee;width:32%">' . htmlspecialchars($d['label'], ENT_QUOTES, 'UTF-8') . '</th><td style="padding:8px 12px;border:1px solid #e6e6ee">' . $val . '</td></tr>';
	}
	$formName = $form['name'] !== '' ? $form['name'] : $form['name_en'];
	$adminLink = ($site['site_url'] ?? '') . 'abma/forms/' . (int) $form['id'] . '/entries?entry=' . (int) $entryId;
	if ($s['notify'] !== '' && !empty($site['smtp_host'])) {
		$body = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#222"><h2 style="font-size:18px">رد جديد على نموذج «' . htmlspecialchars($formName) . '»</h2><table style="border-collapse:collapse;width:100%;max-width:640px">' . $table . '</table><p style="margin-top:16px"><a href="' . htmlspecialchars($adminLink) . '">عرض الرد في لوحة التحكم</a></p></div>';
		foreach (array_map('trim', explode(',', $s['notify'])) as $to) {
			try {
				mailer($to, 'رد جديد: ' . $formName . ' — ' . ($site['name'] ?? ''), $body);
			} catch (\Throwable $e) {
			}
		}
	}
	if ($s['notify_wa'] && !empty($site['whatsapp_number']) && function_exists('whatsapp')) {
		try {
			whatsapp($site['whatsapp_number'], 'رد جديد على نموذج *' . $formName . '* في ' . ($site['name'] ?? '') . "\n\n" . $plain . "\n" . $adminLink);
		} catch (\Throwable $e) {
		}
	}

	// رد تلقائي للزائر
	if ($s['autoreply'] && $email !== '' && $s['autoreply_body'] !== '' && !empty($site['smtp_host'])) {
		$text = $s['autoreply_body'];
		foreach ($data as $k => $d) {
			$text = str_replace('{' . $k . '}', $d['value'], $text);
		}
		try {
			mailer($email, $s['autoreply_subject'] !== '' ? $s['autoreply_subject'] : $formName, '<div dir="auto" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.8">' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</div>');
		} catch (\Throwable $e) {
		}
	}

	if (function_exists('do_action')) {
		do_action('ojuba_form_submitted', (int) $form['id'], (int) $entryId, $data);
	}
	return $ok;
}
