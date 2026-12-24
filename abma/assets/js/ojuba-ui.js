/* =====================================================================
 * Ojuba Admin — تحسين واجهة الصفحات تلقائياً (بلا تعديل ملفات PHP)
 * ---------------------------------------------------------------------
 * يعمل عند التحميل وبعد كل تنقّل PJAX (حدث oj:page) على #ojContent:
 *   1) رأس صفحة موحّد .oj-ph (مسار + عنوان + أزرار) من <h4 class="py-3"> القديم،
 *      أو من عنوان البطاقة في صفحات الإضافة/التعديل + زر «رجوع».
 *   2) الجداول: حالة active/disabled → شارة ملوّنة، بحث فوري بالصفوف،
 *      حالة فارغة، تمييز عمود #.
 *   3) النماذج: شريط أزرار الحفظ ثابت أسفل الشاشة، تسميات المحرّرات،
 *      وسوم (عربي)/(انجليزي)/(اختياري) كشارات صغيرة.
 * أي عنصر يحمل data-oj-raw يُترك كما هو.
 * ===================================================================== */
(function () {
  'use strict';

  var $q = function (sel, root) { return (root || document).querySelector(sel); };
  var $qa = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };
  var txt = function (el) { return (el && el.textContent || '').replace(/\s+/g, ' ').trim(); };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  function navActive() {
    var a = $q('#ojNav a.active');
    if (!a) return null;
    var sub = a.closest('.oj-nav-sub');
    if (sub) { // عنصر فرعي: القسم = الأب، والرجوع لأول رابط (القائمة)
      var p = $q('.oj-nav-p', sub), first = $q('a[href]', sub);
      return { href: first.getAttribute('href'), label: txt($q('span', p)), icon: ($q('i.mdi', p) || {}).className || '' };
    }
    return { href: a.getAttribute('href'), label: txt($q('span', a)), icon: ($q('i.mdi', a) || {}).className || '' };
  }

  /* ---------------- 1) رأس الصفحة ---------------- */
  function isButtonsOnly(el) {
    if (!el || el.hasAttribute('data-oj-raw')) return false;
    var btns = $qa('a.btn, button.btn', el);
    if (!btns.length || btns.length > 5) return false;
    var clone = el.cloneNode(true);
    $qa('a.btn, button.btn', clone).forEach(function (b) { b.remove(); });
    return !txt(clone) && !$q('input, select, textarea, table, img', clone);
  }

  function pageHeader(root) {
    if ($q('.oj-ph', root)) return;
    var nav = navActive();
    var path = location.pathname;
    var isForm = /\/(new|edit)(\/|$|\?)|\/\d+\/edit/.test(path) || /\/(new|edit)\b/.test(path);
    var h4 = null;
    var SKIP = /^(TITLE|LINK|SCRIPT|STYLE|META|NOSCRIPT)$/;
    for (var i = 0; i < root.children.length && i < 15; i++) {
      var c = root.children[i];
      if (SKIP.test(c.tagName) || c.classList.contains('alert')) continue;
      if (/^H[1-4]$/.test(c.tagName) && !c.hasAttribute('data-oj-raw')) { h4 = c; break; }
      if (c.tagName === 'DIV' && c.classList.contains('container') && c.firstElementChild && /^H[1-4]$/.test(c.firstElementChild.tagName)) { h4 = c.firstElementChild; break; }
      if (c.classList.contains('card')) break;
    }
    var crumb = '', title = '', sub = '', desc = '', actions = [];

    if (h4) {
      var sp = $q('span', h4);
      if (sp) {
        crumb = txt(sp).replace(/\s*\/\s*$/, '');
        var cl = h4.cloneNode(true); var s2 = $q('span', cl); if (s2) s2.remove();
        sub = txt(cl);
        // «القسم / الصفحة»: العنوان = الصفحة، إلا إن كانت عامة مثل «عرض الكل»
        if (!sub || /^(عرض الكل|الكل|القائمة|عرض|جميع العناصر)$/.test(sub)) { title = crumb; sub = ''; }
        else { title = sub; sub = ''; }
      } else { title = txt(h4); }
      // صف الأزرار الذي يلي العنوان مباشرة
      var nxt = h4.nextElementSibling;
      while (nxt && (nxt.tagName === 'STYLE' || nxt.tagName === 'SCRIPT')) nxt = nxt.nextElementSibling;
      if (nxt && isButtonsOnly(nxt)) { actions = $qa('a.btn, button.btn', nxt); nxt.setAttribute('data-oj-moved', ''); }
      h4.setAttribute('data-oj-moved', '');
    } else {
      // صفحات الإضافة/التعديل: عنوان البطاقة الأولى
      var card = null;
      for (var j = 0; j < root.children.length && j < 15; j++) {
        var cj = root.children[j];
        if (SKIP.test(cj.tagName) || cj.classList.contains('alert')) continue;
        if (cj.classList.contains('card')) card = cj;
        break;
      }
      var ch = card && $q(':scope > h5.card-header, :scope > .card-header', card);
      if (!ch || $qa('a.btn, button.btn, input, select', ch).length) return;
      title = txt(ch);
      crumb = nav ? nav.label : '';
      // عناوين عامة مثل «إضافة جديد» / «تعديل» تُكمَّل باسم القسم
      if (nav && /^(إضافة جديد|اضافة جديد|إضافة|تعديل|انشاء|إنشاء)$/.test(title)) title = title + ' · ' + nav.label;
      var ci = title.indexOf(':');
      if (ci > 2 && ci < title.length - 1) { desc = title.slice(ci + 1).trim(); title = title.slice(0, ci).trim(); }
      if (crumb === title) crumb = '';
      ch.classList.add('oj-ch-moved');
    }
    if (!title) return;

    var head = document.createElement('div');
    head.className = 'oj-ph';
    var icon = nav && nav.icon ? '<span class="oj-ph-ic"><i class="' + esc(nav.icon) + '"></i></span>' : '';
    head.innerHTML =
      '<div class="oj-ph-main">' + icon +
        '<div class="oj-ph-t">' +
          '<nav class="oj-ph-crumb"><a href="dashboard">الرئيسية</a>' +
            (crumb && crumb !== title ? '<i class="mdi mdi-chevron-left"></i>' + (nav && (crumb === nav.label || isForm) ? '<a href="' + esc(nav.href) + '">' + esc(crumb) + '</a>' : '<span>' + esc(crumb) + '</span>') : '') +
            (sub ? '<i class="mdi mdi-chevron-left"></i><span>' + esc(sub) + '</span>' : '') +
          '</nav>' +
          '<h1>' + esc(title) + '</h1>' + (desc ? '<p class="oj-ph-sub">' + esc(desc) + '</p>' : '') +
        '</div>' +
      '</div>' +
      '<div class="oj-ph-actions"></div>';
    var box = $q('.oj-ph-actions', head);
    actions.forEach(function (b) { box.appendChild(b); });
    if (isForm && nav && !actions.length) {
      var back = document.createElement('a');
      back.href = nav.href; back.className = 'btn btn-outline-secondary';
      back.innerHTML = '<i class="mdi mdi-arrow-right oj-flip"></i> رجوع إلى ' + esc(nav.label);
      box.appendChild(back);
    }
    root.insertBefore(head, root.firstChild);
    $qa('[data-oj-moved]', root).forEach(function (el) { el.remove(); });
  }

  /* ---------------- 2) الجداول ---------------- */
  var STATUS = {
    'active': ['مفعّل', 'ok'], 'enabled': ['مفعّل', 'ok'], 'published': ['منشور', 'ok'], 'مفعل': ['مفعّل', 'ok'], 'مفعّل': ['مفعّل', 'ok'], 'نشط': ['نشط', 'ok'], 'منشور': ['منشور', 'ok'],
    'disabled': ['مخفي', 'off'], 'inactive': ['متوقف', 'off'], 'hidden': ['مخفي', 'off'], 'مخفي': ['مخفي', 'off'], 'معطل': ['معطّل', 'off'], 'معطّل': ['معطّل', 'off'], 'draft': ['مسودة', 'warn'], 'pending': ['بانتظار', 'warn'],
    'owner': ['مالك', 'brand'], 'editor': ['محرّر', 'info'],
    'upcoming': ['قادمة', 'info'], 'live': ['مباشر', 'live'], 'finished': ['انتهت', 'off'],
    'sent': ['أُرسلت', 'ok'], 'sending': ['قيد الإرسال', 'warn'], 'failed': ['فشل', 'bad']
  };

  function tables(root) {
    $qa('table.table', root).forEach(function (tb) {
      if (tb.hasAttribute('data-oj-done') || tb.hasAttribute('data-oj-raw')) return;
      tb.setAttribute('data-oj-done', '');
      tb.classList.add('oj-table');
      var heads = $qa('thead th', tb).map(txt);
      var statusCols = [], idCol = -1, actCol = -1;
      heads.forEach(function (h, i) {
        if (/^(الحالة|الحاله|status|الدور|الصلاحية|حالة المباراة)$/i.test(h)) statusCols.push(i);
        if (h === '#' || /^id$/i.test(h)) idCol = i;
        if (/^(اجراء|إجراء|الإجراءات|اجراءات|إجراءات|actions?)$/i.test(h)) actCol = i;
      });
      var rows = $qa('tbody > tr', tb);
      rows.forEach(function (tr) {
        var cells = tr.children;
        statusCols.forEach(function (ci) {
          var td = cells[ci]; if (!td || td.children.length) return;
          var v = txt(td).toLowerCase(), m = STATUS[v];
          if (m) td.innerHTML = '<span class="oj-pill-s is-' + m[1] + '">' + m[0] + '</span>';
        });
        [].forEach.call(cells, function (td) {
          var br = td.querySelector(':scope > br');
          if (!br || td.querySelector(':scope > .oj-sub')) return;
          var span = document.createElement('span'); span.className = 'oj-sub';
          while (br.nextSibling) span.appendChild(br.nextSibling);
          br.replaceWith(span);
        });
        if (idCol > -1 && cells[idCol]) cells[idCol].classList.add('oj-td-id');
        if (actCol > -1 && cells[actCol]) cells[actCol].classList.add('oj-td-act');
      });
      if (idCol > -1) { var th = $qa('thead th', tb)[idCol]; if (th) th.classList.add('oj-td-id'); }
      if (actCol > -1) { var th2 = $qa('thead th', tb)[actCol]; if (th2) th2.classList.add('oj-td-act'); }

      // حالة فارغة
      var tbody = $q('tbody', tb);
      if (tbody && !rows.length && !tbody.id && !tb.id && !tb.classList.contains('dataTable')) {
        var cols = Math.max(heads.length, 1);
        tbody.innerHTML = '<tr class="oj-empty-row"><td colspan="' + cols + '"><div class="oj-empty"><i class="mdi mdi-tray-remove"></i><b>لا توجد بيانات بعد</b><span>ستظهر العناصر هنا فور إضافتها.</span></div></td></tr>';
        return;
      }
      // بحث فوري (للجداول التي ليست DataTables ولها صفوف كافية)
      if (rows.length >= 6 && !tb.classList.contains('dataTable') && !tb.closest('.dataTables_wrapper')) {
        var host = tb.closest('.table-responsive') || tb;
        var bar = document.createElement('div');
        bar.className = 'oj-tbar';
        bar.innerHTML = '<label class="oj-search"><i class="mdi mdi-magnify"></i><input type="search" placeholder="بحث في ' + rows.length + ' عنصر…" aria-label="بحث في الجدول"></label><span class="oj-tbar-count">' + rows.length + ' عنصر</span>';
        host.parentNode.insertBefore(bar, host);
        var inp = $q('input', bar), cnt = $q('.oj-tbar-count', bar);
        var norm = function (s) { return String(s).toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); };
        var idx = rows.map(function (r) { return norm(r.textContent); });
        inp.addEventListener('input', function () {
          var v = norm(inp.value.trim()), n = 0;
          rows.forEach(function (r, i) { var show = !v || idx[i].indexOf(v) !== -1; r.style.display = show ? '' : 'none'; if (show) n++; });
          cnt.textContent = v ? n + ' من ' + rows.length : rows.length + ' عنصر';
        });
      }
    });
  }

  /* ---------------- 3) النماذج ---------------- */
  /* ---------- حقول الملفات: منطقة سحب وإفلات + معاينة ---------- */
  function fmtSize(b) {
    if (!b && b !== 0) return '';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(0) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
  }
  function acceptHint(acc, multi) {
    acc = (acc || '').toLowerCase();
    var t = !acc ? 'أي ملف' : /image\/\*/.test(acc) && acc.indexOf(',') === -1 ? 'صور JPG · PNG · WEBP · SVG'
      : /pdf/.test(acc) ? 'PDF' : /zip/.test(acc) ? 'ملف ZIP' : acc.replace(/image\//g, '').replace(/\./g, '').toUpperCase();
    return t + (multi ? ' — يمكن اختيار عدة ملفات' : '');
  }
  function dropzones(root) {
    $qa('input[type=file]', root).forEach(function (inp) {
      if (inp.dataset.ojDrop || inp.closest('[data-oj-raw]') || inp.classList.contains('d-none') || !inp.classList.contains('form-control')) return;
      if (inp.offsetParent === null && getComputedStyle(inp).display === 'none') return;
      inp.dataset.ojDrop = '1';
      var wrap = inp.closest('.form-floating');
      var lbl = wrap ? wrap.querySelector('label') : null;
      var title = lbl ? lbl.innerHTML : (inp.multiple ? 'اسحب الملفات هنا' : 'اسحب الملف هنا');
      var zone = document.createElement('div');
      zone.className = 'oj-upl' + (inp.multiple ? ' is-multi' : '');
      zone.innerHTML =
        '<div class="oj-upl-body">' +
        '<span class="oj-upl-ic"><i class="mdi ' + (/image/.test(inp.accept || '') ? 'mdi-image-plus-outline' : 'mdi-cloud-upload-outline') + '"></i></span>' +
        '<div class="oj-upl-tx"><b>' + title + '</b><small>اسحب وأفلت هنا أو <u>تصفّح جهازك</u> · ' + esc(acceptHint(inp.accept, inp.multiple)) + '</small></div>' +
        '<div class="oj-upl-act"><button type="button" class="btn btn-sm btn-outline-danger oj-upl-clear" hidden><i class="mdi mdi-close"></i> إزالة</button></div>' +
        '</div><div class="oj-upl-files"></div>';
      var anchor = wrap || inp;
      anchor.parentNode.insertBefore(zone, anchor);
      zone.querySelector('.oj-upl-body').insertBefore(inp, zone.querySelector('.oj-upl-body').firstChild);
      if (wrap) wrap.classList.add('oj-upl-src');
      // زر "اختر من المكتبة" المرتبط بهذا الحقل ينتقل داخل المنطقة
      if (inp.id) {
        var col = zone.parentElement;
        var pick = col && $q('.media-picker-btn[data-target="#' + inp.id + '"]', col.parentElement || col);
        if (pick) { pick.classList.remove('mt-2'); pick.classList.add('oj-upl-pick'); zone.querySelector('.oj-upl-act').insertBefore(pick, zone.querySelector('.oj-upl-clear')); }
      }
      var list = zone.querySelector('.oj-upl-files');
      var clear = zone.querySelector('.oj-upl-clear');
      var urls = [];
      function render() {
        urls.forEach(function (u) { URL.revokeObjectURL(u); }); urls = [];
        var files = [].slice.call(inp.files || []);
        zone.classList.toggle('has-file', files.length > 0);
        clear.hidden = !files.length;
        list.innerHTML = '';
        files.forEach(function (f) {
          var item = document.createElement('div');
          item.className = 'oj-upl-file';
          var thumb;
          if (/^image\//.test(f.type)) { var u = URL.createObjectURL(f); urls.push(u); thumb = '<img src="' + u + '" alt="">'; }
          else thumb = '<i class="mdi mdi-file-document-outline"></i>';
          var ext = (f.name.split('.').pop() || '').toUpperCase();
          item.innerHTML = '<span class="oj-upl-th">' + thumb + '</span><span class="oj-upl-meta"><b title="' + esc(f.name) + '">' + esc(f.name) + '</b><small>' + esc(ext) + ' · ' + fmtSize(f.size) + '</small></span><i class="mdi mdi-check-circle oj-upl-ok"></i>';
          list.appendChild(item);
        });
      }
      // media-picker يطلق change عبر jQuery.trigger (لا يصل لـ addEventListener)
      if (window.jQuery) jQuery(inp).on('change', render); else inp.addEventListener('change', render);
      clear.addEventListener('click', function () { inp.value = ''; inp.dispatchEvent(new Event('change', { bubbles: true })); });
      ['dragenter', 'dragover'].forEach(function (ev) { inp.addEventListener(ev, function () { zone.classList.add('is-over'); }); });
      ['dragleave', 'drop'].forEach(function (ev) { inp.addEventListener(ev, function () { zone.classList.remove('is-over'); }); });
      if (inp.files && inp.files.length) render();
    });
  }

  function forms(root) {
    $qa('form', root).forEach(function (f) {
      if (f.hasAttribute('data-oj-done') || f.hasAttribute('data-oj-raw')) return;
      f.setAttribute('data-oj-done', '');
      // شريط أزرار الحفظ
      var subs = $qa('button[type="submit"], input[type="submit"]', f);
      if (subs.length) {
        var bar = subs[0].parentElement;
        if (bar && bar !== f && bar.parentElement === f && subs.every(function (b) { return bar.contains(b); }) && !$q('input:not([type=hidden]), select, textarea', bar) && f.offsetHeight > 420) {
          bar.classList.add('oj-form-actions');
        }
      }
      // تسمية المحرّرات: <p>محتوى …:</p> داخل form-floating
      $qa('.form-floating > p:first-child', f).forEach(function (p) { p.classList.add('oj-field-label'); });
      $qa('.form-floating:has(> .form-select.select2), .form-floating:has(> select.select2)', f).forEach(function (w) { w.classList.add('oj-has-s2'); });
    });
    // شارات (عربي)/(انجليزي)/(اختياري) داخل التسميات
    try { dropzones(root); } catch (e) { console.error(e); }
    $qa('label sup, p.oj-field-label sup, .oj-upl-tx sup', root).forEach(function (s) {
      if (s.classList.contains('oj-tag')) return;
      var t = txt(s).replace(/[()]/g, '').trim();
      s.classList.add('oj-tag');
      if (/^(عربي|عربى|ar)$/i.test(t)) s.classList.add('is-ar');
      else if (/^(انجليزي|إنجليزي|انكليزي|en)$/i.test(t)) s.classList.add('is-en');
      else if (/اختياري/.test(t)) s.classList.add('is-opt');
      else s.classList.add('is-note');
    });
  }

  function enhance() {
    var root = document.getElementById('ojContent');
    if (!root) return;
    try { pageHeader(root); } catch (e) { console.error(e); }
    try { tables(root); } catch (e) { console.error(e); }
    try { forms(root); } catch (e) { console.error(e); }
    root.classList.add('oj-ready');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhance); else enhance();
  document.addEventListener('oj:page', function () { setTimeout(enhance, 0); });
  window.ojEnhance = enhance;
})();
