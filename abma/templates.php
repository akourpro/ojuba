<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
requireOwner();
$templatesDir = '../templates';
$folders = array_filter(glob($templatesDir . '/*'), 'is_dir');
$themeUpdates = themeMarketUpdatesCached();

?>
<title>القوالب</title>
<div class="container mt-5">
    <h1 class="text-center mb-4">معرض القوالب</h1>

    <ul class="nav nav-tabs mb-4" role="tablist" id="tplTabs">
        <li class="nav-item" role="presentation"><button type="button" class="nav-link active" data-tpl-tab="installed" role="tab" aria-selected="true"><i class="mdi mdi-folder-check-outline"></i> القوالب المثبّتة <span class="badge bg-label-secondary ms-1"><?php echo count($folders) ?></span></button></li>
        <li class="nav-item" role="presentation"><button type="button" class="nav-link" data-tpl-tab="store" role="tab" aria-selected="false"><i class="mdi mdi-storefront-outline"></i> متجر القوالب<?php if ($themeUpdates): ?> <span class="badge bg-danger ms-1"><?php echo count($themeUpdates) ?> تحديث</span><?php endif; ?></button></li>
    </ul>

    <div id="tplStore" hidden>
        <div id="tmStore" data-csrf-url="api/theme-market"><div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري تحميل المتجر…</div></div>
    </div>

    <div id="tplInstalled">

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title mb-2"><i class="mdi mdi-upload"></i> استيراد قالب جديد (ملف zip)</h5>
            <form id="themeImportForm" class="row g-2 align-items-end">
                <div class="col-md-8 col-lg-6">
                    <input type="file" id="themeZipInput" name="zipfile" class="form-control" accept=".zip,application/zip">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary"><i class="mdi mdi-upload"></i> استيراد</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        <?php foreach ($folders as $folder): ?>
            <?php
            $templateName = basename($folder);
            $screenshotPath = "$folder/screenshot.png";
            // بعض القوالب (خصوصاً المستوردة عبر zip) قد لا تحتوي على screenshot.png، وبدونها
            // كانت تختفي بالكامل من المعرض. ننشئ صورة فارغة بديلة تلقائياً حتى يظهر القالب
            // للمستخدم، ويمكنه لاحقاً استبدالها بصورة حقيقية عبر رفع ملف بنفس الاسم.
            if (!file_exists($screenshotPath) && is_writable($folder)) {
                $blankPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
                @file_put_contents($screenshotPath, $blankPng);
            }
            $templateData = themeData($folder);
            if (file_exists($screenshotPath)): ?>
                <div class="col-md-4 mb-4">
                    <div class="card">
                        <img src="<?php echo $screenshotPath; ?>" class="card-img-top" alt="<?php echo $templateName; ?>" style="height: 250px">
                        <div class="card-body d-flex justify-content-between align-items-center" style="display: grid !important;">
                            <div>
                                <?php $tv = themeInstalledVersion($templateName); ?>
                                <h5 class="card-title mb-0" data-tpl-title="<?php echo htmlspecialchars($templateName) ?>"><?php echo isset($templateData['name']) ? $templateData['name'] : $templateName; ?>
                                    <?php if ($tv !== ''): ?><small class="text-muted fw-normal" dir="ltr">v<?php echo htmlspecialchars($tv) ?></small><?php endif; ?>
                                    <?php if (isset($themeUpdates[$templateName])): ?><button type="button" class="badge bg-danger border-0 oj-tm-goupdate" data-slug="<?php echo htmlspecialchars($templateName) ?>">تحديث <?php echo htmlspecialchars($themeUpdates[$templateName]) ?> متاح</button><?php endif; ?>
                                </h5>
                                <?php $tplReq = function_exists('themeRequiredPlugins') ? themeRequiredPlugins($templateName) : [];
                                if ($tplReq):
                                    $tplMiss = themeMissingPlugins($templateName); ?>
                                    <div class="alert <?php echo $tplMiss ? 'alert-warning' : 'alert-success'; ?> py-2 px-3 small mb-2" data-oj-raw>
                                        <i class="mdi mdi-puzzle-outline"></i>
                                        <?php if ($tplMiss): ?>
                                            يعمل فقط مع إضافة <?php echo htmlspecialchars(themeMissingPluginsLabel($tplMiss)) ?> — <?php echo $tplMiss[0]['installed'] ? '<a href="plugins">فعّلها أولاً</a>' : '<a href="plugins?tab=store">ثبّتها من متجر الإضافات</a>'; ?>.
                                        <?php else: ?>
                                            مرتبط بإضافة <?php echo htmlspecialchars(implode('، ', array_map(function ($p) { $i = pluginRead($p); return '«' . ($i['name'] ?? $p) . '»'; }, $tplReq))) ?> المفعّلة.
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($templateData['description'])): ?>
                                    <p class="card-text mb-0"><?php echo $templateData['description']; ?>.</p>
                                <?php else: ?>
                                    <p class="card-text mb-0">هذا هو قالب <?php echo $templateName; ?>.</p>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex gap-2 flex-shrink-0" style="display: grid !important;">
                                <a href="<?php echo rtrim($site['site_url'], '/') . '/?start_preview=' . urlencode($templateName); ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="معاينة كامل الموقع بهذا القالب دون تفعيله">
                                    <i class="mdi mdi-eye-outline"></i> معاينة
                                </a>
                                <?php $tplMissing = function_exists('themeMissingPlugins') ? themeMissingPlugins($templateName) : [];
                                if ($site['theme'] == $templateName) {
                                    echo '<span class="btn btn-success">مفعل</span>';
                                } elseif ($tplMissing) {
                                    echo '<span class="btn btn-outline-secondary disabled" title="يتطلب إضافة">تفعيل</span>';
                                } else {
                                    echo '<span data-name="' . $templateName . '" class="btn btn-primary active">تفعيل</span>';
                                }
                                ?>
                            </div>
                        </div>
                        <?php if (isset($templateData['design']) or isset($templateData['url'])): ?>
                            <div class="card-footer border-top">
                                <div class="d-flex justify-content-between align-items-center">
                                    <?php if (isset($templateData['design']) and !empty(trim($templateData['design']))) {
                                        echo '<div>
                                                <small>المطور: </small>
                                                <strong>' . safer($templateData['design']) . '</strong>
                                            </div>';
                                    } ?>

                                    <?php if (isset($templateData['url'])) {
                                        echo '<div><a href="' . safer($templateData['url']) . '?utm_source=' . safer($site['site_url']) . '" target="_blank" class="text-decoration-none">زياة موقع المطور</a></div>';
                                    } ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    </div>
</div>

<script src="js/templates_import.js"></script>
<script src="js/market-ui.js?v=4"></script>
<script src="js/theme-market.js?v=11"></script>
<script>
    $("span.active[data-name]").click(function() {
        name = $(this).data("name");

        Swal.fire({
            title: "هل انت متأكد تفعيل القالب (" + name + ")",
            icon: "info",
            showCancelButton: true,
            confirmButtonColor: "#4a971c",
            cancelButtonColor: "#9A9A9A",
            confirmButtonText: "نعم",
            cancelButtonText: "تراجع",
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    type: "POST",
                    url: "api/themes",
                    headers: {
                        '_csrf': $('meta[name="_csrf"]').attr('content')
                    },
                    data: JSON.stringify({
                        name: name
                    }),
                    dataType: "json",
                    encode: true,
                    beforeSend: function() {
                        let timerInterval;
                        Swal.fire({
                            title: "الرجاء الانتظار ...",
                            // timer: 5000,
                            timerProgressBar: true,
                            didOpen: () => {
                                Swal.showLoading();
                                timerInterval = setInterval(() => {}, 100);
                            },
                            willClose: () => {
                                clearInterval(timerInterval);
                            },
                        });
                    },
                }).done(function(data) {
                    if (data.status) {
                        Swal.fire({
                            icon: "success",
                            title: data.message,
                            toast: true,
                            position: "top-start",
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true,
                            didOpen: (toast) => {
                                toast.addEventListener("mouseenter", Swal.stopTimer);
                                toast.addEventListener("mouseleave", Swal.resumeTimer);
                            },
                        });
                        setTimeout(location.reload.bind(location), 500);
                    } else if (data.missing) {
                        Swal.fire({ icon: "warning", title: data.title, text: data.message, confirmButtonText: "حسناً" });
                    } else {
                        Swal.fire({
                            icon: "error",
                            title: data.message,
                            toast: true,
                            position: "top-start",
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true,
                            didOpen: (toast) => {
                                toast.addEventListener("mouseenter", Swal.stopTimer);
                                toast.addEventListener("mouseleave", Swal.resumeTimer);
                            },
                        });
                    }
                });
            }
        });
    });
</script>