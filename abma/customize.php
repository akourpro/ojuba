<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$activeTheme = (string) ($site['theme'] ?? '');
$previewTheme = (string) ($_SESSION['preview_theme'] ?? '');
$slug = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($_GET['theme'] ?? ($previewTheme !== '' ? $previewTheme : $activeTheme)));
// كل القوالب المثبّتة التي تعلن "customize"
$themes = [];
foreach (glob(getpath() . 'templates/*', GLOB_ONLYDIR) as $dir) {
	$s = basename($dir);
	if (themeCustomizeSpec($s)) {
		$d = themeData($s);
		$themes[$s] = (is_array($d) && !empty($d['name'])) ? $d['name'] : $s;
	}
}
$spec = themeCustomizeSpec($slug);
$values = $spec ? customizeValues($slug) : [];
$fonts = customizeFontList();
$currentTheme = $previewTheme !== '' ? $previewTheme : $activeTheme;
// القالب غير المفعّل يُعاين داخل الإطار فقط (?oj_cz=)، دون أي أثر على الزوار أو على تبويبات الموقع الأخرى
if ($spec && $slug !== $currentTheme) {
	$_SESSION['cz_theme'] = $slug;
} else {
	unset($_SESSION['cz_theme']);
}
$canPreview = (bool) $spec;
$siteUrl = rtrim($site['site_url'], '/') . '/';
$frameQuery = ($spec && $slug !== $currentTheme) ? '?oj_cz=' . rawurlencode($slug) : '';
$label = function ($c) { return (string) ($c['label'] ?? $c['key']); };
?>
<title>تخصيص القالب</title>
<h4 class="py-3 mb-1"><span class="text-muted fw-light">المظهر /</span> تخصيص القالب</h4>
<p class="text-muted mb-4">غيّر ألوان القالب وخطوطه واستدارة زواياه دون تعديل أي ملف، وشاهد النتيجة مباشرة قبل الحفظ. كل قالب يحتفظ بتخصيصه الخاص.</p>

<?php if (!$themes): ?>
<div class="card"><div class="card-body text-center py-5">
	<i class="mdi mdi-palette-outline text-primary" style="font-size:54px"></i>
	<h5 class="mt-3">لا يوجد قالب مثبّت يدعم التخصيص</h5>
	<p class="text-muted">القوالب الرسمية الحديثة تدعم التخصيص. حدّث قالبك من «القوالب ▸ متجر القوالب».</p>
	<a href="templates" class="btn btn-primary"><i class="mdi mdi-palette-swatch-outline"></i> القوالب</a>
</div></div>
<?php elseif (!$spec): ?>
<div class="alert alert-info d-flex align-items-center gap-3 flex-wrap">
	<span><i class="mdi mdi-information-outline"></i> القالب «<?php echo $h($slug) ?>» لا يدعم التخصيص بعد. اختر قالباً آخر:</span>
	<?php foreach ($themes as $s => $n): ?><a class="btn btn-sm btn-outline-primary" href="customize?theme=<?php echo $h($s) ?>"><?php echo $h($n) ?></a><?php endforeach; ?>
</div>
<?php else: ?>
<div class="row g-4 oj-cz" id="ojCz" data-theme="<?php echo $h($slug) ?>" data-dark="<?php echo $h($spec['dark_selector']) ?>" data-can-preview="<?php echo $canPreview ? '1' : '0' ?>">
	<div class="col-xl-4 col-lg-5">
		<form id="czForm" data-no-pjax autocomplete="off">
			<div class="card mb-3"><div class="card-body">
				<label class="form-label">القالب</label>
				<select class="form-select" id="czTheme">
					<?php foreach ($themes as $s => $n): ?>
					<option value="<?php echo $h($s) ?>" <?php echo $s === $slug ? 'selected' : '' ?>><?php echo $h($n) ?><?php echo $s === $activeTheme ? ' (النشط)' : '' ?></option>
					<?php endforeach; ?>
				</select>
			</div></div>

			<?php
			$groups = ['color' => ['mdi-palette-outline', 'الألوان'], 'font' => ['mdi-format-font', 'الخطوط'], 'range' => ['mdi-tune-variant', 'المقاسات']];
			foreach ($groups as $type => $g):
				$items = array_filter($spec['controls'], function ($c) use ($type) { return $c['type'] === $type; });
				if (!$items) continue; ?>
			<div class="card mb-3"><div class="card-body">
				<h6 class="mb-3"><i class="mdi <?php echo $g[0] ?>"></i> <?php echo $g[1] ?></h6>
				<?php foreach ($items as $key => $c):
					$def = (string) ($c['default'] ?? ''); $val = (string) ($values[$key] ?? $def); ?>
				<?php if ($type === 'color'): ?>
				<div class="cz-row mb-3">
					<label class="form-label mb-1"><?php echo $h($label($c)) ?></label>
					<div class="d-flex gap-2 align-items-center flex-wrap">
						<input type="color" class="form-control form-control-color cz-in" data-key="<?php echo $h($key) ?>" value="<?php echo $h(customizeHex($val) ?: '#000000') ?>" data-default="<?php echo $h(customizeHex($def)) ?>" title="الوضع الفاتح">
						<code class="cz-hex small"><?php echo $h($val) ?></code>
						<?php if ($spec['dark_selector'] !== '' && isset($c['dark_default'])):
							$dd = (string) $c['dark_default']; $dv = (string) ($values[$key . '__dark'] ?? $dd); ?>
						<span class="text-muted small ms-2"><i class="mdi mdi-weather-night"></i></span>
						<input type="color" class="form-control form-control-color cz-in" data-key="<?php echo $h($key) ?>__dark" value="<?php echo $h(customizeHex($dv) ?: '#000000') ?>" data-default="<?php echo $h(customizeHex($dd)) ?>" title="الوضع الليلي">
						<?php endif; ?>
						<button type="button" class="btn btn-sm btn-text-secondary cz-reset" title="القيمة الأصلية"><i class="mdi mdi-restore"></i></button>
					</div>
				</div>
				<?php elseif ($type === 'font'): ?>
				<div class="mb-3">
					<label class="form-label mb-1"><?php echo $h($label($c)) ?></label>
					<select class="form-select cz-in" data-key="<?php echo $h($key) ?>" data-default="<?php echo $h($def) ?>">
						<?php if ($def !== '' && !isset($fonts[$def])): ?><option value="<?php echo $h($def) ?>"><?php echo $h($def) ?> (خط القالب)</option><?php endif; ?>
						<?php foreach ($fonts as $f => $fi): ?>
						<option value="<?php echo $h($f) ?>" data-weights="<?php echo $h($fi['weights']) ?>" data-fallback="<?php echo $h($fi['fallback']) ?>" <?php echo $f === $val ? 'selected' : '' ?>><?php echo $h($f) ?><?php echo $f === $def ? ' (خط القالب)' : '' ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php else: $unit = (string) ($c['unit'] ?? 'px'); ?>
				<div class="mb-3">
					<label class="form-label mb-1 d-flex justify-content-between"><span><?php echo $h($label($c)) ?></span><b class="cz-out"><?php echo $h($val . $unit) ?></b></label>
					<input type="range" class="form-range cz-in" data-key="<?php echo $h($key) ?>" data-unit="<?php echo $h($unit) ?>" min="<?php echo $h($c['min'] ?? 0) ?>" max="<?php echo $h($c['max'] ?? 40) ?>" step="<?php echo $h($c['step'] ?? 1) ?>" value="<?php echo $h($val) ?>" data-default="<?php echo $h($def) ?>">
				</div>
				<?php endif; ?>
				<?php endforeach; ?>
			</div></div>
			<?php endforeach; ?>

			<div class="card mb-3"><div class="card-body">
				<h6 class="mb-2"><i class="mdi mdi-code-braces"></i> CSS إضافي <small class="text-muted fw-normal">(اختياري)</small></h6>
				<textarea class="form-control font-monospace cz-in" data-key="custom_css" rows="6" dir="ltr" placeholder=".site-header { box-shadow: none; }"><?php echo $h($values['custom_css'] ?? '') ?></textarea>
				<small class="text-muted">يُطبّق على كل صفحات الموقع بهذا القالب فقط.</small>
			</div></div>

			<div class="d-flex gap-2 flex-wrap">
				<button type="submit" class="btn btn-primary"><i class="mdi mdi-content-save-outline"></i> حفظ التخصيص</button>
				<button type="button" class="btn btn-outline-danger" id="czResetAll"><i class="mdi mdi-restore"></i> استعادة الأصل</button>
			</div>
		</form>
	</div>
	<div class="col-xl-8 col-lg-7">
		<div class="card cz-preview-card"><div class="card-body p-2">
			<div class="d-flex align-items-center gap-2 mb-2 flex-wrap px-1">
				<select class="form-select form-select-sm w-auto" id="czPage">
					<option value="">الرئيسية</option>
					<option value="<?php echo $h(routeSlug('blog')) ?>">المدونة</option>
					<option value="<?php echo $h(routeSlug('contact')) ?>">تواصل معنا</option>
				</select>
				<div class="btn-group btn-group-sm" role="group">
					<button type="button" class="btn btn-outline-secondary active" data-cz-w="100%"><i class="mdi mdi-monitor"></i></button>
					<button type="button" class="btn btn-outline-secondary" data-cz-w="390px"><i class="mdi mdi-cellphone"></i></button>
				</div>
				<?php if ($spec['dark_selector'] !== ''): ?><button type="button" class="btn btn-sm btn-outline-secondary" id="czDark" title="تبديل الوضع الليلي في المعاينة"><i class="mdi mdi-theme-light-dark"></i></button><?php endif; ?>
				<a class="btn btn-sm btn-text-primary ms-auto" href="<?php echo $h($siteUrl) ?>" target="_blank"><i class="mdi mdi-open-in-new"></i> فتح الموقع</a>
			</div>
			<?php if ($canPreview): ?>
			<div class="cz-frame-wrap"><iframe id="czFrame" src="<?php echo $h($siteUrl . $frameQuery) ?>" data-home="<?php echo $h($siteUrl) ?>" data-cz="<?php echo $h($frameQuery !== '' ? $slug : '') ?>" title="معاينة"></iframe></div>
			<?php else: ?>
			<div class="text-center text-muted py-5">
				<i class="mdi mdi-eye-off-outline" style="font-size:40px"></i>
				<p class="mt-2 mb-3">المعاينة المباشرة متاحة للقالب النشط فقط. يمكنك حفظ تخصيص هذا القالب الآن ليظهر عند تفعيله، أو معاينته أولاً.</p>
				<a class="btn btn-outline-primary" href="<?php echo $h($siteUrl . '?start_preview=' . rawurlencode($slug)) ?>" target="_blank" data-no-pjax>معاينة القالب في تبويب جديد</a>
			</div>
			<?php endif; ?>
		</div></div>
	</div>
</div>
<script>window.OJCZ = <?php echo json_encode(['spec' => $spec['controls'], 'dark' => $spec['dark_selector']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;</script>
<script src="js/customize.js?v=4"></script>
<?php endif; ?>
