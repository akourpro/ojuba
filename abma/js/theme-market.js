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
  var M = window.OJMarket;
  var catOf = function (t) { return t.activity_type || 'other'; };
  var catInfo = function (k) { return ((data && data.categories) || []).filter(function (c) { return c.key === k; })[0] || { label: '', icon: 'mdi-shape-outline' }; };
  var LANG = { ar: 'عربي', en: 'إنجليزي' };
  var data = null, filter = '', q = '', cat = '', sub = '', loading = false;

  var money = function (n, cur) { var s = (Math.round(n * 100) / 100).toString(); var sym = { USD: '$', EUR: '€' }[cur]; return sym ? sym + s : s + ' ' + ({ SAR: 'ر.س', AED: 'د.إ', JOD: 'د.أ' }[cur] || cur); };
  var priceFrom = function (x) { return x.prices && x.prices.options && x.prices.options.length ? money(x.prices.options[0].price, x.prices.currency) : ''; };
  var priceList = function (x) { return x.prices ? x.prices.options.map(function (o) { return esc(o.label) + ': <b>' + esc(money(o.price, x.prices.currency)) + '</b>'; }).join(' · ') : ''; };
  function licenseDialog(x, after) {
    Swal.fire({
      title: x.license ? 'ترخيص «' + esc(x.name) + '»' : 'أدخل مفتاح الترخيص',
      html: '<div class="text-start" dir="rtl">' + (x.license ? '<p>هذا الموقع مفعّل بالترخيص المنتهي بـ <b dir="ltr">' + esc(x.license) + '</b>. يمكنك استبداله بمفتاح آخر أو إزالته (يحرّر مقعد هذا الموقع لموقع آخر).</p>'
        : '<p>' + esc(x.name) + ' عنصر مدفوع: ' + priceList(x) + '</p><p class="small text-muted">بعد الشراء يصلك المفتاح على بريدك، ويظهر أيضاً في «تراخيصي» بحسابك على المتجر.</p>') +
        '<input id="mlKey" class="swal2-input" dir="ltr" style="width:100%;margin:8px 0 0;letter-spacing:1px" placeholder="OJ-XXXX-XXXX-XXXX-XXXX" autocomplete="off"></div>',
      showCancelButton: true, cancelButtonText: 'إغلاق', confirmButtonText: 'تفعيل الترخيص',
      showDenyButton: !!x.license || !!x.buy_url, denyButtonText: x.license ? 'إزالة الترخيص' : 'شراء من المتجر', denyButtonColor: x.license ? '#d33' : '#6c757d',
      preConfirm: function () { var v = (document.getElementById('mlKey').value || '').trim(); if (!v) { Swal.showValidationMessage('اكتب المفتاح'); return false; } return v; }
    }).then(function (r) {
      if (r.isDenied && !x.license) { window.open(x.buy_url, '_blank', 'noopener'); return; }
      if (!r.isConfirmed && !r.isDenied) return;
      Swal.fire({ title: 'جاري التحقق من الترخيص…', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
      api(r.isDenied ? { action: 'license', slug: x.slug, remove: 1 } : { action: 'license', slug: x.slug, key: r.value }).done(function (res) {
        if (!res.status) return Swal.fire('تعذّر التفعيل', res.message || '', 'error');
        Swal.fire({ icon: 'success', title: res.message, confirmButtonText: r.isDenied ? 'تم' : (x.state === 'installed' ? 'تم' : 'تثبيت الآن') }).then(function () {
          if (!r.isDenied && x.state !== 'installed' && after) { x.license = 'ok'; after(x); } else { data = null; load(true); }
        });
      }).fail(function () { Swal.fire('تعذّر التفعيل', 'خطأ في الخادم', 'error'); });
    });
  }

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
    return '<div class="text-muted small"><i class="mdi mdi-storefront-outline"></i> <span dir="ltr">' + esc(res.store_url || '') + '</span>' +
      (res.cached_at ? ' · محدَّث ' + esc(res.cached_at) : '') + '</div>';
  }

  function renderError(res) {
    var noKey = res.code === 'no_key';
    root.innerHTML = toolbar(res || {}) + '<div class="card"><div class="card-body text-center py-5">' +
      '<i class="mdi ' + (noKey ? 'mdi-shield-key-outline' : 'mdi-cloud-alert-outline') + ' text-primary" style="font-size:52px"></i>' +
      '<h5 class="mt-3">' + 'تعذّر تحميل المتجر' + '</h5>' +
      '<p class="text-muted mx-auto" style="max-width:560px">' + esc(res.message || '') +
      '</p>' +
      (noKey ? '' : '<button type="button" class="btn btn-outline-secondary" data-tm="refresh"><i class="mdi mdi-refresh"></i> إعادة المحاولة</button>') +
      '</div></div>';
  }

  function actionBtn(t) {
    if (t.compat.blocking.length) return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>غير متوافق</button>';
    if (t.paid && !t.license && t.state !== 'installed') return (t.buy_url ? '<a class="btn btn-sm btn-primary" href="' + esc(t.buy_url) + '" target="_blank" rel="noopener"><i class="mdi mdi-cart-outline"></i> شراء · ' + esc(priceFrom(t)) + '</a>' : '') + '<button type="button" class="btn btn-sm btn-outline-primary" data-tm="license" data-slug="' + esc(t.slug) + '"><i class="mdi mdi-key-outline"></i> لديّ ترخيص</button>';
    if (t.state === 'update') return '<button type="button" class="btn btn-sm btn-warning" data-tm="install" data-slug="' + esc(t.slug) + '"><i class="mdi mdi-update"></i> تحديث</button>';
    if (t.state === 'installed') return t.active ? '<span class="btn btn-sm btn-success disabled">مفعّل</span>' : '<button type="button" class="btn btn-sm btn-outline-primary" data-tm="activate" data-slug="' + esc(t.slug) + '">تفعيل</button>';
    return '<button type="button" class="btn btn-sm btn-primary" data-tm="install" data-slug="' + esc(t.slug) + '"><i class="mdi mdi-download-outline"></i> تثبيت</button>';
  }

  function stateBadge(t) {
    if (t.compat.blocking.length) return ['غير متوافق', 'danger', t.compat.blocking[0]];
    if (t.state === 'update') return ['تحديث ' + t.version, 'warning'];
    if (t.state === 'installed') return [t.active ? 'القالب الحالي' : 'مثبّت', 'success'];
    if (t.paid) return t.license ? ['مرخّص', 'success'] : ['من ' + priceFrom(t), 'info'];
    return null;
  }

  function card(t) {
    var c = catInfo(catOf(t));
    return '<div class="oj-mk-card">' +
      '<div class="oj-mk-shot" data-tm="details" data-slug="' + esc(t.slug) + '" style="background-image:url(\'' + esc(t.screenshot) + '\')">' + M.badge(stateBadge(t)) + '</div>' +
      '<div class="oj-mk-body">' +
        '<h5 class="oj-mk-title"><button type="button" data-tm="details" data-slug="' + esc(t.slug) + '">' + esc(t.name) + '</button></h5>' +
        '<div class="oj-mk-meta"><span><i class="mdi ' + esc(c.icon) + '"></i> ' + esc(c.label) + '</span>' +
          ((t.languages || []).length ? '<span>' + (t.languages || []).map(function (l) { return LANG[l] || l; }).map(esc).join(' · ') + '</span>' : '') +
          '<span dir="ltr">v' + esc(t.version) + '</span></div>' +
        (t.description ? '<p class="oj-mk-desc">' + esc(t.description) + '</p>' : '') +
      '</div>' +
      '<div class="oj-mk-foot">' + actionBtn(t) +
        (t.demo_url ? '<a class="btn btn-sm btn-outline-secondary" href="' + esc(t.demo_url) + '" target="_blank" rel="noopener"><i class="mdi mdi-play-box-outline"></i> معاينة</a>' : '') +
        '<button type="button" class="btn btn-sm btn-icon btn-text-secondary oj-mk-more" data-tm="details" data-slug="' + esc(t.slug) + '" title="التفاصيل" aria-label="التفاصيل"><i class="mdi mdi-information-outline"></i></button>' +
      '</div></div>';
  }

  function render() {
    var all = data.themes || [];
    var rec = all.filter(function (t) { return t.compat.recommended; });
    root.innerHTML = M.view({
      p: 'tm', items: all, cats: data.categories || [], catOf: catOf, st: { cat: cat, sub: sub, f: filter, q: q },
      noun: ['قالب', 'القوالب'],
      filters: [['', 'الكل'], ['new', 'غير مثبّت', function (t) { return t.state === 'install'; }], ['installed', 'مثبّت', function (t) { return t.state !== 'install'; }], ['update', 'تحديثات', function (t) { return t.state === 'update'; }]],
      shelves: [
        [rec.length ? 'مقترحة لنشاطك' : 'مختارة من المتجر', rec.length ? 'mdi-star-circle-outline' : 'mdi-star-outline', (rec.length ? rec : all.filter(function (t) { return t.featured; })).slice(0, 3)],
        ['الأكثر تثبيتاً', 'mdi-fire', M.top(all, 'downloads', 3)],
        ['الأحدث', 'mdi-new-box', M.top(all, 'updated', 3)]
      ],
      card: card, toolbar: toolbar(data)
    });
    var inp = document.getElementById('tmQ');
    if (inp && q) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); }
  }

  var find = function (slug) { return (data.themes || []).filter(function (t) { return t.slug === slug; })[0]; };

  $(document).on('click', '[data-tm-f]', function () { filter = this.getAttribute('data-tm-f'); render(); });
  $(document).on('click', '[data-tm-cat]', function () { cat = this.getAttribute('data-tm-cat'); sub = ''; render(); });
  $(document).on('click', '[data-tm-sub]', function () { var s2 = this.getAttribute('data-tm-sub'); sub = sub === s2 ? '' : s2; render(); });
  $(document).on('click', '[data-tm-clear]', function () { cat = ''; sub = ''; filter = ''; q = ''; render(); });
  $(document).on('input', '#tmQ', function () { q = this.value; render(); });
  $(document).on('click', '[data-tm="refresh"]', function () { load(true); });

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
        (t.paid ? '<p class="alert alert-info py-2 small">' + (t.license ? '<i class="mdi mdi-key-variant"></i> مرخّص لهذا الموقع.' : 'عنصر مدفوع — ' + priceList(t) + (t.buy_url ? ' · <a href="' + esc(t.buy_url) + '" target="_blank" rel="noopener">اشترِ من المتجر</a>' : '')) + '</p>' : '') +
        (t.screenshots && t.screenshots.length ? '<div class="d-flex gap-2 mb-3 pb-2" style="overflow-x:auto;scroll-snap-type:x mandatory">' + t.screenshots.map(function (s) {
          return '<a href="' + esc(s.url) + '" target="_blank" rel="noopener" style="flex:0 0 82%;scroll-snap-align:start;text-decoration:none"><img src="' + esc(s.url) + '" alt="' + esc(s.caption || '') + '" loading="lazy" style="width:100%;aspect-ratio:16/10;object-fit:cover;object-position:top;border-radius:10px;border:1px solid rgba(127,127,127,.25)">' +
            (s.caption ? '<span class="d-block small text-muted mt-1">' + esc(s.caption) + '</span>' : '') + '</a>';
        }).join('') + '</div>' : '') +
        (t.demo_url ? '<p class="mb-2"><a class="btn btn-sm btn-outline-primary" href="' + esc(t.demo_url) + '" target="_blank" rel="noopener"><i class="mdi mdi-play-box-outline"></i> معاينة حية على الموقع التجريبي</a></p>' : '') +
        '<h6 class="mt-3">التوافق مع محتوى موقعك</h6><ul class="list-unstyled mb-3" style="line-height:2">' + rows.join('') + '</ul>' +
        (t.changelog ? '<h6>ما الجديد</h6><p class="small" style="white-space:pre-line">' + esc(t.changelog) + '</p>' : '') +
        '<p class="small text-muted mb-0">' + [t.author ? 'المصمم: ' + esc(t.author) : '', t.size ? 'الحجم: ' + (t.size / 1048576).toFixed(1) + ' ميجابايت' : '', t.downloads ? t.downloads + ' تثبيت' : ''].filter(Boolean).join(' · ') + '</p></div>',
      showCancelButton: true, cancelButtonText: 'إغلاق',
      showConfirmButton: !c.blocking.length && t.state !== 'installed',
      confirmButtonText: t.state === 'update' ? 'تحديث الآن' : 'تثبيت'
    }).then(function (r) { if (r.isConfirmed) { if (t.paid && !t.license) licenseDialog(t, install); else install(t); } });
  });

  $(document).on('click', '[data-tm="install"]', function () { var t = find(this.getAttribute('data-slug')); if (t) install(t); });
  $(document).on('click', '[data-tm="license"]', function () { var t = find(this.getAttribute('data-slug')); if (t) licenseDialog(t, install); });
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
        if (!res.status) { if (res.code === 'license_required') return licenseDialog(t, install); return Swal.fire('تعذّر التثبيت', res.message || '', 'error'); }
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
