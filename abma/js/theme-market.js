/* متجر القوالب داخل صفحة القوالب (abma/templates) — تبويبات + فهرس موقّع + تقرير توافق + تثبيت/تحديث.
   كل منطق الأمان (التوقيع، SHA-256، الفحص) بالخادم: api/theme-market → includes/themes.php. آمن مع PJAX. */
(function () {
  var $ = window.jQuery;
  var root = document.getElementById('tmStore');
  if (!root || root.hasAttribute('data-ready')) return;
  root.setAttribute('data-ready', '1');

  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var api = function (payload) {
    return $.ajax({ type: 'POST', url: 'api/theme-market', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload) });
  };
  var toast = function (icon, title) { if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2600 }); };
  var reload = function () { var u = new URL('templates?tab=store&r=' + Date.now(), location.href).href; if (window.OJ && OJ.go) OJ.go(u); else location.href = u; };
  var ACT = { company: 'شركات', tech_company: 'منتجات تقنية', consulting_company: 'خدمات مهنية', blog: 'مدونات وأخبار', personal_portfolio: 'معارض شخصية', other: 'أخرى' };
  var LANG = { ar: 'عربي', en: 'إنجليزي' };
  var data = null, filter = '', q = '', loading = false;

  /* ---------- التبويبات ---------- */
  var showTab = function (name) {
    var store = name === 'store';
    document.getElementById('tplStore').hidden = !store;
    document.getElementById('tplInstalled').hidden = store;
    [].forEach.call(document.querySelectorAll('[data-tpl-tab]'), function (b) {
      var on = b.getAttribute('data-tpl-tab') === name;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    if (store && !data && !loading) load(true);
  };
  $(document).on('click', '[data-tpl-tab]', function () { showTab(this.getAttribute('data-tpl-tab')); });
  $(document).on('click', '.oj-tm-goupdate', function () { filter = 'update'; showTab('store'); if (data) render(); });

  /* ---------- الجلب ---------- */
  // يُجلب الفهرس من المتجر تلقائياً عند كل فتح لصفحة القوالب (بالخلفية حتى لو كان تبويب «المثبّتة» مفتوحاً)
  function load(force) {
    loading = true;
    if (!data) root.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري تحميل المتجر…</div>';
    api({ action: 'catalog', force: force ? 1 : 0 }).done(function (res) {
      data = res;
      if (!res.status) return renderError(res);
      render();
      syncInstalled();
    }).fail(function () { renderError({ message: 'تعذّر الاتصال بالخادم' }); })
      .always(function () { loading = false; });
  }

  // تحديث شارات «تحديث متاح» في تبويب المثبّتة وعدّاد تبويب المتجر من الفهرس الجديد
  function syncInstalled() {
    var upd = (data.themes || []).filter(function (t) { return t.state === 'update'; });
    var tab = document.querySelector('[data-tpl-tab="store"]');
    if (tab) {
      var b = tab.querySelector('.badge');
      if (upd.length) { if (!b) { b = document.createElement('span'); b.className = 'badge bg-danger ms-1'; tab.appendChild(document.createTextNode(' ')); tab.appendChild(b); } b.textContent = upd.length + ' تحديث'; }
      else if (b) b.remove();
    }
    upd.forEach(function (t) {
      var h = document.querySelector('[data-tpl-title="' + t.slug + '"]');
      if (!h) return;
      var x = h.querySelector('.oj-tm-goupdate');
      if (!x) { x = document.createElement('button'); x.type = 'button'; x.className = 'badge bg-danger border-0 oj-tm-goupdate'; h.appendChild(document.createTextNode(' ')); h.appendChild(x); }
      x.textContent = 'تحديث ' + t.version + ' متاح';
    });
  }

  function toolbar(res) {
    return '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">' +
      '<div class="text-muted small"><i class="mdi mdi-storefront-outline"></i> <span dir="ltr">' + esc(res.store_url || '') + '</span>' +
      (res.cached_at ? ' · محدَّث ' + esc(res.cached_at) : '') + '</div>' +
      '<div class="d-flex gap-2">' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-tm="settings"><i class="mdi mdi-cog-outline"></i> إعدادات المتجر</button></div></div>';
  }

  function renderError(res) {
    var noKey = res.code === 'no_key';
    root.innerHTML = toolbar(res || {}) + '<div class="card"><div class="card-body text-center py-5">' +
      '<i class="mdi ' + (noKey ? 'mdi-shield-key-outline' : 'mdi-cloud-alert-outline') + ' text-primary" style="font-size:52px"></i>' +
      '<h5 class="mt-3">' + (noKey ? 'اربط موقعك بمتجر القوالب' : 'تعذّر تحميل المتجر') + '</h5>' +
      '<p class="text-muted mx-auto" style="max-width:560px">' + esc(res.message || '') +
      (noKey ? '<br>المفتاح العام يضمن أن كل قالب تثبّته صادر فعلاً من المتجر ولم يُعدَّل. تجده بصفحة «سجل القوالب» في موقع المتجر.' : '') + '</p>' +
      '<button type="button" class="btn btn-primary" data-tm="settings"><i class="mdi mdi-cog-outline"></i> إعدادات المتجر</button>' +
      (noKey ? '' : ' <button type="button" class="btn btn-outline-secondary" data-tm="refresh"><i class="mdi mdi-refresh"></i> إعادة المحاولة</button>') +
      '</div></div>';
  }

  /* ---------- العرض ---------- */
  function compatLine(c) {
    var parts = [];
    if (c.blocking.length) return '<div class="text-danger small"><i class="mdi mdi-close-octagon-outline"></i> ' + esc(c.blocking[0]) + '</div>';
    if (c.shown.length) parts.push('<span class="text-success"><i class="mdi mdi-check-circle-outline"></i> يعرض ' + c.shown.map(function (s) { return esc(s.label) + ' (' + s.count + ')'; }).join('، ') + '</span>');
    if (c.hidden.length) parts.push('<span class="text-warning"><i class="mdi mdi-alert-outline"></i> لا يعرض ' + c.hidden.map(function (s) { return esc(s.label); }).join('، ') + '</span>');
    return '<div class="small" style="line-height:1.7">' + (parts.join('<br>') || '<span class="text-muted">لا يوجد محتوى بموقعك يتأثر بهذا القالب بعد</span>') + '</div>';
  }

  function actionBtn(t) {
    if (t.compat.blocking.length) return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>غير متوافق</button>';
    if (t.state === 'update') return '<button type="button" class="btn btn-sm btn-warning" data-tm="install" data-slug="' + esc(t.slug) + '"><i class="mdi mdi-update"></i> تحديث إلى ' + esc(t.version) + '</button>';
    if (t.state === 'installed') return t.active ? '<span class="btn btn-sm btn-success disabled">مفعّل</span>' : '<button type="button" class="btn btn-sm btn-outline-primary" data-tm="activate" data-slug="' + esc(t.slug) + '">تفعيل</button>';
    return '<button type="button" class="btn btn-sm btn-primary" data-tm="install" data-slug="' + esc(t.slug) + '"><i class="mdi mdi-download-outline"></i> تثبيت</button>';
  }

  function card(t) {
    var tags = [];
    if (t.compat.recommended) tags.push('<span class="badge bg-label-primary">مقترح لنشاطك</span>');
    if (t.featured) tags.push('<span class="badge bg-label-warning">مميّز</span>');
    if (t.state === 'installed') tags.push('<span class="badge bg-label-success">مثبّت</span>');
    if (t.state === 'update') tags.push('<span class="badge bg-label-danger">مثبّت ' + esc(t.installed_version || '') + ' · يوجد تحديث</span>');
    return '<div class="col-md-6 col-xl-4 mb-4"><div class="card h-100">' +
      '<div style="aspect-ratio:16/10;background:#f2f2f5 url(\'' + esc(t.screenshot) + '\') center top/cover no-repeat;border-bottom:1px solid rgba(0,0,0,.06)"></div>' +
      '<div class="card-body d-flex flex-column gap-2">' +
        '<div class="d-flex justify-content-between align-items-start gap-2"><h5 class="mb-0">' + esc(t.name) + '</h5><small class="text-muted" dir="ltr">v' + esc(t.version) + '</small></div>' +
        (tags.length ? '<div class="d-flex flex-wrap gap-1">' + tags.join('') + '</div>' : '') +
        '<div class="text-muted small">' + [ACT[t.activity_type] || '', (t.languages || []).map(function (l) { return LANG[l] || l; }).join(' · '), t.author].filter(Boolean).map(esc).join(' — ') + '</div>' +
        (t.description ? '<p class="mb-0 small" style="display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">' + esc(t.description) + '</p>' : '') +
        compatLine(t.compat) +
      '</div>' +
      '<div class="card-footer d-flex flex-wrap gap-2">' + actionBtn(t) +
        '<button type="button" class="btn btn-sm btn-outline-secondary" data-tm="details" data-slug="' + esc(t.slug) + '">التفاصيل</button>' +
        (t.demo_url ? '<a class="btn btn-sm btn-outline-secondary" href="' + esc(t.demo_url) + '" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new"></i> تجربة حيّة</a>' : '') +
      '</div></div></div>';
  }

  function render() {
    var list = (data.themes || []).filter(function (t) {
      if (filter === 'recommended' && !t.compat.recommended) return false;
      if (filter === 'update' && t.state !== 'update') return false;
      if (filter === 'installed' && t.state === 'install') return false;
      if (filter === 'new' && t.state !== 'install') return false;
      return !q || (t.name + ' ' + t.slug + ' ' + t.description).toLowerCase().indexOf(q) > -1;
    });
    var cnt = function (fn) { return (data.themes || []).filter(fn).length; };
    var chip = function (k, label, n) { return '<button type="button" class="btn btn-sm ' + (filter === k ? 'btn-secondary' : 'btn-outline-secondary') + '" data-tm-f="' + k + '">' + label + (n !== undefined ? ' (' + n + ')' : '') + '</button>'; };
    var html = toolbar(data) +
      '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3"><div class="d-flex flex-wrap gap-2">' +
        chip('', 'الكل', (data.themes || []).length) +
        chip('recommended', 'مقترح لنشاطك', cnt(function (t) { return t.compat.recommended; })) +
        chip('new', 'غير مثبّت', cnt(function (t) { return t.state === 'install'; })) +
        chip('installed', 'مثبّت', cnt(function (t) { return t.state !== 'install'; })) +
        chip('update', 'تحديثات', cnt(function (t) { return t.state === 'update'; })) +
      '</div><input type="search" class="form-control form-control-sm" style="max-width:240px" id="tmQ" placeholder="ابحث عن قالب…" value="' + esc(q) + '"></div>';
    if (!list.length) html += '<div class="card"><div class="card-body text-center text-muted py-5">' + ((data.themes || []).length ? 'لا توجد قوالب بهذا التصنيف' : 'لا توجد قوالب منشورة في المتجر بعد') + '</div></div>';
    else html += '<div class="row">' + list.map(card).join('') + '</div>';
    root.innerHTML = html;
    var inp = document.getElementById('tmQ');
    if (inp && q) { inp.focus(); inp.setSelectionRange(q.length, q.length); }
  }

  var find = function (slug) { return (data.themes || []).filter(function (t) { return t.slug === slug; })[0]; };

  /* ---------- الأحداث ---------- */
  $(document).on('click', '[data-tm-f]', function () { filter = this.getAttribute('data-tm-f'); render(); });
  $(document).on('input', '#tmQ', function () { q = this.value.trim().toLowerCase(); render(); });
  $(document).on('click', '[data-tm="refresh"]', function () { load(true); });

  $(document).on('click', '[data-tm="settings"]', function () {
    var d = data || {};
    Swal.fire({
      title: 'إعدادات متجر القوالب',
      html: '<div class="text-start" dir="rtl">' +
        '<label class="form-label">رابط المتجر</label><input id="tmUrl" class="form-control mb-1" dir="ltr" placeholder="' + esc(d.default_url || 'https://styles.ojuba.net/') + '" value="' + esc(d.url_setting || '') + '">' +
        '<small class="text-muted d-block mb-3">اتركه فارغاً لاستخدام المتجر الرسمي.</small>' +
        '<label class="form-label">المفتاح العام للمتجر (PEM)</label><textarea id="tmKey" class="form-control" dir="ltr" rows="6" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PUBLIC KEY-----">' + esc(d.pubkey_setting || '') + '</textarea>' +
        '<small class="text-muted d-block">' + (d.has_key && !d.custom_key ? 'المفتاح الرسمي مدمج بالسكربت — الصق مفتاحاً هنا فقط إن كنت تستخدم متجراً آخر.' : 'انسخه من صفحة «سجل القوالب» في لوحة تحكم موقع المتجر.') + '</small></div>',
      showCancelButton: true, confirmButtonText: 'حفظ', cancelButtonText: 'إلغاء', width: 620,
      preConfirm: function () {
        return api({ action: 'settings', url: document.getElementById('tmUrl').value, pubkey: document.getElementById('tmKey').value })
          .then(function (r) { if (!r.status) { Swal.showValidationMessage(r.message); return false; } return r; });
      }
    }).then(function (r) { if (r.isConfirmed) { toast('success', 'تم حفظ إعدادات المتجر'); load(true); } });
  });

  $(document).on('click', '[data-tm="details"]', function () {
    var t = find(this.getAttribute('data-slug'));
    if (!t) return;
    var c = t.compat, li = function (cls, icon, txt) { return '<li class="' + cls + '"><i class="mdi ' + icon + '"></i> ' + txt + '</li>'; }, rows = [];
    c.blocking.forEach(function (x) { rows.push(li('text-danger', 'mdi-close-octagon-outline', esc(x))); });
    c.shown.forEach(function (x) { rows.push(li('text-success', 'mdi-check-circle-outline', 'يعرض ' + esc(x.label) + ' — ' + x.count + ' عنصر من موقعك')); });
    c.hidden.forEach(function (x) { rows.push(li('text-warning', 'mdi-eye-off-outline', 'لا يعرض ' + esc(x.label) + ' (' + x.count + ' عنصر لن يظهر)')); });
    c.empty.forEach(function (x) { rows.push(li('text-muted', 'mdi-circle-outline', 'يدعم ' + esc(x.label) + ' — لا يوجد محتوى بموقعك بعد')); });
    c.warn.filter(function (w) { return w.indexOf('بعض محتواك') !== 0; }).forEach(function (x) { rows.push(li('text-warning', 'mdi-alert-outline', esc(x))); });
    Swal.fire({
      title: esc(t.name) + ' <small class="text-muted" dir="ltr">v' + esc(t.version) + '</small>',
      width: 720,
      html: '<div class="text-start" dir="rtl">' +
        (t.screenshot ? '<img src="' + esc(t.screenshot) + '" alt="" style="width:100%;border-radius:12px;border:1px solid rgba(0,0,0,.08);margin-bottom:14px">' : '') +
        (t.description ? '<p>' + esc(t.description) + '</p>' : '') +
        '<h6 class="mt-3">التوافق مع محتوى موقعك</h6><ul class="list-unstyled mb-3" style="line-height:2">' + rows.join('') + '</ul>' +
        (t.changelog ? '<h6>ما الجديد</h6><p class="small" style="white-space:pre-line">' + esc(t.changelog) + '</p>' : '') +
        '<p class="small text-muted mb-0">' + [t.author ? 'المصمم: ' + esc(t.author) : '', t.size ? 'الحجم: ' + (t.size / 1048576).toFixed(1) + ' ميجابايت' : '', t.downloads ? t.downloads + ' تثبيت' : ''].filter(Boolean).join(' · ') + '</p></div>',
      showCancelButton: true, cancelButtonText: 'إغلاق',
      showConfirmButton: !c.blocking.length && t.state !== 'installed',
      confirmButtonText: t.state === 'update' ? 'تحديث الآن' : 'تثبيت'
    }).then(function (r) { if (r.isConfirmed) install(t); });
  });

  $(document).on('click', '[data-tm="install"]', function () { var t = find(this.getAttribute('data-slug')); if (t) install(t); });
  $(document).on('click', '[data-tm="activate"]', function () { activate(this.getAttribute('data-slug')); });

  function install(t) {
    var upd = t.state === 'update';
    Swal.fire({
      title: upd ? 'تحديث «' + t.name + '» إلى ' + t.version + '؟' : 'تثبيت «' + t.name + '»؟',
      html: upd ? 'سيُستبدل القالب الحالي بالإصدار الجديد، وتُحفظ نسخة احتياطية من القديم في مجلد backups/themes. <b>أي تعديل يدوي على ملفات هذا القالب سيُستبدل.</b>'
        : 'سيُنزَّل القالب من المتجر ويُتحقق من توقيعه وبصمته وفحصه قبل نسخه. لن يتغيّر قالب موقعك الحالي حتى تفعّله.' +
          (t.compat.hidden.length ? '<div class="alert alert-warning mt-3 mb-0 small text-start">' + esc(t.compat.warn.filter(function (w) { return w.indexOf('بعض محتواك') === 0; })[0] || '') + '</div>' : ''),
      icon: upd ? 'warning' : 'question', showCancelButton: true, confirmButtonText: upd ? 'تحديث' : 'تثبيت', cancelButtonText: 'إلغاء'
    }).then(function (r) {
      if (!r.isConfirmed) return;
      Swal.fire({ title: 'جاري التنزيل والتحقق…', text: 'لا تغلق الصفحة', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
      api({ action: 'install', slug: t.slug }).done(function (res) {
        if (!res.status) return Swal.fire('تعذّر التثبيت', res.message || '', 'error');
        Swal.fire({
          icon: 'success', title: res.message,
          html: (res.warnings && res.warnings.length ? '<div class="small text-start text-muted">' + res.warnings.map(esc).join('<br>') + '</div>' : '') +
            (res.backup ? '<div class="small text-muted mt-2">نسخة القالب السابق: backups/themes/' + esc(res.backup) + '</div>' : ''),
          showDenyButton: !t.active, denyButtonText: 'تفعيل الآن', denyButtonColor: '#4a971c',
          showCancelButton: true, cancelButtonText: 'لاحقاً',
          confirmButtonText: '<i class="mdi mdi-eye-outline"></i> معاينة على محتواك'
        }).then(function (x) {
          if (x.isConfirmed) { window.open(res.preview_url, '_blank', 'noopener'); data = null; load(false); }
          else if (x.isDenied) activate(res.slug, true);
          else reload();
        });
      }).fail(function (xhr) { Swal.fire('تعذّر التثبيت', xhr.status === 405 ? 'انتهت الجلسة — حدّث الصفحة وأعد المحاولة' : 'خطأ في الخادم', 'error'); });
    });
  }

  function activate(slug, noAsk) {
    var run = function () {
      $.ajax({ type: 'POST', url: 'api/themes', dataType: 'json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ name: slug }) })
        .done(function (res) { toast(res.status ? 'success' : 'error', res.message || ''); if (res.status) reload(); });
    };
    if (noAsk) return run();
    Swal.fire({ title: 'تفعيل القالب (' + slug + ')؟', text: 'سيظهر لكل زوار موقعك فوراً. يُنصح بالمعاينة أولاً.', icon: 'question', showCancelButton: true, confirmButtonText: 'تفعيل', cancelButtonText: 'إلغاء' })
      .then(function (r) { if (r.isConfirmed) run(); });
  }

  if (location.hash === '#store' || /[?&]tab=store/.test(location.search)) showTab('store');
  if (!data && !loading) load(true);
})();
