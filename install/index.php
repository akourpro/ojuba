<?php


session_start();

// $installDir: مجلد هذا الملف نفسه (install/) — يُستخدم فقط لقراءة db.sql المجاور.
// $rootDir: جذر الموقع الفعلي (مجلد واحد للأعلى) — كل شيء آخر (config.php,
// includes/, files/, .htaccess) يُقرأ/يُكتَب بالنسبة له.
$installedAlready = false;
$installDir = __DIR__ . '/';
$rootDir = dirname(__DIR__) . '/';
$configPath = $rootDir . 'includes/config.php';

// ===== حماية: رفض العمل إن كان السكربت مثبَّتاً بالفعل =====
if (is_file($configPath)) {
	require_once $configPath;
	try {
		$guardCon = new PDO("mysql:host=" . HOST . ";dbname=" . DATABASE . ";charset=" . CHARSET, USER, PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
		$hasAdminsTable = $guardCon->query("SHOW TABLES LIKE 'admins'")->rowCount() > 0;
		if ($hasAdminsTable) {
			$adminCount = (int) $guardCon->query("SELECT COUNT(*) FROM admins")->fetchColumn();
			if ($adminCount > 0) {
				if (!((int) ($_GET['step'] ?? 0) === 6 && !empty($_SESSION['install_just_done']))) {
					$installedAlready = true;
				}
			}
		}
	} catch (\Throwable $e) {
		// فشل الاتصال ببيانات config.php الحالية (أو الجدول غير موجود بعد) — على
		// الأرجح تثبيت سابق متوقّف في منتصف الطريق، نسمح بالمتابعة/إعادة المحاولة.
	}
}

// ===== لغة المعالج: تُختار في الشاشة الأولى (?lang=ar|en) وتُحفظ بالجلسة =====
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
	$_SESSION['install_lang'] = $_GET['lang'];
}
$installLang = $_SESSION['install_lang'] ?? '';
$needLangChoice = $installLang === '' && !$installedAlready;
if ($installLang === '') {
	$al = strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
	$installLang = strpos($al, 'en') === 0 ? 'en' : 'ar';
}
define('INSTALL_LANG', $installLang);

/** نص المعالج باللغة المختارة */
function tr($ar, $en)
{
	return INSTALL_LANG === 'en' ? $en : $ar;
}

$step = max(1, min(6, (int) ($_GET['step'] ?? 1)));
$errors = [];
$dbFormValues = ['host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'ojuba'];

function installerStripLeadingComments($chunk)
{
	$lines = explode("\n", $chunk);
	$i = 0;
	while ($i < count($lines) && (trim($lines[$i]) === '' || strpos(trim($lines[$i]), '--') === 0)) {
		$i++;
	}
	return trim(implode("\n", array_slice($lines, $i)));
}

function installerExtractSchemaStatements($sql)
{
	$statements = preg_split('/;\s*\n/', $sql);
	$out = [];
	foreach ($statements as $stmt) {
		$trimmed = installerStripLeadingComments(trim($stmt));
		if ($trimmed === '') {
			continue;
		}
		if (preg_match('/^CREATE TABLE/i', $trimmed)) {
			$out[] = $trimmed . ';';
		} elseif (preg_match('/^ALTER TABLE/i', $trimmed) && (stripos($trimmed, 'ADD PRIMARY KEY') !== false || stripos($trimmed, 'AUTO_INCREMENT') !== false)) {
			$cleaned = preg_replace('/,\s*AUTO_INCREMENT\s*=\s*\d+/i', '', $trimmed);
			$out[] = $cleaned . ';';
		}
	}
	return $out;
}

function installerDetectSiteUrl()
{
	$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
	$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
	// dirname(SCRIPT_NAME) لهذا الملف يُعيد مسار مجلد install/ نفسه (لأن الملف
	// أصبح install/index.php) — نحذف لاحقة "/install" لنحصل على رابط جذر
	// الموقع الفعلي، وليس رابط مجلد المعالج.
	$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
	$dir = preg_replace('#/install$#i', '', $dir);
	return $scheme . $host . $dir . '/';
}

function installerUpdateHtaccess($rootDir, $siteFolder)
{
	// لم يعد هناك أي مسار خاص بالتركيبة داخل .htaccess (لا php_value ولا ErrorDocument) — لا شيء يُحدَّث.
	return true;
}

function installerUpdateFunctionsJs($rootDir, $siteFolder)
{
	// js/functions.js يشتق مسار ملفات اللغة من مكانه تلقائياً — لا شيء يُحدَّث.
	return true;
}


function installerUpdateUserIni($rootDir)
{
	// .user.ini لم يعد يحمل أي مسار (حدود الرفع فقط) — لا شيء يُحدَّث.
	return true;
}


function installerBusinessTypeOptions()
{
	return [
		'organization'             => tr('مؤسسة / شركة عامة', 'Organization / company'),
		'local_business'           => tr('نشاط تجاري له فرع أو موقع فعلي (محل، صالون، ورشة...)', 'Local business with a physical location (shop, salon, workshop...)'),
		'professional_service'     => tr('شركة استشارات / خدمات مهنية (محاماة، محاسبة، تسويق...)', 'Consulting / professional services (law, accounting, marketing...)'),
		'restaurant'               => tr('مطعم / مقهى', 'Restaurant / café'),
		'store'                    => tr('متجر / تجارة تجزئة', 'Store / retail'),
		'medical_business'         => tr('عيادة / مركز طبي', 'Clinic / medical center'),
		'educational_organization' => tr('مؤسسة تعليمية / أكاديمية / مركز تدريب', 'Educational institution / academy / training center'),
		'news_site'                => tr('موقع إخباري', 'News site'),
		'sports_site'              => tr('موقع / نادي رياضي', 'Sports site / club'),
		'blog_site'                => tr('موقع مقالات / مدونة', 'Articles site / blog'),
		'person'                   => tr('معرض أعمال شخصي / فريلانسر', 'Personal portfolio / freelancer'),
		'other'                    => tr('أخرى', 'Other'),
	];
}

// ===== الخطوة 2: استقبال بيانات قاعدة البيانات، الاختبار، ثم كتابة config.php =====
if ($step === 2 && isset($_POST['db_submit'])) {
	$dbFormValues['host'] = trim($_POST['db_host'] ?? 'localhost');
	$dbFormValues['user'] = trim($_POST['db_user'] ?? 'root');
	$dbFormValues['pass'] = (string) ($_POST['db_pass'] ?? '');
	$dbFormValues['name'] = trim($_POST['db_name'] ?? '');

	if ($dbFormValues['name'] === '') {
		$errors[] = tr('اسم قاعدة البيانات مطلوب', 'Database name is required');
	} else {
		try {
			$testCon = new PDO(
				"mysql:host=" . $dbFormValues['host'] . ";charset=utf8mb4",
				$dbFormValues['user'],
				$dbFormValues['pass'],
				[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
			);
			// أنشئ قاعدة البيانات إن لم تكن موجودة أصلاً 
			try {
				$testCon->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $dbFormValues['name']) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
			} catch (\Throwable $e) {
				// تجاهل — قد لا تملك بيانات الاتصال صلاحية CREATE DATABASE
			}
			$testCon->exec("USE `" . str_replace('`', '', $dbFormValues['name']) . "`");

			$configContents = "<?php\n\n"
				. "/**\n * SHOW OR HIDE ERRORS\n */\n"
				. "ini_set('display_errors', 0); // اجعلها 1 مؤقتاً لعرض الأخطاء أثناء التشخيص\n"
				. "ini_set('display_startup_errors', 0);\n"
				. "ini_set('log_errors', 1);\n"
				. "error_reporting(E_ALL & ~E_DEPRECATED);\n\n"
				. "/**\n * DB CONFIG\n */\n"
				. "define(\"HOST\", " . var_export($dbFormValues['host'], true) . ");\n"
				. "define(\"USER\", " . var_export($dbFormValues['user'], true) . ");\n"
				. "define(\"PASSWORD\", " . var_export($dbFormValues['pass'], true) . ");\n"
				. "define(\"DATABASE\", " . var_export($dbFormValues['name'], true) . ");\n"
				. "define(\"CHARSET\", \"utf8mb4\");\n\n"
				. "\$options = [\n"
				. "    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n"
				. "    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n"
				. "    PDO::ATTR_EMULATE_PREPARES   => false,\n"
				. "    PDO::MYSQL_ATTR_FOUND_ROWS => true,\n"
				. "];\n"
				. "\$con = new PDO(\"mysql:host=\" . HOST . \";dbname=\" . DATABASE . \";charset=\" . CHARSET, USER, PASSWORD, \$options);\n";

			if (!is_dir($rootDir . 'includes')) {
				@mkdir($rootDir . 'includes', 0755, true);
			}
			if (@file_put_contents($configPath, $configContents) === false) {
				$errors[] = tr('تعذّر الكتابة إلى includes/config.php — تأكد من صلاحيات الكتابة على المجلد', 'Could not write includes/config.php — check the folder write permissions');
			} else {
				header('Location: ?step=3');
				exit;
			}
		} catch (\Throwable $e) {
			$errors[] = tr('فشل الاتصال بقاعدة البيانات: ', 'Database connection failed: ') . $e->getMessage();
		}
	}
}

//  الخطوة 3: معلومات الموقع (رابط الموقع، اللغة، الاسم/الوصف/الكلمات
$siteInfoDefaults = [
	'site_url' => installerDetectSiteUrl(),
	'language_mode' => 'both',
	'default_language' => INSTALL_LANG,
	'name' => '',
	'name_en' => '',
	'description' => '',
	'description_en' => '',
	'site_metaTags' => '',
	'site_metaTags_en' => '',
	'business_type' => 'organization',
];
$siteInfoValues = $_SESSION['install_site_info'] ?? $siteInfoDefaults;

if ($step === 3 && isset($_POST['site_submit'])) {
	if (!is_file($configPath)) {
		header('Location: ?step=2');
		exit;
	}

	$siteInfoValues['site_url'] = trim((string) ($_POST['site_url'] ?? ''));
	$siteInfoValues['language_mode'] = in_array($_POST['language_mode'] ?? '', ['both', 'ar', 'en'], true) ? $_POST['language_mode'] : 'both';
	$siteInfoValues['default_language'] = in_array($_POST['default_language'] ?? '', ['ar', 'en'], true) ? $_POST['default_language'] : 'ar';
	$siteInfoValues['name'] = trim((string) ($_POST['name'] ?? ''));
	$siteInfoValues['name_en'] = trim((string) ($_POST['name_en'] ?? ''));
	$siteInfoValues['description'] = trim((string) ($_POST['description'] ?? ''));
	$siteInfoValues['description_en'] = trim((string) ($_POST['description_en'] ?? ''));
	$siteInfoValues['site_metaTags'] = trim((string) ($_POST['site_metaTags'] ?? ''));
	$siteInfoValues['site_metaTags_en'] = trim((string) ($_POST['site_metaTags_en'] ?? ''));
	$businessTypeOptions = installerBusinessTypeOptions();
	$siteInfoValues['business_type'] = isset($businessTypeOptions[$_POST['business_type'] ?? '']) ? $_POST['business_type'] : 'organization';

	$needsAr = in_array($siteInfoValues['language_mode'], ['both', 'ar'], true);
	$needsEn = in_array($siteInfoValues['language_mode'], ['both', 'en'], true);

	if ($siteInfoValues['site_url'] === '' || !preg_match('#^https?://#i', $siteInfoValues['site_url'])) {
		$errors[] = tr('رابط الموقع مطلوب، ويجب أن يبدأ بـ http:// أو https://', 'Site URL is required and must start with http:// or https://');
	}
	if ($needsAr && ($siteInfoValues['name'] === '' || $siteInfoValues['description'] === '' || $siteInfoValues['site_metaTags'] === '')) {
		$errors[] = tr('اسم الموقع ووصفه وكلماته الدلالية بالعربية مطلوبة (اخترت لغة عربية)', 'The Arabic site name, description and keywords are required (you chose Arabic)');
	}
	if ($needsEn && ($siteInfoValues['name_en'] === '' || $siteInfoValues['description_en'] === '' || $siteInfoValues['site_metaTags_en'] === '')) {
		$errors[] = tr('اسم الموقع ووصفه وكلماته الدلالية بالإنجليزية مطلوبة (اخترت لغة إنجليزية)', 'The English site name, description and keywords are required (you chose English)');
	}

	if (empty($errors)) {
		// تأكد من انتهاء الرابط بشرطة مائلة، ثم اشتق اسم المجلد الفرعي (site_folder)
		// من مسار نفس الرابط الذي أدخله المستخدم — وليس من اكتشاف تلقائي للسيرفر،
		// حتى يعمل بشكل صحيح أيضاً خلف Reverse Proxy أو نطاق مختلف عن نطاق التثبيت.
		$siteUrl = rtrim($siteInfoValues['site_url'], '/') . '/';
		$siteInfoValues['site_url'] = $siteUrl;
		$siteFolder = trim(parse_url($siteUrl, PHP_URL_PATH) ?? '', '/');

		installerUpdateHtaccess($rootDir, $siteFolder);
		installerUpdateFunctionsJs($rootDir, $siteFolder);
		installerUpdateUserIni($rootDir);

		$_SESSION['install_site_info'] = $siteInfoValues;
		$_SESSION['install_site_folder'] = $siteFolder;

		header('Location: ?step=4');
		exit;
	}
}

// ===== الخطوة 4: استيراد بنية قاعدة البيانات =====
$schemaResults = null;
if ($step === 4) {
	if (!is_file($configPath)) {
		header('Location: ?step=2');
		exit;
	}
	if (!isset($_SESSION['install_site_info'])) {
		header('Location: ?step=3');
		exit;
	}
	require_once $configPath;
	try {
		$installCon = new PDO("mysql:host=" . HOST . ";dbname=" . DATABASE . ";charset=" . CHARSET, USER, PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
		$alreadyInstalled = $installCon->query("SHOW TABLES LIKE 'admins'")->rowCount() > 0;
		if (!$alreadyInstalled) {
			$sqlDump = @file_get_contents($installDir . 'db.sql');
			if ($sqlDump === false) {
				$errors[] = tr('تعذّر قراءة ملف db.sql داخل مجلد install/', 'Could not read db.sql inside the install/ folder');
			} else {
				$statements = installerExtractSchemaStatements($sqlDump);
				$schemaResults = ['ok' => 0, 'fail' => 0, 'errors' => []];
				foreach ($statements as $stmt) {
					try {
						$installCon->exec($stmt);
						$schemaResults['ok']++;
					} catch (\Throwable $e) {
						$schemaResults['fail']++;
						$schemaResults['errors'][] = $e->getMessage();
					}
				}

				$submitted = $_SESSION['install_site_info'];
				$siteFolder = $_SESSION['install_site_folder'] ?? trim(parse_url($submitted['site_url'], PHP_URL_PATH) ?? '', '/');
				$defaultSettings = [
					'name' => $submitted['name'] !== '' ? $submitted['name'] : 'موقعي الجديد',
					'name_en' => $submitted['name_en'] !== '' ? $submitted['name_en'] : 'My New Site',
					'description' => $submitted['description'],
					'description_en' => $submitted['description_en'],
					'site_metaTags' => $submitted['site_metaTags'],
					'site_metaTags_en' => $submitted['site_metaTags_en'],
					'site_url' => $submitted['site_url'],
					'site_folder' => $siteFolder,
					'theme' => 'default',
					'logo' => 'ojuba-logo.png',
					'whatsapp_number' => null,
					'logo_color' => 'ojuba-logo.png',
					'location' => null,
					'location_en' => null,
					'facebook' => null,
					'instagram' => null,
					'snapchat' => null,
					'discord' => null,
					'twitter' => null,
					'telegram' => null,
					'github' => null,
					'linkedin' => null,
					'youtube' => null,
					'site_mail' => null,
					'site_phone' => null,
					'maps' => null,
					'pdf' => null,
					'indexnow' => '5e0b22602ab74773bbb99d19d0dbc4ab',
					// SMTP
					'smtp_host' => null,
					'smtp_user' => null,
					'smtp_pass' => null,
					// Telegram
					'tg_token' => null,
					'tg_id' => null,
					'tg_status' => null,
					// Whatsapp
					'wa_appkey' => null,
					'wa_authkey' => null,
					// Settings
					'language_mode' => $submitted['language_mode'],
					'default_language' => $submitted['language_mode'] === 'both' ? ($submitted['default_language'] ?? 'ar') : $submitted['language_mode'],
					'business_type' => $submitted['business_type'],
					'ticker_enabled' => '0',
					'ticker_speed' => '10',
					'newsletter_list_id' => '0',
					'feeds_cron_token' => null,
					'feeds_cron_last_run' => null,
					'update_last_checked_at' => null,
					'update_last_error' => null,
					'scheduled_backup_last_at' => null,
					'scheduled_backup_last_error' => null,
					'update_latest_version' => null,
					'update_latest_tag' => null,
					'update_latest_name' => null,
					'update_latest_notes' => null,
					'update_latest_published_at' => null,
					'update_latest_html_url' => null,
					'update_latest_zip_url' => null,
				];
				$insertSetting = $installCon->prepare("INSERT INTO settings (name, value) VALUES (?, ?)");
				foreach ($defaultSettings as $k => $v) {
					try {
						$insertSetting->execute([$k, $v]);
					} catch (\Throwable $e) {
						// تجاهل صف فردي فاشل، الباقي يستمر
					}
				}

				// انتهى الغرض من بيانات الجلسة المؤقتة لهذه الخطوة
				unset($_SESSION['install_site_info'], $_SESSION['install_site_folder']);
			}
		}
	} catch (\Throwable $e) {
		$errors[] = tr('تعذّر الاتصال بقاعدة البيانات ببيانات config.php الحالية: ', 'Could not connect with the current config.php details: ') . $e->getMessage();
	}
}

// ===== صفحة اكتمال التثبيت (تُعرض أيضاً عند زيارة install/ لموقع مثبّت) =====
function installerFinishHtml($justInstalled)
{
	ob_start();
	?>
	<div class="done">
		<div class="done-ic">✓</div>
		<p class="done-lead"><?php echo $justInstalled ? tr('تم تثبيت أُعجوبة بنجاح، وأصبح موقعك جاهزاً.', 'Ojuba was installed successfully — your site is ready.') : tr('أُعجوبة مثبّت بالفعل على هذا الموقع.', 'Ojuba is already installed on this site.'); ?></p>
		<p class="done-thanks"><?php echo tr('الحمدلله الذي سخّر لنا هذا، شكراً لاستخدامكم أُعجوبة.', 'Thank you for using Ojuba.'); ?></p>
		<div class="warn"><?php echo tr('<b>مهم:</b> احذف مجلد <code>install/</code> بالكامل من الاستضافة الآن لأسباب أمنية.', '<b>Important:</b> delete the whole <code>install/</code> folder from your hosting now for security reasons.'); ?></div>
		<a class="btn" href="../abma/auth/login"><?php echo tr('الدخول إلى لوحة التحكم', 'Go to the control panel'); ?></a>
		<a class="btn btn-ghost" href="../<?php echo INSTALL_LANG === 'en' ? '?lang=en' : ''; ?>"><?php echo tr('عرض الموقع', 'View site'); ?></a>
		<div class="links">
			<a href="https://ojuba.net" target="_blank" rel="noopener"><b><?php echo tr('الموقع الرسمي', 'Official website'); ?></b><span><?php echo tr('الأخبار والدروس والدعم', 'News, tutorials and support'); ?></span></a>
			<a href="https://styles.ojuba.net" target="_blank" rel="noopener"><b><?php echo tr('متجر القوالب', 'Theme store'); ?></b><span><?php echo tr('قوالب جاهزة لكل نشاط', 'Ready themes for every business'); ?></span></a>
			<a href="https://plugins.ojuba.net" target="_blank" rel="noopener"><b><?php echo tr('متجر الإضافات', 'Plugin store'); ?></b><span><?php echo tr('مزايا إضافية لموقعك', 'Extra features for your site'); ?></span></a>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

// ===== الخطوة 5: إنشاء حساب المالك =====
if ($step === 5 && isset($_POST['owner_submit'])) {
	if (!is_file($configPath)) {
		header('Location: ?step=2');
		exit;
	}
	require_once $rootDir . 'includes/config.php';
	// تحقق من اكتمال استيراد البنية أولاً (جدول settings ضروري لأن functions.php
	// يستدعي gsite() فوراً عند تحميله، وهي تفشل بخطأ قاتل إن لم يوجد الجدول بعد)
	try {
		$preCheckCon = new PDO("mysql:host=" . HOST . ";dbname=" . DATABASE . ";charset=" . CHARSET, USER, PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
		if ($preCheckCon->query("SHOW TABLES LIKE 'settings'")->rowCount() === 0) {
			header('Location: ?step=4');
			exit;
		}
	} catch (\Throwable $e) {
		header('Location: ?step=2');
		exit;
	}
	set_include_path(rtrim($rootDir, '/') . PATH_SEPARATOR . get_include_path());
	defined('OJUBA_BOOT') || define('OJUBA_BOOT', 'install');
	require_once $rootDir . 'includes/functions.php';

	$username = trim($_POST['owner_username'] ?? '');
	$email = trim($_POST['owner_email'] ?? '');
	$password = (string) ($_POST['owner_password'] ?? '');
	$confirm = (string) ($_POST['owner_confirm'] ?? '');

	if ($username === '' || $email === '') {
		$errors[] = tr('اسم المستخدم والبريد الإلكتروني مطلوبان', 'Username and email are required');
	} elseif (check($email, "email")) {
		$errors[] = tr('صيغة البريد الإلكتروني غير صحيحة', 'Invalid email address');
	} elseif (!isPasswordStrong($password)) {
		$errors[] = tr('كلمة المرور يجب ألا تقل عن 8 حروف وتحتوي على حرف ورقم على الأقل', 'Password must be at least 8 characters with at least one letter and one number');
	} elseif ($password !== $confirm) {
		$errors[] = tr('كلمتا المرور غير متطابقتين', 'Passwords do not match');
	} else {
		global $con;
		$existing = (int) $con->query("SELECT COUNT(*) FROM admins")->fetchColumn();
		if ($existing > 0) {
			// حساب مالك تم إنشاؤه بالفعل (على الأرجح صفحة أُعيد تحميلها) — تابع مباشرة
			$_SESSION['install_just_done'] = true;
			header('Location: ?step=6');
			exit;
		}
		$hashed = password_hash(hash('sha512', $password), PASSWORD_BCRYPT);
		dbInsert("admins", "username, email, password, role, status, date", [safer($username), safer($email), $hashed, 'owner', 'active', date('Y-m-d H:i:s')]);
		// لغة لوحة التحكم للمالك = لغة التثبيت
		if (INSTALL_LANG === 'en' && function_exists('adminLangEnsure')) {
			try {
				adminLangEnsure();
				$con->prepare("UPDATE admins SET lang = 'en' WHERE email = ?")->execute([safer($email)]);
				if (function_exists('adminLangSetCookie')) {
					adminLangSetCookie('en');
				}
			} catch (\Throwable $e) {
			}
		}
		$allowPing = !empty($_POST['ojuba_ping']);
		if (function_exists('saveSetting')) {
			saveSetting('ojuba_ping', $allowPing ? '1' : '0');
		}
		$site['ojuba_ping'] = $allowPing ? '1' : '0';
		if ($allowPing && function_exists('ojubaPing')) {
			ojubaPing('install');
		}
		$_SESSION['install_just_done'] = true;
		header('Location: ?step=6');
		exit;
	}
}

// ===== فحوصات المتطلبات (الخطوة 1) =====
$requirements = [
	['label' => tr('إصدار PHP 8.1 أو أحدث', 'PHP 8.1 or newer'), 'ok' => version_compare(PHP_VERSION, '8.1.0', '>=')],
	['label' => tr('امتداد PDO MySQL', 'PDO MySQL extension'), 'ok' => extension_loaded('pdo_mysql')],
	['label' => tr('امتداد mbstring', 'mbstring extension'), 'ok' => extension_loaded('mbstring')],
	['label' => tr('امتداد cURL', 'cURL extension'), 'ok' => extension_loaded('curl')],
	['label' => tr('امتداد ZipArchive', 'ZipArchive extension'), 'ok' => class_exists('ZipArchive')],
	['label' => tr('امتداد GD (معالجة الصور)', 'GD extension (image processing)'), 'ok' => extension_loaded('gd')],
	['label' => tr('إمكانية الكتابة على includes/', 'includes/ is writable'), 'ok' => is_writable($rootDir . 'includes') || !is_dir($rootDir . 'includes')],
	['label' => tr('إمكانية الكتابة على files/', 'files/ is writable'), 'ok' => is_dir($rootDir . 'files') ? is_writable($rootDir . 'files') : true],
];
$hardFail = false;
foreach ($requirements as $r) {
	if (!$r['ok']) {
		$hardFail = true;
	}
}

function installerLayout($step, $title, $bodyHtml, $errors = [], $extraHead = '')
{
	$steps = ['1' => tr('المتطلبات', 'Requirements'), '2' => tr('قاعدة البيانات', 'Database'), '3' => tr('معلومات الموقع', 'Site information'), '4' => tr('استيراد البنية', 'Import schema'), '5' => tr('حساب المالك', 'Owner account')];
	ob_start();
?>
	<!doctype html>
	<html lang="<?php echo INSTALL_LANG; ?>" dir="<?php echo INSTALL_LANG === 'en' ? 'ltr' : 'rtl'; ?>">

	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo tr('تثبيت أُعجوبة', 'Install Ojuba'); ?> — <?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
		<link rel="preconnect" href="https://fonts.googleapis.com">
		<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
		<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@200;300;400;500;700;800;900&display=swap" rel="stylesheet">
		<style>
			body {
				font-family: 'Tajawal', Segoe UI, Tahoma, Arial, sans-serif;
				background: #f4f3fb;
				margin: 0;
				color: #1b1730
			}

			.wrap {
				max-width: 640px;
				margin: 40px auto;
				padding: 0 20px
			}

			.card {
				background: #fff;
				border-radius: 14px;
				box-shadow: 0 8px 30px rgba(30, 20, 80, .08);
				padding: 32px
			}

			h1 {
				font-size: 22px;
				margin: 0 0 4px
			}

			.sub {
				color: #847f9c;
				margin: 0 0 24px;
				font-size: 14px
			}

			.steps {
				display: flex;
				gap: 8px;
				margin-bottom: 28px;
				flex-wrap: wrap
			}

			.steps span {
				flex: 1;
				text-align: center;
				padding: 8px 4px;
				border-radius: 8px;
				font-size: 12px;
				background: #f0eefb;
				color: #847f9c
			}

			.steps span.active {
				background: #5b3df6;
				color: #fff;
				font-weight: bold
			}

			label {
				display: block;
				margin: 14px 0 6px;
				font-size: 14px;
				font-weight: 600
			}

			input[type=text],
			input[type=email],
			input[type=password],
			select,
			textarea {
				width: 100%;
				padding: 10px 12px;
				border: 1px solid #e2e0f0;
				border-radius: 8px;
				font-size: 14px;
				box-sizing: border-box;
				font-family: 'Tajawal'
			}

			textarea {
				resize: vertical;
				min-height: 70px
			}

			button {
				margin-top: 22px;
				background: #5b3df6;
				color: #fff;
				border: 0;
				padding: 12px 22px;
				border-radius: 8px;
				font-size: 15px;
				cursor: pointer
			}

			button:hover {
				background: #4a2fe0
			}

			a.btn {
				display: inline-block;
				margin-top: 22px;
				background: #5b3df6;
				color: #fff;
				padding: 12px 22px;
				border-radius: 8px;
				text-decoration: none;
				font-size: 15px
			}

			.req {
				display: flex;
				justify-content: space-between;
				padding: 10px 0;
				border-bottom: 1px solid #f0eefb;
				font-size: 14px
			}

			.ok {
				color: #1fa971;
				font-weight: bold
			}

			.bad {
				color: #e5484d;
				font-weight: bold
			}

			.err {
				background: #fdecec;
				color: #c92a2a;
				padding: 10px 14px;
				border-radius: 8px;
				margin-bottom: 14px;
				font-size: 14px
			}

			code {
				background: #f0eefb;
				padding: 2px 6px;
				border-radius: 4px
			}

			.hint {
				color: #847f9c;
				font-size: 12px;
				margin-top: 4px
			}

			fieldset {
				border: 1px solid #f0eefb;
				border-radius: 10px;
				padding: 12px 14px 4px;
				margin-top: 18px
			}

			legend {
				padding: 0 6px;
				font-size: 13px;
				font-weight: 600;
				color: #5b3df6
			}

			.done{text-align:center}
			.done-ic{width:64px;height:64px;margin:6px auto 12px;border-radius:50%;background:#e8f8f0;color:#1fa971;font-size:32px;line-height:64px;font-weight:bold}
			.done-lead{font-size:17px;font-weight:700;margin:0 0 6px}
			.done-thanks{color:#847f9c;font-size:14px;margin:0 0 16px}
			.warn{background:#fff7e6;border:1px solid #ffe2a8;color:#7a5200;border-radius:10px;padding:10px 12px;font-size:13px;text-align:right}
			.warn code{background:#fff;padding:1px 6px;border-radius:4px}
			a.btn.btn-ghost{background:#f1effc;color:#5b3df6;margin-inline-start:6px}
			a.btn.btn-ghost:hover{background:#e7e3fb}
			.links{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:24px;padding-top:18px;border-top:1px solid #f0eefb}
			.links a{display:block;border:1px solid #e9e6f7;border-radius:12px;padding:12px 8px;text-decoration:none;color:#1d1a2e;transition:.15s}
			.links a:hover{border-color:#5b3df6;box-shadow:0 6px 18px rgba(91,61,246,.12);transform:translateY(-1px)}
			.links b{display:block;font-size:14px;color:#5b3df6}
			.links span{display:block;font-size:12px;color:#847f9c;margin-top:3px}
			label.check{display:flex;gap:10px;align-items:flex-start;font-weight:600;margin-top:18px;background:#f8f7fd;border:1px solid #eeebfa;border-radius:10px;padding:12px;cursor:pointer}
			label.check input{margin-top:3px;width:17px;height:17px;flex:none;accent-color:#5b3df6}
			label.check small{display:block;font-weight:400;color:#847f9c;font-size:12px;margin-top:4px;line-height:1.7}
			@media (max-width:560px){.links{grid-template-columns:1fr}}

			.top{display:flex;align-items:center;justify-content:space-between;gap:10px}
			.lang-sw{font-size:13px;color:#5b3df6;text-decoration:none;border:1px solid #e2e0f0;border-radius:999px;padding:5px 12px;white-space:nowrap}
			.lang-sw:hover{background:#f1effc}
			html[dir=ltr] .warn{text-align:left}
			.langs{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:8px}
			.langs a{display:block;text-align:center;border:1px solid #e9e6f7;border-radius:14px;padding:26px 12px;text-decoration:none;color:#1d1a2e;transition:.15s}
			.langs a:hover{border-color:#5b3df6;box-shadow:0 6px 18px rgba(91,61,246,.12);transform:translateY(-1px)}
			.langs b{display:block;font-size:20px;color:#5b3df6}
			.langs span{display:block;font-size:13px;color:#847f9c;margin-top:6px}
			.select2-container {
				margin-top: 2px
			}
		</style>
		<?php echo $extraHead; ?>
	</head>

	<body>
		<div class="wrap">
			<div class="card">
				<div class="top"><h1><?php echo (int) $step === 0 ? 'تثبيت أُعجوبة · Install Ojuba' : tr('تثبيت أُعجوبة', 'Install Ojuba'); ?></h1><?php if ($step >= 1 && $step <= 5): ?><a class="lang-sw" href="?step=<?php echo (int) $step; ?>&amp;lang=<?php echo INSTALL_LANG === 'en' ? 'ar' : 'en'; ?>"><?php echo INSTALL_LANG === 'en' ? 'العربية' : 'English'; ?></a><?php endif; ?></div>
				<p class="sub"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></p>
				<div class="steps"<?php echo (int) $step === 0 ? ' style="display:none"' : ''; ?>>
					<?php foreach ($steps as $n => $label): ?>
						<span class="<?php echo ((int) $n === (int) $step) ? 'active' : ''; ?>"><?php echo $n; ?>. <?php echo $label; ?></span>
					<?php endforeach; ?>
				</div>
				<?php foreach ($errors as $e): ?>
					<div class="err"><?php echo htmlspecialchars($e, ENT_QUOTES, 'UTF-8'); ?></div>
				<?php endforeach; ?>
				<?php echo $bodyHtml; ?>
			</div>
		</div>
	</body>

	</html>
<?php
	return ob_get_clean();
}

// ===== عرض الخطوة الحالية =====
if ($installedAlready) {
	http_response_code(403);
	echo installerLayout(6, tr('أُعجوبة مثبّت', 'Ojuba is installed'), installerFinishHtml(false), []);
	exit;
}
if ($needLangChoice && $step === 1) {
	ob_start();
?>
	<div class="langs">
		<a href="?step=1&amp;lang=ar" lang="ar" dir="rtl"><b>العربية</b><span>ثبّت أُعجوبة بالعربية</span></a>
		<a href="?step=1&amp;lang=en" lang="en" dir="ltr"><b>English</b><span>Install Ojuba in English</span></a>
	</div>
<?php
	echo installerLayout(0, 'اختر لغة التثبيت — Choose the installation language', ob_get_clean(), []);
	exit;
}
if ($step === 1) {
	ob_start();
?>
	<?php foreach ($requirements as $r): ?>
		<div class="req"><span><?php echo htmlspecialchars($r['label'], ENT_QUOTES, 'UTF-8'); ?></span><span class="<?php echo $r['ok'] ? 'ok' : 'bad'; ?>"><?php echo $r['ok'] ? tr('جاهز ✓', 'Ready ✓') : tr('غير متوفر ✗', 'Missing ✗'); ?></span></div>
	<?php endforeach; ?>
	<?php if ($hardFail): ?>
		<p style="color:#c92a2a;margin-top:16px"><?php echo tr('يجب توفير المتطلبات الناقصة أعلاه قبل المتابعة.', 'Please provide the missing requirements above before continuing.'); ?></p>
	<?php else: ?>
		<a class="btn" href="?step=2"><?php echo tr('متابعة', 'Continue'); ?></a>
	<?php endif; ?>
<?php
	echo installerLayout(1, tr('فحص متطلبات السيرفر', 'Server requirements check'), ob_get_clean(), $errors);
} elseif ($step === 2) {
	ob_start();
?>
	<form method="post" action="?step=2">
		<label><?php echo tr('عنوان سيرفر قاعدة البيانات (Host)', 'Database server (Host)'); ?></label>
		<input type="text" name="db_host" value="<?php echo htmlspecialchars($dbFormValues['host'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<label><?php echo tr('اسم المستخدم', 'Username'); ?></label>
		<input type="text" name="db_user" value="<?php echo htmlspecialchars($dbFormValues['user'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<label><?php echo tr('كلمة المرور', 'Password'); ?></label>
		<input type="password" name="db_pass" value="">
		<label><?php echo tr('اسم قاعدة البيانات', 'Database name'); ?></label>
		<input type="text" name="db_name" value="<?php echo htmlspecialchars($dbFormValues['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<button type="submit" name="db_submit"><?php echo tr('اختبار الاتصال والمتابعة', 'Test connection and continue'); ?></button>
	</form>
<?php
	echo installerLayout(2, tr('بيانات الاتصال بقاعدة البيانات', 'Database connection details'), ob_get_clean(), $errors);
} elseif ($step === 3) {
	$biz = installerBusinessTypeOptions();
	ob_start();
?>
	<form method="post" action="?step=3" id="siteInfoForm">
		<label><?php echo tr('رابط الموقع الكامل', 'Full site URL'); ?></label>
		<input type="text" name="site_url" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['site_url'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<p class="hint"><?php echo tr('مثال: https://example.com/ — إن كان السكربت داخل مجلد فرعي أضِفه هنا (مثل https://example.com/site/)، وسيُشتَق اسم المجلد الفرعي تلقائياً من هذا الرابط.', 'Example: https://example.com/ — if the script is in a subfolder include it (e.g. https://example.com/site/); the subfolder is detected from this URL automatically.'); ?></p>

		<label><?php echo tr('لغة الموقع', 'Site language'); ?></label>
		<select name="language_mode" id="language_mode_select">
			<option value="both" <?php echo $siteInfoValues['language_mode'] === 'both' ? 'selected' : ''; ?>><?php echo tr('العربية والإنجليزية معاً', 'Arabic and English'); ?></option>
			<option value="ar" <?php echo $siteInfoValues['language_mode'] === 'ar' ? 'selected' : ''; ?>><?php echo tr('العربية فقط', 'Arabic only'); ?></option>
			<option value="en" <?php echo $siteInfoValues['language_mode'] === 'en' ? 'selected' : ''; ?>><?php echo tr('الإنجليزية فقط', 'English only'); ?></option>
		</select>

		<div id="default_language_box">
			<label><?php echo tr('اللغة الافتراضية للزوار', 'Default language for visitors'); ?></label>
			<select name="default_language">
				<option value="ar" <?php echo ($siteInfoValues['default_language'] ?? 'ar') === 'ar' ? 'selected' : ''; ?>><?php echo tr('العربية', 'Arabic — العربية'); ?></option>
				<option value="en" <?php echo ($siteInfoValues['default_language'] ?? 'ar') === 'en' ? 'selected' : ''; ?>><?php echo tr('English — الإنجليزية', 'English'); ?></option>
			</select>
			<p class="hint"><?php echo tr('اللغة التي يُفتح بها الموقع للزائر الجديد، ويمكنه التبديل للأخرى. يمكن تغييرها لاحقاً من إعدادات الموقع.', 'The language new visitors see first; they can switch to the other. You can change it later in the site settings.'); ?></p>
		</div>

		<fieldset class="lang-field lang-ar">
			<legend><?php echo tr('بيانات الموقع بالعربية', 'Site info in Arabic'); ?></legend>
			<label><?php echo tr('اسم الموقع', 'Site name (Arabic)'); ?></label>
			<input type="text" name="name" value="<?php echo htmlspecialchars($siteInfoValues['name'], ENT_QUOTES, 'UTF-8'); ?>">
			<label><?php echo tr('وصف الموقع', 'Site description (Arabic)'); ?></label>
			<textarea name="description"><?php echo htmlspecialchars($siteInfoValues['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
			<label><?php echo tr('الكلمات الدلالية (مفصولة بفاصلة)', 'Meta keywords in Arabic (comma separated)'); ?></label>
			<input type="text" name="site_metaTags" value="<?php echo htmlspecialchars($siteInfoValues['site_metaTags'], ENT_QUOTES, 'UTF-8'); ?>">
		</fieldset>

		<fieldset class="lang-field lang-en">
			<legend><?php echo tr('بيانات الموقع بالإنجليزية', 'Site info in English'); ?></legend>
			<label><?php echo tr('اسم الموقع بالإنجليزية', 'Site name'); ?></label>
			<input type="text" name="name_en" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['name_en'], ENT_QUOTES, 'UTF-8'); ?>">
			<label><?php echo tr('وصف الموقع بالإنجليزية', 'Site description'); ?></label>
			<textarea name="description_en" dir="ltr"><?php echo htmlspecialchars($siteInfoValues['description_en'], ENT_QUOTES, 'UTF-8'); ?></textarea>
			<label><?php echo tr('الكلمات الدلالية بالإنجليزية (مفصولة بفاصلة)', 'Meta keywords (comma separated)'); ?></label>
			<input type="text" name="site_metaTags_en" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['site_metaTags_en'], ENT_QUOTES, 'UTF-8'); ?>">
		</fieldset>

		<label><?php echo tr('نوع الموقع / النشاط', 'Site / business type'); ?></label>
		<select name="business_type" id="business_type_select">
			<?php foreach ($biz as $key => $label): ?>
				<option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $siteInfoValues['business_type'] === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="hint"><?php echo tr('يُستخدم لتوليد بيانات Schema.org المناسبة لنوع نشاطك تلقائياً بكل صفحات الموقع.', 'Used to generate the right Schema.org data for your business on every page automatically.'); ?></p>

		<button type="submit" name="site_submit"><?php echo tr('متابعة لاستيراد بنية قاعدة البيانات', 'Continue to import the database schema'); ?></button>
	</form>
	<script>
		function ojubaUpdateLangFields() {
			var mode = document.getElementById('language_mode_select').value;
			var showAr = (mode === 'both' || mode === 'ar');
			var showEn = (mode === 'both' || mode === 'en');
			var dl = document.getElementById('default_language_box');
			if (dl) dl.style.display = mode === 'both' ? '' : 'none';
			document.querySelectorAll('.lang-ar').forEach(function(el) {
				el.style.display = showAr ? '' : 'none';
				el.querySelectorAll('input,textarea').forEach(function(i) {
					i.required = showAr;
				});
			});
			document.querySelectorAll('.lang-en').forEach(function(el) {
				el.style.display = showEn ? '' : 'none';
				el.querySelectorAll('input,textarea').forEach(function(i) {
					i.required = showEn;
				});
			});
		}
		document.getElementById('language_mode_select').addEventListener('change', ojubaUpdateLangFields);
		ojubaUpdateLangFields();
		if (window.jQuery) {
			jQuery('#business_type_select').select2({
				width: '100%',
				dir: '<?php echo INSTALL_LANG === 'en' ? 'ltr' : 'rtl'; ?>'
			});
		}
	</script>
	<?php
	$extraHead = '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">'
		. '<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>'
		. '<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>';
	echo installerLayout(3, tr('معلومات الموقع', 'Site information'), ob_get_clean(), $errors, $extraHead);
} elseif ($step === 4) {
	ob_start();
	if (!empty($errors)) {
		echo '<p>' . tr('حدث خطأ أثناء استيراد بنية قاعدة البيانات — راجع الرسالة أعلاه، ثم أعد المحاولة.', 'An error occurred while importing the database schema — check the message above, then try again.') . '</p>';
		echo '<a class="btn" href="?step=4">' . tr('إعادة المحاولة', 'Try again') . '</a>';
	} else {
	?>
		<p><?php echo tr('تم إنشاء جداول قاعدة البيانات بنجاح', 'Database tables created successfully'); ?><?php echo $schemaResults ? ' (' . (int) $schemaResults['ok'] . tr(' جملة SQL نُفِّذت بنجاح)', ' SQL statements executed)') : tr(' (كانت مُجهَّزة مسبقاً)', ' (already prepared)'); ?>.</p>
		<a class="btn" href="?step=5"><?php echo tr('متابعة لإنشاء حساب المالك', 'Continue to create the owner account'); ?></a>
	<?php
	}
	echo installerLayout(4, tr('استيراد بنية قاعدة البيانات', 'Import database schema'), ob_get_clean(), []);
} elseif ($step === 5) {
	ob_start();
	?>
	<form method="post" action="?step=5">
		<label><?php echo tr('اسم المستخدم', 'Username'); ?></label>
		<input type="text" name="owner_username" required>
		<label><?php echo tr('البريد الإلكتروني', 'Email'); ?></label>
		<input type="email" name="owner_email" required>
		<label><?php echo tr('كلمة المرور (8 حروف على الأقل، حرف ورقم)', 'Password (at least 8 characters, a letter and a number)'); ?></label>
		<input type="password" name="owner_password" required>
		<label><?php echo tr('تأكيد كلمة المرور', 'Confirm password'); ?></label>
		<input type="password" name="owner_confirm" required>
		<label class="check"><input type="checkbox" name="ojuba_ping" value="1"> <span><?php echo tr('أسمح بإرسال إشعار لموقع أُعجوبة بأن السكربت ثُبّت هنا', 'Allow notifying the Ojuba website that the script is installed here'); ?><small><?php echo tr('يُرسل عند التثبيت وبعد كل تحديث: رابط الموقع واسمه ولغته ونوع نشاطه وإصدار السكربت وإصدار PHP فقط، لنعرف عدد المواقع التي تستخدم أُعجوبة ونحسّنه. ويُرسل لمتجرَي القوالب والإضافات رابط الموقع مع ما تثبّته منهما. لا يُرسل بريدك ولا اسم المستخدم ولا كلمة المرور، ويمكنك إيقافه لاحقاً من الإعدادات.', 'Sent at install and after each update: only the site URL, name, language, business type, script version and PHP version, so we know how many sites use Ojuba and can improve it. The theme and plugin stores also receive the site URL with what you install from them. Your email, username and password are never sent, and you can turn this off later in the settings.'); ?></small></span></label>
		<button type="submit" name="owner_submit"><?php echo tr('إنشاء الحساب وإنهاء التثبيت', 'Create account and finish'); ?></button>
	</form>
<?php
	echo installerLayout(5, tr('إنشاء حساب المالك (Owner)', 'Create the owner account'), ob_get_clean(), $errors);
} elseif ($step === 6) {
	unset($_SESSION['install_just_done']);
	echo installerLayout(6, tr('اكتمل التثبيت 🎉', 'Installation complete 🎉'), installerFinishHtml(true), []);
}
