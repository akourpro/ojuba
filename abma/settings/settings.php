<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<title>الإعدادات</title>
<h4 class="py-3 mb-4"><span class="text-muted fw-light">الاعدادات /</span> إعدادات الموقع</h4>
<?php
if (isset($_POST['submit'])) {
    $csrf->verify();

    if (!empty(safer($_POST['name'])) or !empty(safer($_POST['description'])) or !empty(safer($_POST['site_metaTags']))) {

        if (!empty($_FILES['logo']['name'])) { // التحقق من وجود صورة جديدة
            unlink("../../files/images/" . $site['logo']);
            $logoName = "logo";
            $up = up($logoName, "logo", "../../files/images", 20);
            if ($up == "uploaded_done") {
                $columns = "value = ?";
                $values = [$filename, "logo"];
                dbUpdate("settings", $columns, $values, "WHERE name = ?");
            }
        }
        if (!empty($_FILES['banner']['name'])) { // التحقق من وجود صورة جديدة
            unlink("../../files/images/banner.png");
            $up = up("banner.png", "banner", "../../files/images", 20);
        }
        if (!empty($_FILES['logo_color']['name'])) { // التحقق من وجود لوقو ملون جديد
            unlink("../../files/images/" . $site['logo_color']);
            $up = up("logo-color.png", "logo_color", "../../files/images", 20);
        }
        // Update query
        $settingsData = [
            'name' => safer($_POST['name']),
            'name_en' => safer($_POST['name_en']),
            'site_mail' => safer($_POST['site_mail']),
            'description' => safer($_POST['description']),
            'description_en' => safer($_POST['description_en']),
            'site_phone' => safer($_POST['site_phone']),
            'site_metaTags' => safer($_POST['site_metaTags']),
            'site_metaTags_en' => safer($_POST['site_metaTags_en']),
            'indexnow' => safer($_POST['indexnow']),
            'whatsapp_number' => safer($_POST['whatsapp_number']),
            'facebook' => safer($_POST['facebook']),
            'twitter' => safer($_POST['twitter']),
            'instagram' => safer($_POST['instagram']),
            'github' => safer($_POST['github']),
            'snapchat' => safer($_POST['snapchat']),
            'discord' => safer($_POST['discord']),
            'linkedin' => safer($_POST['linkedin']),
            'youtube' => safer($_POST['youtube']),
            'pdf' => safer($_POST['pdf']),
            'telegram' => safer($_POST['telegram']),
            'smtp_host' => safer($_POST['smtp_host']),
            'smtp_user' => safer($_POST['smtp_user']),
            'smtp_pass' => safer($_POST['smtp_pass']),
            'maps' => safer($_POST['maps']),
            'location' => safer($_POST['location']),
            'location_en' => safer($_POST['location_en'])
        ];

        // حلقة لتحديث البيانات
        foreach ($settingsData as $name => $value) {
            $columns = "value = ?";
            $vars = [$value];
            $where = "WHERE name = ?";
            dbUpdate("settings", $columns, array_merge($vars, [$name]), $where);
        }

        // إعدادات "لغة الموقع" و"نوع الموقع": نستخدم saveSetting() (إدراج أو تحديث)
        // بدل الحلقة أعلاه، لأنها قد لا تملك صفاً بجدول settings بعد في التركيبات القديمة
        $allowedLangModes = ['ar', 'en', 'both'];
        $languageMode = in_array($_POST['language_mode'] ?? '', $allowedLangModes, true) ? $_POST['language_mode'] : 'both';
        saveSetting('language_mode', $languageMode);
        $defaultLanguage = in_array($_POST['default_language'] ?? '', ['ar', 'en'], true) ? $_POST['default_language'] : 'ar';
        saveSetting('default_language', $defaultLanguage);

        $businessTypeOptions = businessTypeOptions();
        $businessType = isset($businessTypeOptions[$_POST['business_type'] ?? '']) ? $_POST['business_type'] : 'organization';
        saveSetting('business_type', $businessType);

        $tickerEnabled = isset($_POST['ticker_enabled']) ? 1 : 0;
        saveSetting('ticker_enabled', $tickerEnabled);
        $tickerSpeed = (int) ($_POST['ticker_speed'] ?? 26);
        if ($tickerSpeed < 6) $tickerSpeed = 6;
        if ($tickerSpeed > 120) $tickerSpeed = 120;
        saveSetting('ticker_speed', $tickerSpeed);

        // الذكاء الاصطناعي (الترجمة): المفتاح لا يُعرض بعد حفظه، والحقل الفارغ يُبقي المفتاح الحالي
        $aiProv = (string) ($_POST['ai_provider'] ?? '');
        saveSetting('ai_provider', isset(aiProviders()[$aiProv]) ? $aiProv : '');
        $aiModel = trim((string) ($_POST['ai_model'] ?? ''));
        saveSetting('ai_model', preg_match('/^[a-zA-Z0-9._:\/-]{2,80}$/', $aiModel) ? $aiModel : '');
        if (!empty($_POST['ai_key_remove'])) {
            saveSetting('ai_api_key', '');
        } elseif (trim((string) ($_POST['ai_api_key'] ?? '')) !== '') {
            saveSetting('ai_api_key', trim((string) $_POST['ai_api_key']));
        }

        saveSetting('images_webp', isset($_POST['images_webp']) ? '1' : '0');

        $pingBefore = (string) ($site['ojuba_ping'] ?? '0') === '1';
        $pingNow = isset($_POST['ojuba_ping']);
        saveSetting('ojuba_ping', $pingNow ? '1' : '0');
        $site['ojuba_ping'] = $pingNow ? '1' : '0';
        if ($pingNow && !$pingBefore && function_exists('ojubaPing')) {
            ojubaPing('enable');
            if (function_exists('marketReport')) {
                marketReport('plugins', true);
                marketReport('themes', true);
            }
        }
        if (!$pingNow && $pingBefore && function_exists('marketReportForget')) {
            marketReportForget();
        }

        $routeTypes = customizableRoutes();
        $submittedRoutes = [];
        foreach ($routeTypes as $type => $default) {
            $submittedRoutes[$type] = trim((string) ($_POST['route_' . $type] ?? ''));
        }
        $routeError = null;
        foreach ($submittedRoutes as $type => $value) {
            $check = validateRouteSlug($type, $value, $submittedRoutes);
            if ($check !== true) {
                $routeError = $check;
                break;
            }
        }
        $routeSaveWarning = null;
        if ($routeError === null) {
            foreach ($submittedRoutes as $type => $value) {
                saveSetting('route_' . $type, $value);
            }
            $htaccessResult = regenerateRouteHtaccess();
            if ($htaccessResult !== true) {
                $routeSaveWarning = $htaccessResult;
            }
        } else {
            $routeSaveWarning = $routeError;
        }

        if ($routeSaveWarning !== null) {
            sweet("warning", "تم الحفظ مع تنبيه", "تم تحديث اعدادات الموقع، لكن حدثت مشكلة بروابط المسارات: " . $routeSaveWarning, "settings");
        } else {
            sweet("success", "نجاح", "تم تحديث اعدادات الموقع بنجاح", "settings");
        }
    } else {
        sweet("error", "خطأ", "اسم الموقع و وصف الموقع و الكلمات المفتاحية هي حقول اجبارية");
    }
}
?>
<div class="card mb-4">
    <h5 class="card-header">ضبط اعدادات الموقع الأساسية</h5>
    <form class="card-body oj-settings-form" method="post" enctype="multipart/form-data">
        <h6>1. الاعدادات الأساسية</h6>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name" value="<?php echo $site['name']; ?>" placeholder="اسم الموقع" required>
                    <label>اسم الموقع</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="name_en" value="<?php echo $site['name_en']; ?>" placeholder="اسم الموقع بالانجليزي" required>
                    <label>اسم الموقع بالانجليزي</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <textarea class="form-control" name="description" placeholder="وصف الموقع" required><?php echo $site['description']; ?></textarea>
                    <label>وصف الموقع</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <textarea class="form-control" name="description_en" placeholder="وصف الموقع بالانجليزي" required><?php echo $site['description_en']; ?></textarea>
                    <label>وصف الموقع بالانجليزي</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <textarea class="form-control" name="site_metaTags" placeholder="الكلمات الدلالية" required><?php echo $site['site_metaTags']; ?></textarea>
                    <label>الكلمات الدلالية</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <textarea class="form-control" name="site_metaTags_en" placeholder="الكلمات الدلالية بالانجليزي" required><?php echo $site['site_metaTags_en']; ?></textarea>
                    <label>الكلمات الدلالية بالانجليزي</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="email" class="form-control" name="site_mail" value="<?php echo $site['site_mail']; ?>" placeholder="ايميل الموقع">
                    <label>ايميل الموقع</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" placeholder="جوال الموقع" name="site_phone" value="<?php echo $site['site_phone']; ?>">
                    <label>جوال الموقع</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" placeholder="رمز IndexNow" name="indexnow" value="<?php echo $site['indexnow']; ?>">
                    <label>رمز IndexNow</label>
                </div>
                <small class="form-text text-muted">يمكنك الحصول على رمز IndexNow من خلال <a href="https://www.indexnow.org/" target="_blank">IndexNow</a></small>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" placeholder="مثال: الرياض، حي التعاون" name="location" value="<?php echo $site['location']; ?>">
                    <label>وصف اللوكيشن بالعربي</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" placeholder="Example: Riyadh, Taawon" name="location_en" value="<?php echo $site['location_en']; ?>">
                    <label>وصف اللوكيشن بالانجليزي</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" placeholder="رابط خريطة Google" name="maps" value="<?php echo $site['maps']; ?>">
                    <label>رابط الخريطة</label>
                </div>
            </div>

            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <select class="form-select" name="language_mode" id="languageModeSelect">
                        <?php
                        $languageModeLabels = [
                            'both' => 'عربي وإنجليزي (لغتان)',
                            'ar'   => 'عربي فقط',
                            'en'   => 'إنجليزي فقط',
                        ];
                        $currentLanguageMode = $site['language_mode'] ?? 'both';
                        foreach ($languageModeLabels as $val => $label): ?>
                            <option value="<?php echo $val; ?>" <?php if ($currentLanguageMode == $val) echo 'selected'; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>لغة الموقع الرئيسية</label>
                </div>
                <small class="form-text text-muted">عند اختيار لغة واحدة فقط، تختفي تلقائياً حقول ترجمة المحتوى (بالإضافة لزر تبديل اللغة بالموقع العام) لأن اللغة الثانية غير مفعّلة أصلاً.</small>
            </div>
            <div class="col-md-6" id="defaultLanguageBox"<?php if (($site['language_mode'] ?? 'both') !== 'both') echo ' style="display:none"'; ?>>
                <div class="form-floating form-floating-outline">
                    <select class="form-select" name="default_language" id="defaultLanguageSelect">
                        <?php $currentDefaultLanguage = in_array($site['default_language'] ?? '', ['ar', 'en'], true) ? $site['default_language'] : 'en'; ?>
                        <option value="ar" <?php if ($currentDefaultLanguage === 'ar') echo 'selected'; ?>>العربية</option>
                        <option value="en" <?php if ($currentDefaultLanguage === 'en') echo 'selected'; ?>>English — الإنجليزية</option>
                    </select>
                    <label>اللغة الافتراضية للزوار</label>
                </div>
                <small class="form-text text-muted">اللغة التي يُفتح بها الموقع للزائر الجديد عند تفعيل اللغتين، ويبقى بإمكانه التبديل للغة الأخرى (ويُحفظ اختياره).</small>
            </div>
            <script>(function(){var s=document.getElementById('languageModeSelect'),b=document.getElementById('defaultLanguageBox');if(s&&b){s.addEventListener('change',function(){b.style.display=s.value==='both'?'':'none';});}})();</script>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <select class="form-select" name="business_type">
                        <?php
                        $businessTypeOptions = businessTypeOptions();
                        $currentBusinessType = $site['business_type'] ?? 'organization';
                        foreach ($businessTypeOptions as $val => $opt): ?>
                            <option value="<?php echo $val; ?>" <?php if ($currentBusinessType == $val) echo 'selected'; ?>><?php echo $opt['label']; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>نوع الموقع</label>
                </div>
                <small class="form-text text-muted">يُستخدم لتحديد نوع بيانات Schema.org (SEO) المناسبة لموقعك تلقائياً (مؤسسة، نشاط تجاري محلي، مطعم، متجر...).</small>
            </div>
        </div>
        <hr class="my-4 mx-n4">
        <h6>2. مواقع التواصل</h6>
        <div class="row g-4">
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="whatsapp_number" value="<?php echo $site['whatsapp_number']; ?>" placeholder="واتساب">
                    <label>واتساب</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="facebook" value="<?php echo $site['facebook']; ?>" placeholder="فيس بوك">
                    <label>فيس بوك</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="twitter" value="<?php echo $site['twitter']; ?>" placeholder="تويتر">
                    <label>تويتر</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="instagram" value="<?php echo $site['instagram']; ?>" placeholder="انستقرام">
                    <label>انستقرام</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="github" value="<?php echo $site['github']; ?>" placeholder="Github">
                    <label>Github</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="snapchat" value="<?php echo $site['snapchat']; ?>" placeholder="سناب شات">
                    <label>سناب شات</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="discord" value="<?php echo $site['discord']; ?>" placeholder="دسكورد">
                    <label>دسكورد</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="linkedin" value="<?php echo $site['linkedin']; ?>" placeholder="لينكد إن">
                    <label>لينكد إن</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="youtube" value="<?php echo $site['youtube']; ?>" placeholder="يوتيوب">
                    <label>يوتيوب</label>
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="telegram" value="<?php echo $site['telegram']; ?>" placeholder="تيليجرام">
                    <label>تيليجرام</label>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="pdf" value="<?php echo $site['pdf']; ?>" placeholder="رابط PDF">
                    <label>رابط PDF</label>
                    <small class="text-danger">يمكن وضع رابط تحميل البروفايل او السيرة الذاتية</small>
                </div>
            </div>
        </div>

        <hr class="my-4 mx-n4">
        <h6>3. اعدادات الايميل</h6>
        <div class="row">
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="smtp_host" value="<?php echo $site['smtp_host']; ?>" placeholder="المستضيف">
                    <label>المستضيف</label>
                </div>
            </div>
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="smtp_user" value="<?php echo $site['smtp_user']; ?>" placeholder="اليوزر">
                    <label>اليوزر</label>
                </div>
            </div>
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="smtp_pass" value="<?php echo $site['smtp_pass']; ?>" placeholder="كلمة المرور">
                    <label>كلمة المرور</label>
                </div>
            </div>

        </div>

        <hr class="my-4 mx-n4">
        <h6>4. صورة المعاينة الافتراضية (مهم من أجل SEO)</h6>
        <div class="row">
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <?php
                    // if not exists banner.png Change to banner.jpg
                    $bannerPath = "../../files/images/banner.png";
                    if (!file_exists($bannerPath)) {
                        $bannerPath = "../files/images/banner.jpg";
                    } else {
                        $bannerPath = "../files/images/banner.png";
                    }
                    ?>
                    <img src="<?php echo $bannerPath; ?>" width="200" />
                </div>
            </div>
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="file" class="form-control" id="imageInputBanner" name="banner">
                    <label>الصورة الافتراضية (اتركه فارغ لعدم التغيير)</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputBanner"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
            </div>
        </div>

        <hr class="my-4 mx-n4">
        <h6>5. شعار (لوقو) الموقع</h6>
        <div class="row">
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <img src="../files/images/<?php echo $site['logo'] ?>" width="200" />
                </div>
            </div>

            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="file" class="form-control" id="imageInputLogo" name="logo">
                    <label>شعار الموقع (اتركه فارغ لعدم التغيير)</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputLogo"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
            </div>
        </div>
        <div class="row">
            <div class="col">
                <div class="form-floating form-floating-outline">
                    <img src="../files/images/<?php echo $site['logo_color'] ?>" width="200" />
                </div>
            </div>

            <div class="col">
                <div class="form-floating form-floating-outline">
                    <input type="file" class="form-control" id="imageInputLogoColor" name="logo_color">
                    <label>شعار الموقع ملون (اتركه فارغ لعدم التغيير)</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary mt-2 media-picker-btn" data-target="#imageInputLogoColor"><i class="mdi mdi-image-multiple-outline"></i> اختر من المكتبة</button>
            </div>
        </div>

        <?php
        // شريط الأخبار العاجلة مفيد فقط لمواقع الأخبار/المقالات/الرياضة — يُخفى
        // تماماً (وليس فقط بصرياً) عن أي نوع موقع آخر حتى لا يظهر إعداد لا علاقة
        // له بنشاط الموقع. القيم الثلاث مطابقة لمفاتيح businessTypeOptions()
        // (includes/functions.php): news_site / sports_site / blog_site.
        $tickerRelevantBusinessTypes = ['news_site', 'sports_site', 'blog_site'];
        $showTickerSection = in_array($site['business_type'] ?? 'organization', $tickerRelevantBusinessTypes, true);
        ?>
        <div id="tickerSettingsSection" style="<?php echo $showTickerSection ? '' : 'display:none;'; ?>">
            <hr class="my-4 mx-n4">
            <h6>6. شريط الأخبار العاجلة (Ticker)</h6>
            <p class="text-muted small mb-3">يظهر فقط لأنواع المواقع المناسبة (إخباري / مقالات-مدونة / رياضي) — خاص بالقوالب التي تعرض شريطاً متحركاً بأحدث الأخبار (مثل قالب "الأخبار")، ولا تأثير له على القوالب الأخرى.</p>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" role="switch" name="ticker_enabled" id="tickerEnabledSwitch" <?php if (!empty($site['ticker_enabled'])) echo 'checked'; ?>>
                        <label class="form-check-label" for="tickerEnabledSwitch">تفعيل شريط الأخبار العاجلة</label>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-floating form-floating-outline">
                        <input type="number" min="6" max="120" class="form-control" name="ticker_speed" value="<?php echo (int) ($site['ticker_speed'] ?? 26); ?>" placeholder="سرعة الشريط">
                        <label>سرعة تمرير الشريط (بالثواني)</label>
                    </div>
                    <small class="form-text text-muted">رقم أكبر = تمرير أبطأ. رقم أصغر = تمرير أسرع.</small>
                </div>
            </div>
        </div>

        <hr class="my-4 mx-n4">
        <h6>7. روابط المسارات القابلة للتخصيص</h6>
        <p class="text-muted small mb-3">
            تحكّم بالكلمة الإنجليزية المستخدمة برابط كل نوع محتوى بالموقع العام (مثال: تغيير
            <code>blog</code> إلى <code>articles</code> يجعل رابط المقالات <code><?php echo $site['site_url']; ?>articles</code>
            بدل <code><?php echo $site['site_url']; ?>blog</code>). اترك أي حقل فارغاً للإبقاء على الرابط الافتراضي.
            يُسمح فقط بأحرف إنجليزية وأرقام والشرطة (-)، ولا يمكن تكرار نفس الرابط لأكثر من نوع.
            تُحدَّث الروابط فوراً بعد الحفظ دون الحاجة لأي تعديل يدوي بملف الاستضافة.
        </p>
        <?php
        $routeTypeLabels = [
            'blog'      => 'المقالات (المدونة)',
            'service'   => 'الخدمات',
            'portfolio' => 'معرض الأعمال',
            'matches'   => 'المباريات (قوالب رياضية)',
            'page'      => 'الصفحات الثابتة',
            'contact'   => 'التواصل',
            'search'    => 'البحث',
        ];
        $routeDefaults = customizableRoutes();
        ?>
        <div class="row g-4">
            <?php foreach ($routeTypeLabels as $rType => $rLabel): ?>
                <div class="col-md-4">
                    <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control" name="route_<?php echo $rType; ?>"
                            value="<?php echo $site['route_' . $rType] ?? ''; ?>"
                            placeholder="<?php echo $routeDefaults[$rType]; ?>">
                        <label><?php echo $rLabel; ?></label>
                    </div>
                    <small class="form-text text-muted">الافتراضي: <code><?php echo $routeDefaults[$rType]; ?></code></small>
                </div>
            <?php endforeach; ?>
        </div>

        <hr class="my-4 mx-n4">
        <h6>8. مشاركة بيانات الاستخدام مع أُعجوبة</h6>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" name="ojuba_ping" id="ojubaPingSwitch" <?php if ((string) ($site['ojuba_ping'] ?? '0') === '1') echo 'checked'; ?>>
            <label class="form-check-label" for="ojubaPingSwitch">إرسال إشعار لموقع أُعجوبة عند التثبيت وبعد كل تحديث</label>
        </div>
        <small class="form-text text-muted d-block mt-1">يُرسل فقط: رابط الموقع واسمه ولغته ونوع نشاطه وإصدار السكربت وإصدار PHP، لنعرف عدد المواقع التي تستخدم أُعجوبة وإصداراتها. ويُرسل لمتجرَي القوالب والإضافات رابط الموقع مع القوالب والإضافات التي ثبّتها منهما (اسمها وإصدارها وهل هي مفعّلة). لا يُرسل أي بريد أو اسم مستخدم أو كلمة مرور، وإيقاف الخيار يحذف سجل موقعك من المتجرين.</small>

        <hr class="my-4 mx-n4">
        <h6>9. الذكاء الاصطناعي (ترجمة المحتوى)</h6>
        <p class="text-muted small mb-3">يُظهر زر «ترجم» بجانب حقول المحتوى العربية والإنجليزية في كل صفحات لوحة التحكم. ضع مفتاح API من حسابك لدى المزوّد؛ يُرسَل النص المطلوب ترجمته فقط عند ضغط الزر، وتُحسب التكلفة على حسابك لديه.</p>
        <?php $aiList = aiProviders(); $aiHasKey = trim((string) ($site['ai_api_key'] ?? '')) !== ''; ?>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="form-floating form-floating-outline">
                    <select class="form-select" name="ai_provider" id="aiProvider">
                        <option value="">معطّل</option>
                        <?php foreach ($aiList as $aiK => $aiP): ?>
                        <option value="<?php echo $aiK ?>" data-model="<?php echo htmlspecialchars($aiP['model']) ?>" data-keys="<?php echo htmlspecialchars($aiP['keys_url']) ?>" <?php if (($site['ai_provider'] ?? '') === $aiK) echo 'selected'; ?>><?php echo htmlspecialchars($aiP['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>المزوّد</label>
                </div>
            </div>
            <div class="col-md-5">
                <div class="form-floating form-floating-outline">
                    <input type="password" class="form-control" name="ai_api_key" id="aiKey" autocomplete="new-password" dir="ltr" placeholder="<?php echo $aiHasKey ? 'محفوظ — اتركه فارغاً للإبقاء عليه' : 'API key' ?>">
                    <label>مفتاح API <?php if ($aiHasKey): ?><span class="badge bg-label-success">محفوظ</span><?php endif; ?></label>
                </div>
                <small class="form-text text-muted"><a href="#" id="aiKeysLink" target="_blank" rel="noopener">احصل على مفتاح من المزوّد</a><?php if ($aiHasKey): ?> · <label class="ms-1"><input type="checkbox" name="ai_key_remove" value="1"> حذف المفتاح المحفوظ</label><?php endif; ?></small>
            </div>
            <div class="col-md-3">
                <div class="form-floating form-floating-outline">
                    <input type="text" class="form-control" name="ai_model" id="aiModel" dir="ltr" value="<?php echo htmlspecialchars((string) ($site['ai_model'] ?? '')) ?>" placeholder="">
                    <label>النموذج (اختياري)</label>
                </div>
                <small class="form-text text-muted">فارغ = الافتراضي: <code id="aiModelDef"></code></small>
            </div>
        </div>
        <?php if (aiEnabled()): ?>
        <button type="button" class="btn btn-sm btn-outline-primary mt-3" id="aiTest" data-no-pjax><i class="mdi mdi-flask-outline"></i> اختبار المفتاح</button>
        <?php endif; ?>
        <script>
        (function () {
            var sel = document.getElementById('aiProvider'), def = document.getElementById('aiModelDef'), link = document.getElementById('aiKeysLink'), model = document.getElementById('aiModel');
            function upd() { var o = sel.options[sel.selectedIndex]; def.textContent = o.getAttribute('data-model') || '—'; model.placeholder = o.getAttribute('data-model') || ''; link.href = o.getAttribute('data-keys') || '#'; link.style.display = o.value ? '' : 'none'; }
            sel.addEventListener('change', upd); upd();
            var t = document.getElementById('aiTest');
            if (t) t.addEventListener('click', function () {
                t.disabled = true;
                $.ajax({ type: 'POST', url: 'api/ai', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ action: 'test' }) })
                    .done(function (r) { Swal.fire({ icon: r.status ? 'success' : 'error', title: r.status ? 'يعمل' : 'لم ينجح', text: r.message }); })
                    .fail(function () { Swal.fire({ icon: 'error', title: 'تعذّر الاختبار' }); })
                    .always(function () { t.disabled = false; });
            });
        })();
        </script>

        <hr class="my-4 mx-n4">
        <h6>10. الأداء وسرعة الموقع</h6>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" name="images_webp" id="imagesWebpSwitch" <?php if (!empty($site['images_webp'])) echo 'checked'; ?> <?php if (!function_exists('imagewebp')) echo 'disabled'; ?>>
            <label class="form-check-label" for="imagesWebpSwitch">تحويل صور JPG وPNG المرفوعة إلى WebP تلقائياً</label>
        </div>
        <small class="form-text text-muted d-block mt-1"><?php echo function_exists('imagewebp') ? 'يقلّل حجم الصور غالباً بنسبة 25–50%، وتُحفظ بصيغة WebP فقط إن كانت أصغر. يشمل الصور الجديدة فقط، ولا يغيّر شعار الموقع وصوره الأساسية.' : 'غير متاح: الاستضافة لا تدعم WebP في مكتبة GD.'; ?></small>
        <small class="form-text text-muted d-block mt-1">مفعّل تلقائياً دائماً: ضغط الصور الكبيرة، والتحميل الكسول لصور المحتوى، وضغط الملفات وتخزينها في متصفح الزائر (إن دعمتها الاستضافة).</small>

        <div class="pt-4">
            <?php $csrf->input(); ?>
            <button type="reset" class="btn btn-outline-secondary waves-effect">الغاء</button>
            <button type="submit" name="submit" class="btn btn-primary me-sm-3 me-1 waves-effect waves-light">اعتمد</button>
        </div>
    </form>
</div>

<script>
    // إظهار/إخفاء قسم "شريط الأخبار العاجلة" فوراً عند تغيير نوع الموقع، دون
    // انتظار حفظ النموذج — يبقى الإخفاء النهائي (server-side) قائماً في PHP
    // أعلاه كمصدر الحقيقة الفعلي بعد أي حفظ/تحديث للصفحة.
    (function() {
        var relevantTypes = ['news_site', 'sports_site', 'blog_site'];
        var businessTypeSelect = document.querySelector('select[name="business_type"]');
        var tickerSection = document.getElementById('tickerSettingsSection');
        if (!businessTypeSelect || !tickerSection) return;
        businessTypeSelect.addEventListener('change', function() {
            tickerSection.style.display = relevantTypes.indexOf(this.value) !== -1 ? '' : 'none';
        });
    })();
</script>
<script>
(function () {
    var form = document.querySelector('form.oj-settings-form');
    if (!form || form.querySelector('.oj-set-nav')) return;
    var heads = [].slice.call(form.querySelectorAll('h6')).filter(function (h) { return /^\s*\d+\./.test(h.textContent); });
    if (heads.length < 3) return;
    var nav = document.createElement('nav');
    nav.className = 'oj-set-nav';
    heads.forEach(function (h) {
        var m = h.textContent.trim().match(/^(\d+)\.\s*(.+)$/);
        h.id = 'sec-' + m[1];
        var a = document.createElement('a');
        a.href = '#' + h.id; a.textContent = m[2].replace(/\s*\(.*?\)\s*/g, ' ').trim(); a.setAttribute('data-no-pjax', '');
        a.addEventListener('click', function (e) { e.preventDefault(); go(h); history.replaceState(null, '', '#' + h.id); });
        nav.appendChild(a);
    });
    form.insertBefore(nav, form.firstChild);
    function off() { var t = document.querySelector('.oj-top'); return (t ? t.offsetHeight : 64) + nav.offsetHeight + 16; }
    function go(h) { var p = h.closest('[style*="display:none"]'); if (p) p.style.display = ''; window.scrollTo({ top: h.getBoundingClientRect().top + window.pageYOffset - off(), behavior: 'smooth' }); }
    var links = nav.querySelectorAll('a');
    function spy() {
        if (!nav.isConnected) { window.removeEventListener('scroll', spy); return; }
        var cur = 0;
        heads.forEach(function (h, i) { if (h.offsetParent !== null && h.getBoundingClientRect().top - off() < 40) cur = i; });
        links.forEach(function (a, i) { a.classList.toggle('active', i === cur); a.style.display = heads[i].offsetParent === null ? 'none' : ''; });
        var act = links[cur], nr = nav.getBoundingClientRect(), ar = act.getBoundingClientRect();
        if (ar.left < nr.left + 8) nav.scrollBy({ left: ar.left - nr.left - 24 }); else if (ar.right > nr.right - 8) nav.scrollBy({ left: ar.right - nr.right + 24 });
    }
    window.addEventListener('scroll', spy, { passive: true });
    spy();
    if (location.hash && /^#sec-\d+$/.test(location.hash)) { var t = document.getElementById(location.hash.slice(1)); if (t) setTimeout(function () { go(t); }, 300); }
})();
</script>
