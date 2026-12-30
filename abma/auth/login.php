<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/minimal.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
if (function_exists('adminI18nStart')) {
    adminLangHandleSwitch(0);
    adminI18nStart();
}
$ojEn = function_exists('adminLang') && adminLang() === 'en';
$ojCss = $ojEn ? '../assets/vendor/css/' : '../assets/vendor/css/rtl/';
if (login_check_admin()) {
    echo "<meta http-equiv='Refresh' content='0 url=../dashboard'>";
    exit;
}

require_once 'includes/totp.php';

// جلسة "التحقق بخطوتين" المعلَّقة (بعد نجاح كلمة المرور، بانتظار رمز TOTP أو
// رمز استرجاع) — صالحة 5 دقائق فقط من وقت تأكيد كلمة المرور، تُلغى تلقائياً
// بعد ذلك ويُطلَب من المستخدم الدخول من جديد بالكامل.
$pending2faId = null;
if (!empty($_SESSION['pending_2fa_admin_id']) && !empty($_SESSION['pending_2fa_expires']) && time() < $_SESSION['pending_2fa_expires']) {
    $pending2faId = (int) $_SESSION['pending_2fa_admin_id'];
} else {
    unset($_SESSION['pending_2fa_admin_id'], $_SESSION['pending_2fa_expires']);
}

// الخطوة الثانية: التحقق من رمز TOTP أو رمز استرجاع احتياطي
if (isset($_POST['verify_2fa']) && $pending2faId) {
    $csrf->verify();
    $code = trim((string) ($_POST['totp_code'] ?? ''));
    $ip = safer(getIP());

    global $rows, $countrows;
    dbSelect("admins", "totp_secret", "WHERE id = ? LIMIT 1", [$pending2faId]);
    $secret = ($countrows === 1) ? $rows[0]['totp_secret'] : '';

    $verified = ($secret !== '' && totpVerifyCode($secret, $code)) || totpConsumeBackupCode($pending2faId, $code);

    $sys = safer(getOS()) . " - " . safer(getBrowser());
    if ($verified) {
        totpCompleteLogin($pending2faId);
        $user_id = numer($_SESSION['user_id']);
        if (!empty($_SESSION['pending_2fa_remember']) && function_exists('adminRememberIssue')) {
            adminRememberIssue($user_id);
        }
        unset($_SESSION['pending_2fa_remember']);
        dbInsert("logs", "user_id, date, ip, sys, action, description", [$user_id, date("Y-m-d H:i:s"), $ip, $sys, "login", "تسجيل دخول ناجح (بعد التحقق بخطوتين)"]);
        echo "<meta http-equiv='Refresh' content='0; url=../dashboard'>";
        sweet("success", "نجاح", "تم الدخول بنجاح");
        exit;
    } else {
        dbInsert("logs", "user_id, date, ip, sys, action, description", [null, date("Y-m-d H:i:s"), $ip, $sys, "login_failed", "رمز تحقق بخطوتين غير صحيح لحساب #" . $pending2faId]);
        sweet("error", "خطأ", "رمز التحقق غير صحيح أو منتهي الصلاحية");
    }
}
?>
<!DOCTYPE html>

<html lang="<?php echo $ojEn ? 'en' : 'ar'; ?>" class="light-style" dir="<?php echo $ojEn ? 'ltr' : 'rtl'; ?>" data-theme="theme-default" data-assets-path="../assets/">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />
    <META NAME="ROBOTS" CONTENT="NOARCHIVE">
    <META NAME="GOOGLEBOT" CONTENT="NOARCHIVE">
    <meta name="_csrf" content="<?php echo $csrf->header(); ?>">
    <title>الدخول</title>

    <script>
        (function () {
            var t = 'light';
            try { t = localStorage.getItem('theme') || (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); } catch (e) {}
            window.__ojTheme = t;
            document.documentElement.className = t === 'dark' ? 'dark-style' : 'light-style';
        })();
    </script>

    <link rel="stylesheet" href="../assets/vendor/fonts/materialdesignicons.css" />
    <link rel="stylesheet" href="../assets/vendor/fonts/flag-icons.css" />

    <link rel="stylesheet" href="../assets/vendor/libs/node-waves/node-waves.css" />

    <link rel="stylesheet" href="<?php echo $ojCss; ?>core.css" class="template-customizer-core-css" />
    <link rel="stylesheet" href="<?php echo $ojCss; ?>theme-ojuba.css" class="template-customizer-theme-css" />
    <script>
        if (window.__ojTheme === 'dark') {
            document.querySelector('.template-customizer-core-css').href = '<?php echo $ojCss; ?>core-dark.css';
            document.querySelector('.template-customizer-theme-css').href = '<?php echo $ojCss; ?>theme-ojuba-dark.css';
        }
    </script>
    <link rel="stylesheet" href="../assets/css/demo.css" />

    <link rel="stylesheet" href="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
    <link rel="stylesheet" href="../assets/vendor/libs/typeahead-js/typeahead.css" />
    <link rel="stylesheet" href="../assets/vendor/libs/bootstrap-maxlength/bootstrap-maxlength.css" />

    <?php if ($ojEn): ?><script src="../assets/js/i18n-en.js?v=<?php echo @filemtime(dirname(__DIR__) . '/assets/js/i18n-en.js'); ?>"></script>
    <?php if ($ojX = adminI18nExtra()): ?><script data-oj-noi18n>Object.assign(window.OJ_I18N, <?php echo json_encode($ojX, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>);</script><?php endif; ?>
    <script src="../assets/js/ojuba-i18n.js?v=6"></script><?php endif; ?>
    <script src="../assets/vendor/libs/jquery/jquery.js"></script>
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/img/favicon-32.png" />
    <link rel="icon" href="../assets/img/favicon.ico" sizes="any" />
    <link rel="apple-touch-icon" href="../assets/img/apple-touch-icon.png" />
    <link rel="stylesheet" href="../assets/css/ojuba-admin.css?v=44" />

    <script src="../assets/vendor/js/helpers.js"></script>
    <script src="../assets/js/config.js"></script>
    <script src="../../js/sweetalert2.all.min.js"></script>
    <script src="../../js/js.cookie.min.js"></script>
    <script src="../../js/functions.js"></script>
</head>

<body class="oj-body oj-auth-body">
    <main class="oj-auth">
        <section class="oj-auth-side" aria-hidden="true">
            <a class="oj-brand" href="../../">
                <span class="oj-brand-mark"><img src="../assets/img/ojuba-mark.png" width="44" height="44" alt="أُعجوبة"></span>
                <span class="oj-brand-text"><b>أُعجوبة</b><small>نظام إدارة المحتوى</small></span>
            </a>
            <div>
                <h2>موقعك كله من مكان واحد</h2>
                <p>المحتوى، القوالب، المقالات، الرسائل والإعدادات — في لوحة تحكم واحدة سريعة وبسيطة.</p>
                <div class="oj-auth-feats">
                    <div><i class="mdi mdi-palette-swatch-outline"></i><span>قوالب متعددة بمعاينة حية</span></div>
                    <div><i class="mdi mdi-translate"></i><span>عربي وإنجليزي من نفس اللوحة</span></div>
                    <div><i class="mdi mdi-shield-check-outline"></i><span>تحقق بخطوتين ونسخ احتياطي تلقائي</span></div>
                </div>
            </div>
            <small class="oj-auth-copy">© <?php echo date('Y'); ?> أُعجوبة</small>
        </section>

        <section class="oj-auth-main">
            <div class="oj-auth-card">
                <a class="oj-auth-lang" href="<?php echo htmlspecialchars(adminLangSwitchUrl($ojEn ? 'ar' : 'en'), ENT_QUOTES, 'UTF-8'); ?>" data-oj-noi18n><i class="mdi mdi-translate"></i><span data-oj-noi18n> <?php echo $ojEn ? 'العربية' : 'English'; ?></span></a>
                <a class="oj-auth-logo" href="../../">
                    <?php if (!empty($site['logo'])): ?><img src="../../files/images/<?php echo $site['logo']; ?>" alt="<?php echo htmlspecialchars($site['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                </a>
                <div>

                        <h1 class="oj-auth-h">مرحبًا بك من جديد 👋</h1>
                        <p class="oj-auth-sub">سجّل دخولك لإدارة موقع <b><?php echo htmlspecialchars($site['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></b></p>
                        <?php

                        if (isset($_POST['submit']) && !$pending2faId) {
                            $csrf->verify();
                            $email = safer($_POST['email']);
                            $password = $_POST['password'];
                            $ip = safer(getIP());

                            // حماية من محاولات التخمين المتكررة (brute-force):
                            // منع أكثر من 5 محاولات فاشلة من نفس الـ IP خلال 10 دقائق
                            global $rows;
                            global $countrows;
                            dbSelect("logs", "id", "WHERE action = ? AND ip = ? AND date >= (NOW() - INTERVAL 10 MINUTE)", ["login_failed", $ip]);
                            $tooManyAttempts = ($countrows >= 5);

                            if ($tooManyAttempts) {
                                sweet("error", "خطأ", "محاولات دخول كثيرة فاشلة، الرجاء المحاولة لاحقاً بعد بضع دقائق");
                            } elseif (!empty($email) and !empty($password)) {
                                // check login
                                $login = login_admin($email, $password);
                                $rememberMe = !empty($_POST['remember']);
                                if ($login == "success") {
                                    // Login success
                                    $sys = safer(getOS()) . " - " . safer(getBrowser());
                                    $date = date("Y-m-d H:i:s");
                                    $user_id = numer($_SESSION['user_id']);
                                    if ($rememberMe && function_exists('adminRememberIssue')) {
                                        adminRememberIssue($user_id);
                                    }
                                    $columns = "user_id, date, ip, sys, action, description";
                                    $values = [$user_id, $date, $ip, $sys, "login", "تسجيل دخول ناجح: " . $email];
                                    dbInsert("logs", $columns, $values);
                                    echo "<meta http-equiv='Refresh' content='0; url=../dashboard'>";
                                    sweet("success", "نجاح", "تم الدخول بنجاح");
                                    exit;
                                } elseif ($login == "2fa_required") {
                                    // كلمة المرور صحيحة — الحساب يتطلب رمز تحقق بخطوتين، أعِد رسم
                                    // الصفحة لتعرض نموذج إدخال الرمز (راجع $pending2faId أعلاه).
                                    $pending2faId = (int) $_SESSION['pending_2fa_admin_id'];
                                    $_SESSION['pending_2fa_remember'] = $rememberMe ? 1 : 0;
                                } else {
                                    $sys = safer(getOS()) . " - " . safer(getBrowser());
                                    $columns = "user_id, date, ip, sys, action, description";
                                    $values = [null, date("Y-m-d H:i:s"), $ip, $sys, "login_failed", "محاولة دخول فاشلة: " . $email];
                                    dbInsert("logs", $columns, $values);
                                    sweet("error", "خطأ", "البيانات المدخلة غير صحيحة");
                                }
                            } else {
                                sweet("error", "خطأ", "اسم المستخدم وكلمة المرور مطلوبة");
                            }
                        }
                        ?>

                        <?php if ($pending2faId): ?>
                        <form id="formTotp" class="mb-3" method="post">
                            <p class="text-muted small">أدخل رمز التحقق المكوَّن من 6 أرقام من تطبيق المصادقة، أو أحد رموز الاسترجاع الاحتياطية.</p>
                            <div class="form-floating form-floating-outline mb-3">
                                <input type="text" inputmode="numeric" autocomplete="one-time-code" class="form-control" id="totp_code" name="totp_code" placeholder="000000" maxlength="10" autofocus required />
                                <label for="totp_code">رمز التحقق</label>
                            </div>
                            <div class="mb-3">
                                <?php $csrf->input(); ?>
                                <button class="btn btn-primary d-grid w-100" type="submit" name="verify_2fa">تأكيد الدخول</button>
                            </div>
                        </form>
                        <?php else: ?>
                        <form id="formAuthentication" class="mb-3" method="post">
                            <div class="form-floating form-floating-outline mb-3">
                                <input type="text" class="form-control" id="email" name="email" placeholder="أدخل اسم المستخدم او البريد الالكتروني" autofocus required />
                                <label for="email">اسم المستخدم او الايميل</label>
                            </div>
                            <div class="mb-3">
                                <div class="form-password-toggle">
                                    <div class="input-group input-group-merge">
                                        <div class="form-floating form-floating-outline">
                                            <input type="password" id="password" class="form-control" name="password" placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;" aria-describedby="password" required />
                                            <label for="password">كلمة المرور</label>
                                        </div>
                                        <span class="input-group-text cursor-pointer"><i class="mdi mdi-eye-off-outline"></i></span>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 d-flex align-items-center justify-content-between">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1" checked>
                                    <label class="form-check-label" for="remember">تذكرني لمدة 30 يوماً</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <?php $csrf->input(); ?>
                                <button class="btn btn-primary d-grid w-100" type="submit" name="submit">الدخـول</button>
                            </div>
                        </form>
                        <?php endif; ?>
                        <script>
                            document.querySelectorAll('.form-password-toggle .input-group-text').forEach(function (t) {
                                t.addEventListener('click', function () {
                                    var i = t.parentNode.querySelector('input'), ic = t.querySelector('i');
                                    var show = i.type === 'password'; i.type = show ? 'text' : 'password';
                                    ic.className = 'mdi ' + (show ? 'mdi-eye-outline' : 'mdi-eye-off-outline');
                                });
                            });
                        </script>


                        <p class="oj-auth-foot">برمجة وتطوير: <a href="https://akour.sy" target="_blank" rel="noopener">محمد عكور</a></p>
                </div>
            </div>
        </section>
    </main>

    <script src="../assets/vendor/libs/popper/popper.js"></script>
    <script src="../assets/vendor/js/bootstrap.js"></script>
    <script src="../assets/vendor/libs/node-waves/node-waves.js"></script>
    <script src="../assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>
    <script src="../assets/vendor/libs/hammer/hammer.js"></script>
    <script src="../assets/vendor/libs/i18n/i18n.js"></script>
    <script src="../assets/vendor/libs/typeahead-js/typeahead.js"></script>
    <script src="../assets/vendor/js/menu.js"></script>



    

    <script src="../assets/js/main.js"></script>

</body>

</html>