<?php
defined('OJUBA_BOOT') || require_once __DIR__ . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
require_once getpath() . 'includes/inbox.php';
$open = preg_match('/^[cf]-\d+$/', (string) ($_GET['open'] ?? '')) ? $_GET['open'] : '';
$box = preg_match('/^(all|mine|contact|form:\d+)$/', (string) ($_GET['box'] ?? '')) ? $_GET['box'] : 'all';
$smtpOk = !empty($site['smtp_host']) && !empty($site['smtp_user']) && !empty($site['smtp_pass']);
?>
<title>صندوق الوارد</title>

<div class="oj-inbox" id="ojInbox" data-open="<?php echo htmlspecialchars($open) ?>" data-box="<?php echo htmlspecialchars($box) ?>" data-smtp="<?php echo $smtpOk ? '1' : '0' ?>" data-owner="<?php echo isOwner() ? '1' : '0' ?>" data-site-name="<?php echo htmlspecialchars(unescapeSafe($site['name'] ?? '')) ?>">

  <aside class="oj-ib-boxes" aria-label="المصادر">
    <div class="oj-ib-title"><i class="mdi mdi-inbox-arrow-down-outline"></i> صندوق الوارد</div>
    <nav id="ojIbBoxes" class="oj-ib-boxlist"></nav>
    <?php if (isOwner() && inboxFormsReady()): ?>
      <a href="forms" class="oj-ib-manage"><i class="mdi mdi-cog-outline"></i> إدارة النماذج</a>
    <?php endif; ?>
  </aside>

  <section class="oj-ib-list" aria-label="الرسائل">
    <div class="oj-ib-tools">
      <select class="form-select form-select-sm oj-ib-boxsel" id="ojIbBoxSel" aria-label="المصدر"></select>
      <div class="oj-ib-tabs" role="tablist" id="ojIbTabs">
        <button type="button" role="tab" data-st="open" aria-selected="true">الوارد</button>
        <button type="button" role="tab" data-st="new" aria-selected="false">غير المقروءة</button>
        <button type="button" role="tab" data-st="done" aria-selected="false">تمت المعالجة</button>
        <button type="button" role="tab" data-st="all" aria-selected="false">الكل</button>
      </div>
      <label class="oj-ib-search">
        <i class="mdi mdi-magnify"></i>
        <input type="search" id="ojIbQ" placeholder="ابحث بالاسم أو البريد أو النص…" aria-label="بحث">
      </label>
    </div>
    <div class="oj-ib-items" id="ojIbItems" role="listbox" aria-label="قائمة الرسائل" tabindex="0"></div>
    <div class="oj-ib-foot" id="ojIbFoot"></div>
  </section>

  <section class="oj-ib-view" id="ojIbView" aria-live="polite">
    <div class="oj-ib-empty">
      <i class="mdi mdi-email-open-outline"></i>
      <b>اختر رسالة لعرضها</b>
      <span>اختصارات: <kbd>↑</kbd><kbd>↓</kbd> للتنقل، <kbd>E</kbd> تمت المعالجة، <kbd>R</kbd> رد، <kbd>U</kbd> غير مقروءة</span>
    </div>
  </section>
</div>

<script src="js/inbox.js?v=3"></script>
