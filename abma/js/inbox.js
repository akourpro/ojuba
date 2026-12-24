/* صندوق الوارد الموحّد — abma/inbox
   ثلاثة أعمدة: المصادر | القائمة | الرسالة المفتوحة. كل البيانات عبر abma/api/inbox (POST JSON + CSRF).
   يُعاد تحميله مع كل زيارة PJAX؛ مستمعو document/window يُزالون تلقائياً عند المغادرة (ojuba-pjax-guard). */
(function () {
  var root = document.getElementById('ojInbox');
  if (!root || root.hasAttribute('data-ready')) return;
  root.setAttribute('data-ready', '1');

  var $ = window.jQuery;
  var els = {
    boxes: document.getElementById('ojIbBoxes'),
    boxSel: document.getElementById('ojIbBoxSel'),
    tabs: document.getElementById('ojIbTabs'),
    q: document.getElementById('ojIbQ'),
    items: document.getElementById('ojIbItems'),
    foot: document.getElementById('ojIbFoot'),
    view: document.getElementById('ojIbView')
  };
  var state = { box: root.getAttribute('data-box') || 'all', status: 'open', q: '', page: 1, pages: 1, items: [], current: root.getAttribute('data-open') || '', loading: false };
  var smtp = root.getAttribute('data-smtp') === '1';
  var owner = root.getAttribute('data-owner') === '1';

  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var initial = function (n) { n = String(n || '').trim(); return n ? n.charAt(0).toUpperCase() : '؟'; };
  var hue = function (s) { var h = 0; s = String(s || ''); for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) % 360; return h; };
  var toast = function (icon, title) { if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2000 }); };
  var stLabel = { new: 'جديد', read: 'مقروء', done: 'تمت المعالجة' };
  var extra = { admins: [], replies: [], item: null };

  function api(payload) {
    return $.ajax({ type: 'POST', url: 'api/inbox', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload) });
  }

  /* عدّاد القائمة الجانبية + الجرس */
  function setUnread(n) {
    document.querySelectorAll('[data-oj-inbox-count]').forEach(function (b) {
      b.textContent = n > 99 ? '99+' : n;
      b.hidden = !n;
    });
  }

  function syncUrl() {
    var p = new URLSearchParams();
    if (state.box !== 'all') p.set('box', state.box);
    if (state.current) p.set('open', state.current);
    var url = location.pathname + (p.toString() ? '?' + p.toString() : '');
    try { history.replaceState(history.state, '', url); } catch (e) {}
  }

  /* ---------- المصادر ---------- */
  function renderBoxes(boxes) {
    els.boxes.innerHTML = boxes.map(function (b) {
      return '<button type="button" class="oj-ib-box' + (b.id === state.box ? ' is-on' : '') + '" data-box="' + esc(b.id) + '">' +
        '<i class="mdi ' + esc(b.icon) + '"></i><span>' + esc(b.label) + '</span>' + (b.new ? '<b>' + b.new + '</b>' : '') + '</button>';
    }).join('');
    els.boxSel.innerHTML = boxes.map(function (b) {
      return '<option value="' + esc(b.id) + '"' + (b.id === state.box ? ' selected' : '') + '>' + esc(b.label) + (b.new ? ' (' + b.new + ')' : '') + '</option>';
    }).join('');
  }

  /* ---------- القائمة ---------- */
  function renderItems(append) {
    if (!state.items.length) {
      els.items.innerHTML = '<div class="oj-ib-none"><i class="mdi mdi-inbox-outline"></i>' +
        (state.q ? 'لا توجد رسائل مطابقة للبحث' : (state.status === 'done' ? 'لا توجد رسائل تمت معالجتها' : 'الصندوق فارغ — لا رسائل هنا')) + '</div>';
      els.foot.innerHTML = '';
      return;
    }
    els.items.innerHTML = state.items.map(function (it) {
      return '<button type="button" role="option" class="oj-ib-item is-' + it.status + (it.key === state.current ? ' is-on' : '') + '" data-key="' + it.key + '" aria-selected="' + (it.key === state.current) + '">' +
        '<span class="oj-ib-av" style="--h:' + hue(it.name) + '">' + esc(initial(it.name)) + '</span>' +
        '<span class="oj-ib-meta"><span class="oj-ib-row"><b>' + esc(it.name) + '</b><time title="' + esc(it.date) + '">' + esc(it.ago) + '</time></span>' +
        '<span class="oj-ib-src"><i class="mdi ' + (it.src === 'c' ? 'mdi-email-outline' : 'mdi-form-select') + '"></i>' + esc(it.source) +
        (it.status === 'done' ? ' <em class="oj-ib-done"><i class="mdi mdi-check"></i> تمت المعالجة</em>' : '') +
        (it.assigned_name ? ' <em class="oj-ib-asg" title="مُسندة"><i class="mdi mdi-account-check-outline"></i> ' + esc(it.assigned_name) + '</em>' : '') +
        (it.notes ? ' <em class="oj-ib-nt" title="ملاحظات داخلية"><i class="mdi mdi-note-text-outline"></i> ' + it.notes + '</em>' : '') + '</span>' +
        '<span class="oj-ib-pre">' + esc(it.preview || '—') + '</span></span></button>';
    }).join('');
    els.foot.innerHTML = state.page < state.pages ? '<button type="button" class="btn btn-sm btn-outline-secondary w-100" data-more>تحميل المزيد</button>' : '';
  }

  function load(reset) {
    if (state.loading) return;
    state.loading = true;
    if (reset) { state.page = 1; els.items.classList.add('is-loading'); }
    api({ action: 'list', box: state.box, status: state.status, q: state.q, page: state.page }).done(function (res) {
      if (!res || !res.status) return;
      state.items = reset ? res.items : state.items.concat(res.items);
      state.pages = res.pages;
      renderBoxes(res.boxes);
      renderItems();
      setUnread(res.unread);
    }).always(function () { state.loading = false; els.items.classList.remove('is-loading'); });
  }

  /* ---------- الرسالة ---------- */
  function fieldHtml(f) {
    var v = String(f.value || '');
    var val;
    if (f.file) val = '<a href="' + esc(f.file) + '" target="_blank" rel="noopener" data-no-pjax class="oj-ib-file"><i class="mdi mdi-paperclip"></i> ' + esc(v) + '</a>';
    else if (!v) val = '<span class="text-muted">—</span>';
    else if (f.type === 'email') val = '<a href="mailto:' + esc(v) + '" dir="ltr">' + esc(v) + '</a>';
    else if (f.type === 'tel') val = '<a href="tel:' + esc(v) + '" dir="ltr">' + esc(v) + '</a>';
    else if (f.type === 'url') val = '<a href="' + esc(v) + '" target="_blank" rel="noopener nofollow" dir="ltr">' + esc(v) + '</a>';
    else val = '<span class="oj-ib-text">' + esc(v) + '</span>';
    return '<div class="oj-ib-field' + (f.type === 'textarea' ? ' is-long' : '') + '"><dt>' + esc(f.label) + '</dt><dd>' + val + '</dd></div>';
  }

  function renderView(it) {
    var digits = String(it.phone || '').replace(/\D+/g, '');
    if (digits.indexOf('0') === 0 && digits.length === 10) digits = '966' + digits.slice(1);
    var actions =
      (it.status !== 'done'
        ? '<button type="button" class="btn btn-sm btn-success" data-act="done"><i class="mdi mdi-check"></i> تمت المعالجة</button>'
        : '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="read"><i class="mdi mdi-inbox-arrow-up-outline"></i> إعادة للوارد</button>') +
      (it.email ? '<button type="button" class="btn btn-sm btn-primary" data-act="reply"><i class="mdi mdi-reply"></i> رد</button>' : '') +
      (digits ? '<a class="btn btn-sm btn-outline-success" href="https://wa.me/' + digits + '" target="_blank" rel="noopener"><i class="mdi mdi-whatsapp"></i> واتساب</a>' : '') +
      (it.phone ? '<a class="btn btn-sm btn-outline-secondary" href="tel:' + esc(it.phone) + '"><i class="mdi mdi-phone-outline"></i> اتصال</a>' : '') +
      '<span class="oj-ib-sp"></span>' +
      '<button type="button" class="btn btn-sm btn-icon btn-outline-secondary" data-act="unread" title="تعليم كغير مقروءة (U)"><i class="mdi mdi-email-mark-as-unread"></i></button>' +
      (it.email ? '<button type="button" class="btn btn-sm btn-icon btn-outline-secondary" data-act="copy" data-copy="' + esc(it.email) + '" title="نسخ البريد"><i class="mdi mdi-content-copy"></i></button>' : '') +
      (owner && it.src === 'f' && it.form_id ? '<a class="btn btn-sm btn-icon btn-outline-secondary" href="forms/' + it.form_id + '/entries" title="كل ردود هذا النموذج"><i class="mdi mdi-table"></i></a>' : '') +
      '<button type="button" class="btn btn-sm btn-icon btn-outline-danger" data-act="delete" title="حذف"><i class="mdi mdi-delete-outline"></i></button>';

    var meta = [];
    if (it.date) meta.push('<span title="' + esc(it.date) + '"><i class="mdi mdi-clock-outline"></i> ' + esc(it.ago) + ' · ' + esc(it.date) + '</span>');
    if (it.lang) meta.push('<span><i class="mdi mdi-translate"></i> ' + (it.lang === 'en' ? 'English' : 'العربية') + '</span>');
    if (it.page) meta.push('<a href="' + esc(it.page) + '" target="_blank" rel="noopener" dir="ltr"><i class="mdi mdi-link-variant"></i> الصفحة</a>');
    if (it.ip) meta.push('<span dir="ltr">IP ' + esc(it.ip) + '</span>');

    var composer = '';
    if (it.email) {
      composer = '<form class="oj-ib-reply" id="ojIbReply" hidden>' +
        '<div class="oj-ib-reply-h"><i class="mdi mdi-reply"></i> رد إلى <b dir="ltr">' + esc(it.email) + '</b></div>' +
        (smtp ? '' : '<div class="alert alert-warning py-2 small mb-2"><i class="mdi mdi-alert-outline"></i> إعدادات البريد (SMTP) غير مضبوطة بعد — يمكنك فتح برنامج البريد بدلاً من ذلك.</div>') +
        '<input class="form-control mb-2" name="subject" value="' + esc('رد: ' + it.source) + '" placeholder="عنوان الرد" required>' +
        '<div class="oj-ib-canned">' + cannedHtml() + '</div>' +
        '<textarea class="form-control mb-2" name="message" rows="6" placeholder="اكتب ردك هنا…" required></textarea>' +
        '<div class="d-flex gap-2 flex-wrap">' +
        (smtp ? '<button type="submit" class="btn btn-primary"><i class="mdi mdi-send-outline"></i> إرسال الرد</button>' : '') +
        '<a class="btn btn-outline-secondary" href="mailto:' + esc(it.email) + '?subject=' + encodeURIComponent('رد: ' + it.source) + '"><i class="mdi mdi-email-edit-outline"></i> فتح في برنامج البريد</a>' +
        '<button type="button" class="btn btn-link text-muted ms-auto" data-act="cancel-reply">إلغاء</button></div>' +
        '<small class="text-muted d-block mt-2">بعد الإرسال تُنقل الرسالة تلقائياً إلى «تمت المعالجة». في الردود الجاهزة يُستبدل <code>{name}</code> باسم المرسل و<code>{site}</code> باسم موقعك.</small></form>';
    }

    els.view.innerHTML =
      '<div class="oj-ib-msg" data-key="' + it.key + '">' +
        '<div class="oj-ib-mhead">' +
          '<button type="button" class="oj-ib-back" data-act="back" aria-label="رجوع للقائمة"><i class="mdi mdi-arrow-right"></i></button>' +
          '<span class="oj-ib-av lg" style="--h:' + hue(it.name) + '">' + esc(initial(it.name)) + '</span>' +
          '<div class="oj-ib-who"><h2>' + esc(it.name) + '</h2>' +
            '<div><span class="oj-ib-tag"><i class="mdi ' + (it.src === 'c' ? 'mdi-email-outline' : 'mdi-form-select') + '"></i> ' + esc(it.source) + '</span>' +
            '<span class="oj-ib-st is-' + it.status + '">' + stLabel[it.status] + '</span></div></div>' +
        '</div>' +
        '<div class="oj-ib-actions">' + actions + '</div>' + assignHtml(it) +
        '<dl class="oj-ib-fields">' + it.fields.map(fieldHtml).join('') + '</dl>' +
        '<div class="oj-ib-mmeta">' + meta.join('') + '</div>' +
        composer + notesHtml(it) +
      '</div>';
    root.classList.add('is-viewing');
  }

  function assignHtml(it) {
    if (!extra.admins.length) return '';
    var me = extra.admins.filter(function (a) { return /\(أنت\)$/.test(a.name); })[0];
    return '<div class="oj-ib-assign"><label for="ojIbAssign"><i class="mdi mdi-account-arrow-left-outline"></i> مُسندة إلى</label>' +
      '<select class="form-select form-select-sm" id="ojIbAssign" data-assign><option value="0">— غير مُسندة —</option>' +
      extra.admins.map(function (a) { return '<option value="' + a.id + '"' + (a.id === it.assigned ? ' selected' : '') + '>' + esc(a.name) + '</option>'; }).join('') + '</select>' +
      (me && me.id !== it.assigned ? '<button type="button" class="btn btn-sm btn-outline-primary" data-act="assign-me" data-id="' + me.id + '">إسناد لي</button>' : '') + '</div>';
  }
  function noteItem(n) {
    return '<li data-note="' + n.id + '"><div class="oj-ib-nh"><b>' + esc(n.author) + '</b><time title="' + esc(n.date) + '">' + esc(n.ago) + '</time>' +
      (n.mine || owner ? '<button type="button" class="oj-ib-ndel" data-act="note-del" data-id="' + n.id + '" aria-label="حذف الملاحظة"><i class="mdi mdi-close"></i></button>' : '') +
      '</div><p>' + esc(n.note) + '</p></li>';
  }
  function notesHtml(it) {
    var notes = it.notes || [];
    return '<section class="oj-ib-notes" aria-label="ملاحظات داخلية"><h3><i class="mdi mdi-note-text-outline"></i> ملاحظات داخلية <small>لا يراها المرسل</small></h3>' +
      '<ul id="ojIbNotes">' + notes.map(noteItem).join('') + '</ul>' +
      '<form id="ojIbNoteForm" class="oj-ib-noteform"><textarea class="form-control" name="note" rows="2" placeholder="أضف ملاحظة لفريقك… (مثال: اتصلت به وسيرسل التفاصيل غداً)" aria-label="ملاحظة جديدة"></textarea>' +
      '<button type="submit" class="btn btn-sm btn-secondary"><i class="mdi mdi-plus"></i> إضافة ملاحظة</button></form></section>';
  }
  function cannedHtml() {
    return '<select class="form-select form-select-sm" data-canned aria-label="ردود جاهزة"><option value="">ردود جاهزة…</option>' +
      extra.replies.map(function (r) { return '<option value="' + r.id + '">' + esc(r.title) + '</option>'; }).join('') + '</select>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="canned-save" title="حفظ النص الحالي كرد جاهز"><i class="mdi mdi-content-save-outline"></i> حفظ كرد جاهز</button>' +
      (extra.replies.length ? '<button type="button" class="btn btn-sm btn-icon btn-outline-danger" data-act="canned-del" title="حذف الرد الجاهز المختار" aria-label="حذف الرد الجاهز المختار"><i class="mdi mdi-delete-outline"></i></button>' : '');
  }
  function refreshCanned() { var c = els.view.querySelector('.oj-ib-canned'); if (c) c.innerHTML = cannedHtml(); }

  function open(key, focusView) {
    if (!key) return;
    state.current = key;
    syncUrl();
    els.items.querySelectorAll('.oj-ib-item').forEach(function (b) {
      var on = b.getAttribute('data-key') === key;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-selected', on);
      if (on) { b.classList.remove('is-new'); b.classList.add('is-read'); b.scrollIntoView({ block: 'nearest' }); }
    });
    els.view.innerHTML = '<div class="oj-ib-empty"><span class="spinner-border text-primary"></span></div>';
    root.classList.add('is-viewing');
    api({ action: 'get', key: key }).done(function (res) {
      if (!res || !res.status) { els.view.innerHTML = '<div class="oj-ib-empty"><i class="mdi mdi-alert-circle-outline"></i><b>' + esc((res && res.message) || 'تعذّر فتح الرسالة') + '</b></div>'; return; }
      var local = state.items.filter(function (x) { return x.key === key; })[0];
      if (local) local.status = res.item.status;
      extra.admins = res.admins || []; extra.replies = res.replies || []; extra.item = res.item;
      renderView(res.item);
      setUnread(res.unread);
      if (focusView) { var h = els.view.querySelector('h2'); if (h) { h.tabIndex = -1; h.focus(); } }
    });
  }

  function setStatus(status) {
    var key = state.current;
    if (!key) return;
    api({ action: 'status', key: key, status: status }).done(function (res) {
      if (!res || !res.status) return;
      toast('success', res.message);
      setUnread(res.unread);
      var idx = -1;
      state.items.forEach(function (x, i) { if (x.key === key) { x.status = status; idx = i; } });
      var leaves = (state.status === 'open' && status === 'done') || (state.status === 'done' && status !== 'done') || (state.status === 'new' && status !== 'new');
      if (leaves && idx > -1) {
        state.items.splice(idx, 1);
        var next = state.items[idx] || state.items[idx - 1];
        renderItems();
        if (next && status !== 'new') open(next.key); else { state.current = ''; syncUrl(); resetView(); }
      } else {
        renderItems();
        if (status === 'new') { state.current = ''; syncUrl(); resetView(); } else open(key);
      }
      load(true);
    });
  }

  function resetView() {
    els.view.innerHTML = '<div class="oj-ib-empty"><i class="mdi mdi-email-open-outline"></i><b>اختر رسالة لعرضها</b></div>';
    root.classList.remove('is-viewing');
  }

  /* ---------- الأحداث ---------- */
  els.boxes.addEventListener('click', function (e) {
    var b = e.target.closest('[data-box]');
    if (!b) return;
    state.box = b.getAttribute('data-box'); state.current = ''; syncUrl(); resetView(); load(true);
  });
  els.boxSel.addEventListener('change', function () { state.box = els.boxSel.value; state.current = ''; syncUrl(); resetView(); load(true); });
  els.tabs.addEventListener('click', function (e) {
    var b = e.target.closest('[data-st]');
    if (!b) return;
    els.tabs.querySelectorAll('[data-st]').forEach(function (x) { x.setAttribute('aria-selected', x === b); });
    state.status = b.getAttribute('data-st'); load(true);
  });
  var qt;
  els.q.addEventListener('input', function () { clearTimeout(qt); qt = setTimeout(function () { state.q = els.q.value.trim(); load(true); }, 300); });
  els.items.addEventListener('click', function (e) { var b = e.target.closest('.oj-ib-item'); if (b) open(b.getAttribute('data-key'), window.innerWidth < 992); });
  els.foot.addEventListener('click', function (e) { if (e.target.closest('[data-more]')) { state.page++; load(false); } });

  els.view.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    var act = b.getAttribute('data-act');
    if (act === 'assign-me') { assign(+b.getAttribute('data-id')); return; }
    if (act === 'note-del') {
      var nid = b.getAttribute('data-id');
      api({ action: 'note_delete', id: nid }).done(function (res) {
        if (!res || !res.status) { toast('error', (res && res.message) || 'تعذّر الحذف'); return; }
        var li = els.view.querySelector('[data-note="' + nid + '"]'); if (li) li.remove();
        bumpNotes(-1);
      });
      return;
    }
    if (act === 'canned-save') {
      var ta = els.view.querySelector('#ojIbReply textarea');
      if (!ta || !ta.value.trim()) { toast('info', 'اكتب نص الرد أولاً ثم احفظه'); return; }
      Swal.fire({ title: 'حفظ كرد جاهز', input: 'text', inputLabel: 'اسم مختصر للرد', inputPlaceholder: 'مثال: شكر واستلام الطلب', showCancelButton: true, confirmButtonText: 'حفظ', cancelButtonText: 'إلغاء',
        inputValidator: function (v) { return !v.trim() ? 'اكتب اسماً للرد' : null; } })
        .then(function (r) {
          if (!r.isConfirmed) return;
          api({ action: 'reply_save', title: r.value, body: ta.value }).done(function (res) {
            if (res && res.status) { extra.replies = res.replies; refreshCanned(); toast('success', res.message); }
          });
        });
      return;
    }
    if (act === 'canned-del') {
      var sel = els.view.querySelector('[data-canned]');
      if (!sel || !sel.value) { toast('info', 'اختر الرد الجاهز الذي تريد حذفه أولاً'); return; }
      api({ action: 'reply_delete', id: sel.value }).done(function (res) {
        if (res && res.status) { extra.replies = res.replies; refreshCanned(); toast('success', res.message); }
      });
      return;
    }
    if (act === 'done') setStatus('done');
    else if (act === 'read') setStatus('read');
    else if (act === 'unread') setStatus('new');
    else if (act === 'back') { root.classList.remove('is-viewing'); var cur = els.items.querySelector('.is-on'); if (cur) cur.focus(); }
    else if (act === 'copy') { (navigator.clipboard ? navigator.clipboard.writeText(b.getAttribute('data-copy')) : Promise.reject()).then(function () { toast('success', 'نُسخ البريد'); }, function () {}); }
    else if (act === 'reply') { var f = document.getElementById('ojIbReply'); if (f) { f.hidden = false; f.scrollIntoView({ behavior: 'smooth', block: 'center' }); f.querySelector('textarea').focus(); } }
    else if (act === 'cancel-reply') { var f2 = document.getElementById('ojIbReply'); if (f2) f2.hidden = true; }
    else if (act === 'delete') {
      Swal.fire({ title: 'حذف هذه الرسالة؟', text: 'لا يمكن التراجع عن الحذف.', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
        .then(function (r) {
          if (!r.isConfirmed) return;
          var key = state.current;
          api({ action: 'delete', key: key }).done(function (res) {
            if (!res || !res.status) return;
            toast('success', res.message); setUnread(res.unread);
            var idx = -1; state.items.forEach(function (x, i) { if (x.key === key) idx = i; });
            if (idx > -1) state.items.splice(idx, 1);
            renderItems();
            var next = state.items[idx] || state.items[idx - 1];
            if (next) open(next.key); else { state.current = ''; syncUrl(); resetView(); }
          });
        });
    }
  });

  function bumpNotes(d) {
    var it = state.items.filter(function (x) { return x.key === state.current; })[0];
    if (it) { it.notes = Math.max(0, (it.notes || 0) + d); renderItems(); }
  }
  function assign(id) {
    api({ action: 'assign', key: state.current, admin_id: id }).done(function (res) {
      if (!res || !res.status) { toast('error', (res && res.message) || ''); return; }
      toast('success', res.message);
      if (extra.item) { extra.item.assigned = id; }
      var it = state.items.filter(function (x) { return x.key === state.current; })[0];
      var a = extra.admins.filter(function (x) { return x.id === id; })[0];
      if (it) { it.assigned = id; it.assigned_name = a ? a.name.replace(/ \(أنت\)$/, '') : ''; if (a && /\(أنت\)$/.test(a.name)) it.assigned_name = 'أنت'; }
      if (state.box === 'mine' && it && !id) { load(true); } else renderItems();
      var bar = els.view.querySelector('.oj-ib-assign');
      if (bar && extra.item) bar.outerHTML = assignHtml(extra.item);
      var mineBox = els.boxes.querySelector('[data-box="mine"]');
      if (mineBox) { var b = mineBox.querySelector('b'); if (res.mine) { if (!b) { b = document.createElement('b'); mineBox.appendChild(b); } b.textContent = res.mine; } else if (b) b.remove(); }
    });
  }
  els.view.addEventListener('change', function (e) {
    if (e.target.matches('[data-assign]')) assign(+e.target.value);
    else if (e.target.matches('[data-canned]')) {
      var r = extra.replies.filter(function (x) { return String(x.id) === e.target.value; })[0];
      var ta = els.view.querySelector('#ojIbReply textarea');
      if (r && ta) {
        var name = extra.item ? extra.item.name : '';
        var txt = r.body.replace(/\{name\}/g, name).replace(/\{site\}/g, root.getAttribute('data-site-name') || '');
        var st = ta.selectionStart || 0, en = ta.selectionEnd || 0;
        ta.value = ta.value.slice(0, st) + txt + ta.value.slice(en);
        ta.focus(); ta.selectionStart = ta.selectionEnd = st + txt.length;
      }
    }
  });

  els.view.addEventListener('submit', function (e) {
    var nf = e.target.closest('#ojIbNoteForm');
    if (nf) {
      e.preventDefault();
      var v = nf.note.value.trim();
      if (!v) return;
      var nb = nf.querySelector('[type=submit]'); nb.disabled = true;
      api({ action: 'note_add', key: state.current, note: v }).done(function (res) {
        if (!res || !res.status) { toast('error', (res && res.message) || ''); return; }
        document.getElementById('ojIbNotes').insertAdjacentHTML('beforeend', noteItem(res.note));
        nf.note.value = ''; bumpNotes(1);
      }).always(function () { nb.disabled = false; });
      return;
    }
    var f = e.target.closest('#ojIbReply');
    if (!f) return;
    e.preventDefault();
    var btn = f.querySelector('[type=submit]');
    if (btn) { btn.disabled = true; btn.classList.add('oj-busy'); }
    api({ action: 'reply', key: state.current, subject: f.subject.value, message: f.message.value }).done(function (res) {
      if (res && res.status) { toast('success', res.message); setUnread(res.unread); setStatus('done'); }
      else Swal.fire('تعذّر الإرسال', (res && res.message) || '', 'error');
    }).fail(function () { Swal.fire('تعذّر الإرسال', 'تعذّر الاتصال', 'error'); })
      .always(function () { if (btn) { btn.disabled = false; btn.classList.remove('oj-busy'); } });
  });

  /* اختصارات لوحة المفاتيح */
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    var t = e.target;
    if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
    if (document.querySelector('.swal2-container')) return;
    var k = e.key.toLowerCase();
    var idx = -1;
    state.items.forEach(function (x, i) { if (x.key === state.current) idx = i; });
    if (k === 'arrowdown' || k === 'j') { var n = state.items[idx + 1]; if (n) { e.preventDefault(); open(n.key); } }
    else if (k === 'arrowup' || k === 'k') { var p = state.items[idx - 1]; if (p) { e.preventDefault(); open(p.key); } }
    else if (k === 'e' && state.current) { e.preventDefault(); setStatus('done'); }
    else if (k === 'u' && state.current) { e.preventDefault(); setStatus('new'); }
    else if (k === 'r' && state.current) { var rb = els.view.querySelector('[data-act=reply]'); if (rb) { e.preventDefault(); rb.click(); } }
    else if (k === '/') { e.preventDefault(); els.q.focus(); }
  });

  load(true);
  if (state.current) open(state.current);
})();
