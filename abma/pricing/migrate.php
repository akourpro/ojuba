<?php
if (!defined('OJUBA_BOOT') && function_exists('gsite')) { return; } // مُضمَّن من مُحدِّث إصدار قديم: يُكمل لاحقاً عبر updaterFinalizeIfNeeded()
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<?php
/**
 * ترحيل قاعدة بيانات لدعم التحكم بصفحة "/pricing" المستقلة من لوحة التحكم:
 * - pricing_page_settings: صف واحد (تفعيل/إيقاف الصفحة + عنوان ووصف الهيدر عربي/انجليزي)
 * - pricing_faqs: الأسئلة الشائعة الخاصة بصفحة الأسعار (منفصلة عن الأسئلة الشائعة العامة)
 * - pricing_compare_settings: صف واحد (عنوان/وصف قسم جدول المقارنة فقط — أعمدة الجدول نفسها
 *   أصبحت ديناميكية بالكامل وتُبنى تلقائياً من باقات جدول pricing الفعّالة، بدون تخزين ثابت)
 * - pricing_compare_features: صفوف جدول المقارنة (اسم الميزة فقط، القيم في جدول منفصل)
 * - pricing_compare_values: قيمة كل ميزة × باقة (feature_id + plan_id) — يسمح بأي عدد باقات
 *
 * آمن لإعادة التشغيل (CREATE TABLE IF NOT EXISTS + تحقق قبل الإدراج).
 */
global $con, $site, $rows, $countrows;

$queries = [
  "CREATE TABLE IF NOT EXISTS `pricing_page_settings` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `enabled` tinyint(1) NOT NULL DEFAULT 1,
    `title` varchar(255) DEFAULT NULL,
    `title_en` varchar(255) DEFAULT NULL,
    `description` text DEFAULT NULL,
    `description_en` text DEFAULT NULL,
    `seo_title` varchar(255) DEFAULT NULL,
    `seo_title_en` varchar(255) DEFAULT NULL,
    `seo_description` text DEFAULT NULL,
    `seo_description_en` text DEFAULT NULL,
    PRIMARY KEY (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

  "CREATE TABLE IF NOT EXISTS `pricing_faqs` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `question` varchar(500) DEFAULT NULL,
    `question_en` varchar(500) DEFAULT NULL,
    `answer` text DEFAULT NULL,
    `answer_en` text DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `ordering` int(11) NOT NULL DEFAULT 0,
    `date` datetime DEFAULT NULL,
    PRIMARY KEY (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

  "CREATE TABLE IF NOT EXISTS `pricing_compare_settings` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `eyebrow` varchar(255) DEFAULT NULL,
    `eyebrow_en` varchar(255) DEFAULT NULL,
    `title` varchar(255) DEFAULT NULL,
    `title_en` varchar(255) DEFAULT NULL,
    `description` text DEFAULT NULL,
    `description_en` text DEFAULT NULL,
    `col1` varchar(100) DEFAULT NULL,
    `col1_en` varchar(100) DEFAULT NULL,
    `col2` varchar(100) DEFAULT NULL,
    `col2_en` varchar(100) DEFAULT NULL,
    `col3` varchar(100) DEFAULT NULL,
    `col3_en` varchar(100) DEFAULT NULL,
    PRIMARY KEY (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

  "CREATE TABLE IF NOT EXISTS `pricing_compare_features` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `feature` varchar(255) DEFAULT NULL,
    `feature_en` varchar(255) DEFAULT NULL,
    `val1` varchar(150) DEFAULT NULL,
    `val1_en` varchar(150) DEFAULT NULL,
    `val2` varchar(150) DEFAULT NULL,
    `val2_en` varchar(150) DEFAULT NULL,
    `val3` varchar(150) DEFAULT NULL,
    `val3_en` varchar(150) DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'active',
    `ordering` int(11) NOT NULL DEFAULT 0,
    `date` datetime DEFAULT NULL,
    PRIMARY KEY (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",

  "CREATE TABLE IF NOT EXISTS `pricing_compare_values` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `feature_id` int(11) NOT NULL,
    `plan_id` int(11) NOT NULL,
    `value` varchar(150) DEFAULT NULL,
    `value_en` varchar(150) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `feature_plan` (`feature_id`, `plan_id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
];

$results = [];
foreach ($queries as $q) {
  try {
    $con->exec($q);
    $results[] = ['ok' => true, 'text' => 'تم تنفيذ الاستعلام بنجاح'];
  } catch (Exception $e) {
    $results[] = ['ok' => false, 'text' => 'خطأ: ' . $e->getMessage()];
  }
}

// ترحيل توافقي: لو كان جدول pricing_page_settings موجوداً مسبقاً من نسخة سابقة (بدون
// حقول السيو الجديدة seo_title/seo_description)، أضفها الآن. يتم تجاهل خطأ "العمود موجود
// مسبقاً" بصمت لأن هذا متوقع في كل تشغيلة لاحقة للترحيل.
$alterQueries = [
  "ALTER TABLE `pricing_page_settings` ADD COLUMN `seo_title` varchar(255) DEFAULT NULL AFTER `description_en`",
  "ALTER TABLE `pricing_page_settings` ADD COLUMN `seo_title_en` varchar(255) DEFAULT NULL AFTER `seo_title`",
  "ALTER TABLE `pricing_page_settings` ADD COLUMN `seo_description` text DEFAULT NULL AFTER `seo_title_en`",
  "ALTER TABLE `pricing_page_settings` ADD COLUMN `seo_description_en` text DEFAULT NULL AFTER `seo_description`",
];
foreach ($alterQueries as $aq) {
  try {
    $con->exec($aq);
    $results[] = ['ok' => true, 'text' => 'تم إضافة حقل سيو جديد لجدول إعدادات صفحة الأسعار'];
  } catch (Exception $e) {
    if (stripos($e->getMessage(), 'duplicate column') === false) {
      $results[] = ['ok' => false, 'text' => 'خطأ عند إضافة حقول السيو: ' . $e->getMessage()];
    }
  }
}

// تعبئة أولية بصف الإعدادات (إن لم يكن موجوداً) — الحقول النصية تُترك فارغة عمداً، فتعرض
// pricing.php نصوصاً عامة مبنية على اسم الموقع إلى أن يكتب صاحب الموقع نصوصه من لوحة التحكم.
// (كانت النسخ السابقة تزرع نصوصاً خاصة بمنتج بعينه، فتظهر في كل موقع جديد.)
dbSelect("pricing_page_settings", "id", "LIMIT 1");
if ($countrows == 0) {
  dbInsert("pricing_page_settings", "enabled", [1]);
  $results[] = ['ok' => true, 'text' => 'تم إنشاء صف إعدادات صفحة الأسعار الافتراضي'];
}

// لا أسئلة شائعة افتراضية — يضيفها صاحب الموقع من لوحة التحكم حسب نشاطه.

// تعبئة أولية بإعدادات جدول المقارنة (إن لم تكن موجودة) — بدون أسماء أعمدة ثابتة،
// لأنها أصبحت تُبنى تلقائياً من باقات جدول pricing الفعّالة
dbSelect("pricing_compare_settings", "id", "LIMIT 1");
if ($countrows == 0) {
  dbInsert(
    "pricing_compare_settings",
    "eyebrow, eyebrow_en, title, title_en, description, description_en",
    [
      "مقارنة تفصيلية",
      "Detailed Comparison",
      "أي باقة تناسبك؟",
      "Which plan is right for you?",
      "مقارنة سريعة لأبرز الفروقات بين الباقات.",
      "A quick comparison of the key differences between the plans.",
    ]
  );
  $results[] = ['ok' => true, 'text' => 'تم إنشاء صف إعدادات جدول المقارنة الافتراضي'];
}

// الباقات الفعّالة حالياً (بنفس ترتيب ظهورها في صفحة /pricing) — تُستخدم لتوزيع القيم
// الافتراضية على أعمدة القيم الديناميكية بدل الأعمدة الثلاثة الثابتة سابقاً
dbSelect("pricing", "id", "WHERE status = ? ORDER BY ordering ASC, id DESC", ["active"]);
$activePlanIds = ($countrows >= 1) ? array_column($rows, 'id') : [];

// لا صفوف مقارنة افتراضية — الجدول يظهر بالموقع فقط بعد أن يضيف صاحب الموقع ميزاته.

// ترحيل توافقي: لو كانت pricing_compare_features تحتوي أعمدة val1/val2/val3 القديمة
// (من نسخة سابقة من هذه الميزة) ولم يتم بعد نقل قيمها لجدول pricing_compare_values
// الجديد، انقلها تلقائياً مرة واحدة بربطها بأول 3 باقات فعّالة بنفس الترتيب القديم.
try {
  dbSelect("pricing_compare_features", "id, val1, val1_en, val2, val2_en, val3, val3_en", "");
  if ($countrows >= 1 && !empty($activePlanIds)) {
    $migratedOldVals = 0;
    foreach ($rows as $fr) {
      $oldVals = [
        [$fr['val1'] ?? null, $fr['val1_en'] ?? null],
        [$fr['val2'] ?? null, $fr['val2_en'] ?? null],
        [$fr['val3'] ?? null, $fr['val3_en'] ?? null],
      ];
      for ($p = 0; $p < 3; $p++) {
        if (!isset($activePlanIds[$p]) || $oldVals[$p][0] === null) {
          continue;
        }
        dbSelect("pricing_compare_values", "id", "WHERE feature_id = ? AND plan_id = ? LIMIT 1", [$fr['id'], $activePlanIds[$p]]);
        if ($countrows == 0) {
          dbInsert(
            "pricing_compare_values",
            "feature_id, plan_id, value, value_en",
            [$fr['id'], $activePlanIds[$p], $oldVals[$p][0], $oldVals[$p][1]]
          );
          $migratedOldVals++;
        }
      }
    }
    if ($migratedOldVals > 0) {
      $results[] = ['ok' => true, 'text' => 'تم ترحيل ' . $migratedOldVals . ' قيمة من النسخة القديمة (val1/val2/val3) إلى جدول القيم الديناميكي الجديد'];
    }
  }
} catch (Exception $e) {
  // أعمدة val1/val2/val3 القديمة غير موجودة أصلاً (تركيب جديد) — لا حاجة لأي ترحيل
}

// تنظيف لمرة واحدة: النسخ السابقة من هذا الترحيل زرعت نصوصاً خاصة بمنتج WorkUp (عناوين، أسئلة،
// جدول مقارنة) في كل موقع. نحذف فقط ما يطابق تلك النصوص حرفياً — أي نص عدّله صاحب الموقع لا يُمس.
// لا يعمل على موقع قالبه النشط workup (المنتج نفسه)، ويُعلَّم بإعداد pricing_seed_cleanup فلا يتكرر.
if (($site['pricing_seed_cleanup'] ?? '') !== '1' && ($site['theme'] ?? '') !== 'workup') {
  $cleaned = 0;
  try {
    $oldTitles = ["أسعار خطط WorkUp", "WorkUp Pricing Plans", "أسعار نظام الموارد البشرية والحضور", "HR System Pricing Plans"];
    $oldDescs = [
      "تسعير شفاف وواضح، شهرياً لكل موظف فعّال في النظام — بدون رسوم مخفية. اختر الباقة المناسبة لحجم فريقكم، أو تواصل معنا لعرض سعر مخصص للمؤسسات الكبيرة.",
      "Transparent and straightforward pricing, billed monthly per active employee in the system — with no hidden fees. Choose the plan that fits your team size, or contact us for a custom quote for large organizations.",
      "أسعار نظام WorkUp لإدارة القوى العاملة بالريال السعودي (SAR)، شهرياً لكل موظف. قارن بين الباقات، واطلب عرض سعر مخصص.",
      "WorkUp workforce management system pricing in Saudi Riyal (SAR), billed monthly per employee. Compare the plans and request a custom quote.",
    ];
    dbSelect("pricing_page_settings", "*", "LIMIT 1");
    if ($countrows === 1) {
      $row = $rows[0];
      foreach (['title', 'title_en', 'seo_title', 'seo_title_en'] as $c) {
        if (isset($row[$c]) && in_array($row[$c], $oldTitles, true)) {
          dbUpdate("pricing_page_settings", "$c = ?", ["", $row['id']], "WHERE id = ? LIMIT 1");
          $cleaned++;
        }
      }
      foreach (['description', 'description_en', 'seo_description', 'seo_description_en'] as $c) {
        if (isset($row[$c]) && in_array($row[$c], $oldDescs, true)) {
          dbUpdate("pricing_page_settings", "$c = ?", ["", $row['id']], "WHERE id = ? LIMIT 1");
          $cleaned++;
        }
      }
    }
    $oldFaqQ = ["هل السعر شهري أم سنوي؟", "هل يمكن تغيير الباقة لاحقاً؟", "هل يوجد فرق بين التثبيت على سيرفركم أو سيرفرنا؟", "هل هناك حد أدنى لعدد الموظفين؟", "كيف أعرف السعر الدقيق لشركتي؟"];
    $oldFaqA = [
      "التسعير الظاهر أعلاه شهري لكل موظف فعّال في النظام. لخيارات الفوترة السنوية أو أي ترتيب مخصص، تواصلوا معنا مباشرة.",
      "نعم، يمكن الترقية أو تعديل الباقة حسب نمو عدد موظفيكم واحتياج فريقكم، بالتنسيق مع فريق الدعم.",
      "نعم، WorkUp يدعم التثبيت على سيرفر العميل الخاص لضمان سيطرة كاملة على البيانات، أو الاستضافة لدينا — التفاصيل والتسعير حسب الخيار عند التواصل.",
      "الباقة الأساسية مناسبة للفرق الصغيرة حتى 10 موظفين، وتوجد باقات أكبر للشركات المتوسطة والكبيرة حسب الحاجة.",
      "التسعير النهائي يعتمد على عدد الموظفين وعدد الفروع والخيارات المطلوبة. راسلونا عبر نموذج التواصل وسنرسل عرض سعر مفصّل.",
    ];
    foreach ($oldFaqQ as $k => $q) {
      dbSelect("pricing_faqs", "id", "WHERE question = ? AND answer = ?", [$q, $oldFaqA[$k]]);
      foreach (($countrows >= 1 ? $rows : []) as $r) {
        dbDelete("pricing_faqs", "WHERE id = ? LIMIT 1", [$r['id']]);
        $cleaned++;
      }
    }
    $oldFeatures = ["عدد الفروع", "عدد الموظفين", "صلاحيات دقيقة لكل موظف ووحدة", "تفويض لوحة مصغّرة لقادة الفرق", "تخصيص تصميم التقارير وملفات PDF", "سجل تدقيق كامل لكل إجراء", "قاعدة معرفة داخلية قابلة للبحث", "تثبيت كامل على سيرفركم الخاص", "مستوى الدعم", "استملاك النظام"];
    dbSelect("pricing_compare_features", "id, feature", "");
    $allFeatures = $countrows >= 1 ? $rows : [];
    // تُحذف صفوف المقارنة فقط إن كانت كلها من النصوص القديمة (أي صف أضافه صاحب الموقع يُبقي الجدول كما هو)
    if ($allFeatures && count(array_filter($allFeatures, fn($f) => !in_array($f['feature'], $oldFeatures, true))) === 0) {
      foreach ($allFeatures as $f) {
        dbDelete("pricing_compare_values", "WHERE feature_id = ?", [$f['id']]);
        dbDelete("pricing_compare_features", "WHERE id = ? LIMIT 1", [$f['id']]);
        $cleaned++;
      }
    }
    dbSelect("pricing_compare_settings", "id, title, title_en", "LIMIT 1");
    if ($countrows === 1 && $rows[0]['title'] === "أي باقة تناسب فريقكم؟") {
      dbUpdate("pricing_compare_settings", "title = ?, title_en = ?", ["أي باقة تناسبك؟", "Which plan is right for you?", $rows[0]['id']], "WHERE id = ? LIMIT 1");
    }
  } catch (Exception $e) {
    // أي جدول غير موجود — لا شيء للتنظيف
  }
  saveSetting('pricing_seed_cleanup', '1');
  if ($cleaned) {
    $results[] = ['ok' => true, 'text' => 'تم حذف ' . $cleaned . ' نصاً افتراضياً قديماً خاصاً بمنتج WorkUp من صفحة الأسعار'];
  }
}
?>
<title>ترحيل صفحة الأسعار</title>
<h4 class="py-3 mb-3">ترحيل بيانات صفحة الأسعار</h4>

<div class="card">
  <div class="card-body">
    <ul class="mb-3">
      <?php foreach ($results as $r): ?>
        <li class="<?php echo $r['ok'] ? 'text-success' : 'text-danger' ?>"><?php echo htmlspecialchars($r['text'], ENT_QUOTES, 'UTF-8') ?></li>
      <?php endforeach; ?>
    </ul>
    <a href="pricing" class="btn btn-primary">الذهاب لباقات الأسعار</a>
  </div>
</div>
