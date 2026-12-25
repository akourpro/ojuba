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
		'organization'             => 'مؤسسة / شركة عامة',
		'local_business'           => 'نشاط تجاري له فرع أو موقع فعلي (محل، صالون، ورشة...)',
		'professional_service'     => 'شركة استشارات / خدمات مهنية (محاماة، محاسبة، تسويق...)',
		'restaurant'               => 'مطعم / مقهى',
		'store'                    => 'متجر / تجارة تجزئة',
		'medical_business'         => 'عيادة / مركز طبي',
		'educational_organization' => 'مؤسسة تعليمية / أكاديمية / مركز تدريب',
		'news_site'                => 'موقع إخباري',
		'sports_site'              => 'موقع / نادي رياضي',
		'blog_site'                => 'موقع مقالات / مدونة',
		'person'                   => 'معرض أعمال شخصي / فريلانسر',
		'other'                    => 'أخرى',
	];
}

// ===== الخطوة 2: استقبال بيانات قاعدة البيانات، الاختبار، ثم كتابة config.php =====
if ($step === 2 && isset($_POST['db_submit'])) {
	$dbFormValues['host'] = trim($_POST['db_host'] ?? 'localhost');
	$dbFormValues['user'] = trim($_POST['db_user'] ?? 'root');
	$dbFormValues['pass'] = (string) ($_POST['db_pass'] ?? '');
	$dbFormValues['name'] = trim($_POST['db_name'] ?? '');

	if ($dbFormValues['name'] === '') {
		$errors[] = 'اسم قاعدة البيانات مطلوب';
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
				. "ini_set('display_errors', 1);\n"
				. "ini_set('display_startup_errors', 1);\n"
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
				$errors[] = 'تعذّر الكتابة إلى includes/config.php — تأكد من صلاحيات الكتابة على المجلد';
			} else {
				header('Location: ?step=3');
				exit;
			}
		} catch (\Throwable $e) {
			$errors[] = 'فشل الاتصال بقاعدة البيانات: ' . $e->getMessage();
		}
	}
}

//  الخطوة 3: معلومات الموقع (رابط الموقع، اللغة، الاسم/الوصف/الكلمات
$siteInfoDefaults = [
	'site_url' => installerDetectSiteUrl(),
	'language_mode' => 'both',
	'default_language' => 'ar',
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
		$errors[] = 'رابط الموقع مطلوب، ويجب أن يبدأ بـ http:// أو https://';
	}
	if ($needsAr && ($siteInfoValues['name'] === '' || $siteInfoValues['description'] === '' || $siteInfoValues['site_metaTags'] === '')) {
		$errors[] = 'اسم الموقع ووصفه وكلماته الدلالية بالعربية مطلوبة (اخترت لغة عربية)';
	}
	if ($needsEn && ($siteInfoValues['name_en'] === '' || $siteInfoValues['description_en'] === '' || $siteInfoValues['site_metaTags_en'] === '')) {
		$errors[] = 'اسم الموقع ووصفه وكلماته الدلالية بالإنجليزية مطلوبة (اخترت لغة إنجليزية)';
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
				$errors[] = 'تعذّر قراءة ملف db.sql داخل مجلد install/';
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
		$errors[] = 'تعذّر الاتصال بقاعدة البيانات ببيانات config.php الحالية: ' . $e->getMessage();
	}
}

// ===== إشعار موقع أُعجوبة بالتثبيت (اختياري، فقط بموافقة صاحب الموقع) =====
// يرسل: رابط الموقع واسمه ولغته ونوع نشاطه وإصدار السكربت وإصدار PHP ومعرّفاً عشوائياً للتركيبة.
// لا يرسل البريد ولا اسم المستخدم ولا أي بيانات دخول. أي فشل يُتجاهل ولا يعطّل التثبيت.
define('OJUBA_INSTALL_PING_URL', 'https://ojuba.net/api/plugin.php?plugin=ojuba-installs&action=ping');

function installerPingPayload($rootDir, PDO $con)
{
	$get = function ($name) use ($con) {
		$st = $con->prepare("SELECT value FROM settings WHERE name = ? LIMIT 1");
		$st->execute([$name]);
		return (string) $st->fetchColumn();
	};
	$installId = $get('install_id');
	if ($installId === '') {
		$installId = bin2hex(random_bytes(16));
		try {
			$con->prepare("INSERT INTO settings (name, value) VALUES ('install_id', ?)")->execute([$installId]);
		} catch (\Throwable $e) {
		}
	}
	return [
		'install_id' => $installId,
		'site_url' => $get('site_url'),
		'name' => $get('name'),
		'name_en' => $get('name_en'),
		'language_mode' => $get('language_mode'),
		'business_type' => $get('business_type'),
		'version' => trim((string) @file_get_contents($rootDir . 'VERSION')),
		'php' => PHP_VERSION,
		'event' => 'install',
	];
}

function installerSendPing(array $payload)
{
	$body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if (function_exists('curl_init')) {
		$ch = curl_init(OJUBA_INSTALL_PING_URL);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Ojuba-Installer'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT => 5,
		]);
		$res = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		return $res !== false && $code >= 200 && $code < 300;
	}
	$ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nUser-Agent: Ojuba-Installer\r\n", 'content' => $body, 'timeout' => 5]]);
	return @file_get_contents(OJUBA_INSTALL_PING_URL, false, $ctx) !== false;
}

// ===== صفحة اكتمال التثبيت (تُعرض أيضاً عند زيارة install/ لموقع مثبّت) =====
function installerFinishHtml($justInstalled)
{
	ob_start();
	?>
	<div class="done">
		<div class="done-ic">✓</div>
		<p class="done-lead"><?php echo $justInstalled ? 'تم تثبيت أُعجوبة بنجاح، وأصبح موقعك جاهزاً.' : 'أُعجوبة مثبّت بالفعل على هذا الموقع.'; ?></p>
		<p class="done-thanks">الحمدلله الذي سخّر لنا هذا، شكراً لاستخدامكم أُعجوبة.</p>
		<div class="warn"><b>مهم:</b> احذف مجلد <code>install/</code> بالكامل من الاستضافة الآن لأسباب أمنية.</div>
		<a class="btn" href="../abma/auth/login">الدخول إلى لوحة التحكم</a>
		<a class="btn btn-ghost" href="../">عرض الموقع</a>
		<div class="links">
			<a href="https://ojuba.net" target="_blank" rel="noopener"><b>الموقع الرسمي</b><span>الأخبار والدروس والدعم</span></a>
			<a href="https://styles.ojuba.net" target="_blank" rel="noopener"><b>متجر القوالب</b><span>قوالب جاهزة لكل نشاط</span></a>
			<a href="https://plugins.ojuba.net" target="_blank" rel="noopener"><b>متجر الإضافات</b><span>مزايا إضافية لموقعك</span></a>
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
		$errors[] = 'اسم المستخدم والبريد الإلكتروني مطلوبان';
	} elseif (check($email, "email")) {
		$errors[] = 'صيغة البريد الإلكتروني غير صحيحة';
	} elseif (!isPasswordStrong($password)) {
		$errors[] = 'كلمة المرور يجب ألا تقل عن 8 حروف وتحتوي على حرف ورقم على الأقل';
	} elseif ($password !== $confirm) {
		$errors[] = 'كلمتا المرور غير متطابقتين';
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
		$allowPing = !empty($_POST['ojuba_ping']);
		if (function_exists('saveSetting')) {
			saveSetting('ojuba_ping', $allowPing ? '1' : '0');
		}
		if ($allowPing) {
			try {
				installerSendPing(installerPingPayload($rootDir, $con));
			} catch (\Throwable $e) {
			}
		}
		$_SESSION['install_just_done'] = true;
		header('Location: ?step=6');
		exit;
	}
}

// ===== فحوصات المتطلبات (الخطوة 1) =====
$requirements = [
	['label' => 'إصدار PHP 8.1 أو أحدث', 'ok' => version_compare(PHP_VERSION, '8.1.0', '>=')],
	['label' => 'امتداد PDO MySQL', 'ok' => extension_loaded('pdo_mysql')],
	['label' => 'امتداد mbstring', 'ok' => extension_loaded('mbstring')],
	['label' => 'امتداد cURL', 'ok' => extension_loaded('curl')],
	['label' => 'امتداد ZipArchive', 'ok' => class_exists('ZipArchive')],
	['label' => 'امتداد GD (معالجة الصور)', 'ok' => extension_loaded('gd')],
	['label' => 'إمكانية الكتابة على includes/', 'ok' => is_writable($rootDir . 'includes') || !is_dir($rootDir . 'includes')],
	['label' => 'إمكانية الكتابة على files/', 'ok' => is_dir($rootDir . 'files') ? is_writable($rootDir . 'files') : true],
];
$hardFail = false;
foreach ($requirements as $r) {
	if (!$r['ok']) {
		$hardFail = true;
	}
}

function installerLayout($step, $title, $bodyHtml, $errors = [], $extraHead = '')
{
	$steps = ['1' => 'المتطلبات', '2' => 'قاعدة البيانات', '3' => 'معلومات الموقع', '4' => 'استيراد البنية', '5' => 'حساب المالك'];
	ob_start();
?>
	<!doctype html>
	<html lang="ar" dir="rtl">

	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>تثبيت أُعجوبة — <?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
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

			.select2-container {
				margin-top: 2px
			}
		</style>
		<?php echo $extraHead; ?>
	</head>

	<body>
		<div class="wrap">
			<div class="card">
				<h1>تثبيت أُعجوبة</h1>
				<p class="sub"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></p>
				<div class="steps">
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
	echo installerLayout(6, 'أُعجوبة مثبّت', installerFinishHtml(false), []);
	exit;
}
if ($step === 1) {
	ob_start();
?>
	<?php foreach ($requirements as $r): ?>
		<div class="req"><span><?php echo htmlspecialchars($r['label'], ENT_QUOTES, 'UTF-8'); ?></span><span class="<?php echo $r['ok'] ? 'ok' : 'bad'; ?>"><?php echo $r['ok'] ? 'جاهز ✓' : 'غير متوفر ✗'; ?></span></div>
	<?php endforeach; ?>
	<?php if ($hardFail): ?>
		<p style="color:#c92a2a;margin-top:16px">يجب توفير المتطلبات الناقصة أعلاه قبل المتابعة.</p>
	<?php else: ?>
		<a class="btn" href="?step=2">متابعة</a>
	<?php endif; ?>
<?php
	echo installerLayout(1, 'فحص متطلبات السيرفر', ob_get_clean(), $errors);
} elseif ($step === 2) {
	ob_start();
?>
	<form method="post" action="?step=2">
		<label>عنوان سيرفر قاعدة البيانات (Host)</label>
		<input type="text" name="db_host" value="<?php echo htmlspecialchars($dbFormValues['host'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<label>اسم المستخدم</label>
		<input type="text" name="db_user" value="<?php echo htmlspecialchars($dbFormValues['user'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<label>كلمة المرور</label>
		<input type="password" name="db_pass" value="">
		<label>اسم قاعدة البيانات</label>
		<input type="text" name="db_name" value="<?php echo htmlspecialchars($dbFormValues['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<button type="submit" name="db_submit">اختبار الاتصال والمتابعة</button>
	</form>
<?php
	echo installerLayout(2, 'بيانات الاتصال بقاعدة البيانات', ob_get_clean(), $errors);
} elseif ($step === 3) {
	$biz = installerBusinessTypeOptions();
	ob_start();
?>
	<form method="post" action="?step=3" id="siteInfoForm">
		<label>رابط الموقع الكامل</label>
		<input type="text" name="site_url" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['site_url'], ENT_QUOTES, 'UTF-8'); ?>" required>
		<p class="hint">مثال: https://example.com/ — إن كان السكربت داخل مجلد فرعي أضِفه هنا (مثل https://example.com/site/)، وسيُشتَق اسم المجلد الفرعي تلقائياً من هذا الرابط.</p>

		<label>لغة الموقع</label>
		<select name="language_mode" id="language_mode_select">
			<option value="both" <?php echo $siteInfoValues['language_mode'] === 'both' ? 'selected' : ''; ?>>العربية والإنجليزية معاً</option>
			<option value="ar" <?php echo $siteInfoValues['language_mode'] === 'ar' ? 'selected' : ''; ?>>العربية فقط</option>
			<option value="en" <?php echo $siteInfoValues['language_mode'] === 'en' ? 'selected' : ''; ?>>الإنجليزية فقط</option>
		</select>

		<div id="default_language_box">
			<label>اللغة الافتراضية للزوار</label>
			<select name="default_language">
				<option value="ar" <?php echo ($siteInfoValues['default_language'] ?? 'ar') === 'ar' ? 'selected' : ''; ?>>العربية</option>
				<option value="en" <?php echo ($siteInfoValues['default_language'] ?? 'ar') === 'en' ? 'selected' : ''; ?>>English — الإنجليزية</option>
			</select>
			<p class="hint">اللغة التي يُفتح بها الموقع للزائر الجديد، ويمكنه التبديل للأخرى. يمكن تغييرها لاحقاً من إعدادات الموقع.</p>
		</div>

		<fieldset class="lang-field lang-ar">
			<legend>بيانات الموقع بالعربية</legend>
			<label>اسم الموقع</label>
			<input type="text" name="name" value="<?php echo htmlspecialchars($siteInfoValues['name'], ENT_QUOTES, 'UTF-8'); ?>">
			<label>وصف الموقع</label>
			<textarea name="description"><?php echo htmlspecialchars($siteInfoValues['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
			<label>الكلمات الدلالية (مفصولة بفاصلة)</label>
			<input type="text" name="site_metaTags" value="<?php echo htmlspecialchars($siteInfoValues['site_metaTags'], ENT_QUOTES, 'UTF-8'); ?>">
		</fieldset>

		<fieldset class="lang-field lang-en">
			<legend>Site info in English</legend>
			<label>Site name</label>
			<input type="text" name="name_en" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['name_en'], ENT_QUOTES, 'UTF-8'); ?>">
			<label>Site description</label>
			<textarea name="description_en" dir="ltr"><?php echo htmlspecialchars($siteInfoValues['description_en'], ENT_QUOTES, 'UTF-8'); ?></textarea>
			<label>Meta keywords (comma separated)</label>
			<input type="text" name="site_metaTags_en" dir="ltr" value="<?php echo htmlspecialchars($siteInfoValues['site_metaTags_en'], ENT_QUOTES, 'UTF-8'); ?>">
		</fieldset>

		<label>نوع الموقع / النشاط</label>
		<select name="business_type" id="business_type_select">
			<?php foreach ($biz as $key => $label): ?>
				<option value="<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $siteInfoValues['business_type'] === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="hint">يُستخدم لتوليد بيانات Schema.org المناسبة لنوع نشاطك تلقائياً بكل صفحات الموقع.</p>

		<button type="submit" name="site_submit">متابعة لاستيراد بنية قاعدة البيانات</button>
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
				dir: 'rtl'
			});
		}
	</script>
	<?php
	$extraHead = '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">'
		. '<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>'
		. '<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>';
	echo installerLayout(3, 'معلومات الموقع', ob_get_clean(), $errors, $extraHead);
} elseif ($step === 4) {
	ob_start();
	if (!empty($errors)) {
		echo '<p>حدث خطأ أثناء استيراد بنية قاعدة البيانات — راجع الرسالة أعلاه، ثم أعد المحاولة.</p>';
		echo '<a class="btn" href="?step=4">إعادة المحاولة</a>';
	} else {
	?>
		<p>تم إنشاء جداول قاعدة البيانات بنجاح<?php echo $schemaResults ? ' (' . (int) $schemaResults['ok'] . ' جملة SQL نُفِّذت بنجاح)' : ' (كانت مُجهَّزة مسبقاً)'; ?>.</p>
		<a class="btn" href="?step=5">متابعة لإنشاء حساب المالك</a>
	<?php
	}
	echo installerLayout(4, 'استيراد بنية قاعدة البيانات', ob_get_clean(), []);
} elseif ($step === 5) {
	ob_start();
	?>
	<form method="post" action="?step=5">
		<label>اسم المستخدم</label>
		<input type="text" name="owner_username" required>
		<label>البريد الإلكتروني</label>
		<input type="email" name="owner_email" required>
		<label>كلمة المرور (8 حروف على الأقل، حرف ورقم)</label>
		<input type="password" name="owner_password" required>
		<label>تأكيد كلمة المرور</label>
		<input type="password" name="owner_confirm" required>
		<label class="check"><input type="checkbox" name="ojuba_ping" value="1"> <span>أسمح بإرسال إشعار لموقع أُعجوبة بأن السكربت ثُبّت هنا<small>يُرسل مرة واحدة: رابط الموقع واسمه ولغته ونوع نشاطه وإصدار السكربت وإصدار PHP فقط، لنعرف عدد المواقع التي تستخدم أُعجوبة ونحسّنه. لا يُرسل بريدك ولا اسم المستخدم ولا كلمة المرور.</small></span></label>
		<button type="submit" name="owner_submit">إنشاء الحساب وإنهاء التثبيت</button>
	</form>
<?php
	echo installerLayout(5, 'إنشاء حساب المالك (Owner)', ob_get_clean(), $errors);
} elseif ($step === 6) {
	unset($_SESSION['install_just_done']);
	echo installerLayout(6, 'اكتمل التثبيت 🎉', installerFinishHtml(true), []);
}
