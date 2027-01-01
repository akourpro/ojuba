(function () {
  var form = document.querySelector('form[data-oj-content]');
  if (!form || form.hasAttribute('data-oj-bt')) return;
  form.setAttribute('data-oj-bt', '');

  var $ = window.jQuery;
  var cType = form.getAttribute('data-oj-content');
  var itemId = parseInt(form.getAttribute('data-oj-item'), 10) || 0;
  var KEY = 'oj-draft:' + cType + ':' + (itemId || 'new');
  var FIELDS = ['name', 'name_en', 'description', 'description_en', 'tags', 'tags_en', 'slug'].filter(function (n) { return !!form.querySelector('[name="' + n + '"]'); });
  var revBox = document.getElementById('ojRevBox');
  if (!revBox && itemId) {
    revBox = document.createElement('div');
    revBox.id = 'ojRevBox';
    revBox.className = 'oj-rev-inline mt-4';
    revBox.innerHTML = '<h6><i class="mdi mdi-history"></i> المراجعات</h6><div class="oj-rev-list small text-muted">تُحفظ نسخة قبل كل تعديل يغيّر النص.</div>';
    form.appendChild(revBox);
  }

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function field(n) { return form.querySelector('[name="' + n + '"]'); }
  function isNote(el) { return el && $ && $(el).next('.note-editor').length > 0; }
  function getVal(n) {
    var el = field(n); if (!el) return '';
    if (isNote(el)) { try { return $(el).summernote('code'); } catch (e) { } }
    return el.value;
  }
  function setVal(n, v) {
    var el = field(n); if (!el || v == null) return;
    if (isNote(el)) { try { $(el).summernote('code', v); return; } catch (e) { } }
    el.value = v;
  }
  function snapshot() { var o = {}; FIELDS.forEach(function (n) { o[n] = getVal(n); }); return o; }
  function plain(h) { var d = document.createElement('div'); d.innerHTML = h || ''; return (d.textContent || '').replace(/\s+/g, ' ').trim(); }
  function same(a, b) {
    return FIELDS.every(function (n) {
      var x = a[n] || '', y = b[n] || '';
      return (n.indexOf('description') === 0) ? plain(x) === plain(y) : x === y;
    });
  }

  var status = form.querySelector('#status');
  var sched = form.querySelector('[data-oj-schedule]');
  var pad = function (x) { return (x < 10 ? '0' : '') + x; };
  function localVal(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); }
  var schedInp = form.querySelector('#publishAt');
  if (schedInp && schedInp.getAttribute('data-ts')) schedInp.value = localVal(new Date(parseInt(schedInp.getAttribute('data-ts'), 10) * 1000));
  var tz = form.querySelector('[name="publish_tz"]');
  if (tz) tz.value = String(new Date().getTimezoneOffset());
  function syncSchedule() {
    if (!sched || !status) return;
    var on = status.value === 'scheduled';
    sched.style.display = on ? '' : 'none';
    var inp = sched.querySelector('input');
    if (on && inp && !inp.value) {
      var d = new Date(Date.now() + 3600 * 1000); d.setMinutes(0, 0, 0);
      inp.value = localVal(d);
    }
    var btn = form.querySelector('button[name="submit"]');
    if (btn) {
      if (!btn.dataset.ojLabel) btn.dataset.ojLabel = btn.innerHTML;
      btn.innerHTML = on ? '<i class="mdi mdi-calendar-clock"></i> جدولة النشر' : btn.dataset.ojLabel;
    }
  }
  if (status) { status.addEventListener('change', syncSchedule); syncSchedule(); }

  var bar = document.createElement('div');
  bar.className = 'oj-draft-status small text-muted mt-2';
  var actions = form.querySelector('.oj-pbox-actions') || (form.querySelector('button[name="submit"]') || {}).parentNode;

  if (actions && actions.classList && actions.classList.contains('oj-pbox-actions')) {
    if (actions.parentNode) actions.parentNode.insertBefore(bar, actions.nextSibling);
  } else if (actions && actions !== form) {
    bar.className = 'oj-draft-status oj-draft-inline small text-muted';
    actions.appendChild(bar);
  } else if (actions && actions.parentNode) {
    actions.parentNode.insertBefore(bar, actions.nextSibling);
  }

  var initial = null, timer = null, dirty = false;
  function store() {
    if (!form.isConnected) { clearInterval(timer); window.removeEventListener('beforeunload', store); return; }
    if (!dirty) return;
    var snap = snapshot();
    if (initial && same(snap, initial)) { try { localStorage.removeItem(KEY); } catch (e) { } bar.textContent = ''; dirty = false; return; }
    try {
      localStorage.setItem(KEY, JSON.stringify({ t: Date.now(), d: snap }));
      var now = new Date();
      bar.innerHTML = '<i class="mdi mdi-content-save-check-outline"></i> حُفظت المسودة على هذا الجهاز ' + now.getHours() + ':' + (now.getMinutes() < 10 ? '0' : '') + now.getMinutes();
    } catch (e) { }
    dirty = false;
  }
  var deb = null;
  function markDirty() { dirty = true; clearTimeout(deb); deb = setTimeout(store, 2500); }
  form.addEventListener('input', markDirty, true);
  form.addEventListener('change', markDirty, true);
  if ($) $(form).on('summernote.change', markDirty);
  form.addEventListener('submit', function () { try { localStorage.removeItem(KEY); } catch (e) { } });

  function offerRestore() {
    var raw = null;
    try { raw = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { }
    if (!raw || !raw.d || same(raw.d, initial)) { try { localStorage.removeItem(KEY); } catch (e) { } return; }
    var when = new Date(raw.t);
    var box = document.createElement('div');
    box.className = 'alert alert-warning d-flex flex-wrap align-items-center gap-2 oj-draft-offer';
    box.innerHTML = '<i class="mdi mdi-file-restore-outline fs-4"></i><div class="flex-grow-1">توجد مسودة لم تُحفظ من ' + esc(when.toLocaleString('ar')) + '.</div>' +
      '<button type="button" class="btn btn-sm btn-warning" data-r="1">استعادة المسودة</button>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-r="0">تجاهل</button>';
    form.parentNode.insertBefore(box, form);
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if (b.getAttribute('data-r') === '1') { FIELDS.forEach(function (n) { setVal(n, raw.d[n]); }); dirty = true; store(); }
      else { try { localStorage.removeItem(KEY); } catch (er) { } }
      box.remove();
    });
  }

  setTimeout(function () {
    initial = snapshot();
    offerRestore();
    timer = setInterval(store, 10000);
    window.addEventListener('beforeunload', store);
  }, 900);

  if (!revBox || !itemId || !$) return;
  var list = revBox.querySelector('.oj-rev-list');
  function api(payload) {
    payload.type = cType;
    return $.ajax({ type: 'POST', url: 'api/content', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload), dataType: 'json', contentType: 'application/json' });
  }
  function load() {
    api({ action: 'revisions', id: itemId }).done(function (r) {
      var rows = (r && r.revisions) || [];
      if (!rows.length) { list.innerHTML = 'لا توجد مراجعات بعد. تُحفظ نسخة قبل كل تعديل يغيّر النص.'; return; }
      list.innerHTML = '<ul class="oj-rev-items">' + rows.map(function (x) {
        return '<li><div><b>' + esc(x.ago) + '</b>' + (x.by ? ' · ' + esc(x.by) : '') + '<div class="text-muted" title="' + esc(x.date) + '">' + esc(x.name).slice(0, 60) + ' · ' + x.len + ' حرف</div></div>' +
          '<button type="button" class="btn btn-sm btn-outline-primary" data-rev="' + x.id + '">استعادة</button></li>';
      }).join('') + '</ul>';
    }).fail(function () { list.textContent = 'تعذّر تحميل المراجعات.'; });
  }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rev]'); if (!b) return;
    var go = function () {
      b.disabled = true;
      api({ action: 'revision', id: parseInt(b.getAttribute('data-rev'), 10), item: itemId }).done(function (r) {
        b.disabled = false;
        if (!r || !r.status) { window.Swal && Swal.fire({ icon: 'error', title: (r && r.message) || 'تعذّرت الاستعادة' }); return; }
        ['name', 'name_en', 'description', 'description_en', 'tags', 'tags_en'].forEach(function (n) { if (field(n)) setVal(n, r.revision[n]); });
        dirty = true; store();
        window.Swal && Swal.fire({ icon: 'success', title: 'استُعيدت المراجعة', text: 'راجع المحتوى ثم احفظ التعديلات. النسخة الحالية ستُحفظ كمراجعة أيضاً.' });
      }).fail(function () { b.disabled = false; });
    };
    if (window.Swal) {
      Swal.fire({ icon: 'question', title: 'استعادة هذه المراجعة؟', text: 'سيُستبدل المحتوى الظاهر في المحرر (لن يُحفظ حتى تحفظ النموذج).', showCancelButton: true, confirmButtonText: 'استعادة', cancelButtonText: 'إلغاء' })
        .then(function (res) { if (res.isConfirmed) go(); });
    } else if (confirm('استعادة هذه المراجعة؟')) go();
  });
  load();
})();
