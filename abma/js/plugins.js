(function () {
  var $ = window.jQuery;
  var root = document.getElementById('plStore');
  if (!root || root.hasAttribute('data-ready')) return;
  root.setAttribute('data-ready', '1');

  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var api = function (payload) {
    return $.ajax({ type: 'POST', url: 'api/plugins', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload) });
  };
  var toast = function (icon, title) { if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2600 }); };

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
          if (!r.isDenied && x.state !== 'installed' && after) { x.license = 'ok'; after(x); } else { reload(curTab === 'updates' ? 'updates' : 'store'); }
        });
      }).fail(function () { Swal.fire('تعذّر التفعيل', 'خطأ في الخادم', 'error'); });
    });
  }
  var reload = function (tab) { var u = new URL('plugins' + (tab ? '?tab=' + tab : '') + (tab ? '&' : '?') + 'r=' + Date.now(), location.href).href; if (window.OJ && OJ.go) OJ.go(u); else location.href = u; };
  var fail = function (xhr) { Swal.fire('خطأ', xhr && xhr.status === 405 ? 'انتهت الجلسة — حدّث الصفحة وأعد المحاولة' : 'تعذّر تنفيذ الطلب', 'error'); };
  var data = null, filter = '', q = '', loading = false;

  var curTab = 'installed';
  var showTab = function (name) {
    curTab = name;
    var store = name === 'store', upd = name === 'updates';
    document.getElementById('plStoreWrap').hidden = !store;
    document.getElementById('plUpdatesWrap').hidden = !upd;
    document.getElementById('plInstalled').hidden = store || upd;
    [].forEach.call(document.querySelectorAll('.nav-link[data-pl-tab]'), function (b) {
      var on = b.getAttribute('data-pl-tab') === name;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    if ((store || upd) && !data && !loading) load(store);
    if (upd && data) renderUpdates();
  };
  $(document).on('click', '[data-pl-tab]', function () { showTab(this.getAttribute('data-pl-tab')); if (data) render(); });

  $(document).on('click', '[data-pl="activate"], [data-pl="deactivate"]', function () {
    var act = this.getAttribute('data-pl'), slug = this.getAttribute('data-slug'), btn = this;
    btn.disabled = true;
    api({ action: act, slug: slug }).done(function (res) {
      if (res.status) { toast('success', res.message); reload(); }
      else { btn.disabled = false; Swal.fire('تعذّر التنفيذ', res.message || '', 'error'); }
    }).fail(function (x) { btn.disabled = false; fail(x); });
  });

  $(document).on('click', '[data-pl="delete"]', function () {
    var slug = this.getAttribute('data-slug'), name = this.getAttribute('data-name');
    Swal.fire({ title: 'حذف «' + name + '»؟', html: 'ستُحذف ملفات الإضافة وإعداداتها نهائياً. البيانات التي أنشأتها في قاعدة البيانات تُحذف فقط إن كانت الإضافة توفّر ذلك.', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
      .then(function (r) {
        if (!r.isConfirmed) return;
        api({ action: 'delete', slug: slug }).done(function (res) {
          if (res.status) { toast('success', res.message); reload(); } else Swal.fire('تعذّر الحذف', res.message || '', 'error');
        }).fail(fail);
      });
  });

  $(document).on('submit', '#plUpload', function (e) {
    e.preventDefault();
    var form = this, fd = new FormData(form);
    fd.append('action', 'upload');
    Swal.fire({
      title: 'تثبيت إضافة من ملف؟',
      html: 'الإضافة كود PHP يعمل على موقعك بكامل الصلاحيات. <b>ثبّت فقط إضافة من مصدر تثق به.</b> لن تعمل حتى تفعّلها.',
      icon: 'warning', showCancelButton: true, confirmButtonText: 'رفع وتثبيت', cancelButtonText: 'إلغاء'
    }).then(function (r) {
      if (!r.isConfirmed) return;
      Swal.fire({ title: 'جاري الرفع والفحص…', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
      $.ajax({ type: 'POST', url: 'api/plugins', data: fd, processData: false, contentType: false, dataType: 'json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') } })
        .done(function (res) {
          if (!res.status) return Swal.fire('تعذّر التثبيت', res.message || '', 'error');
          Swal.fire({ icon: 'success', title: res.message, html: (res.warnings || []).map(esc).join('<br>') || '',
            showDenyButton: !res.active, denyButtonText: 'تفعيل الآن', denyButtonColor: '#4a971c', confirmButtonText: 'تم' })
            .then(function (x) {
              if (x.isDenied) api({ action: 'activate', slug: res.slug }).done(function (a) { toast(a.status ? 'success' : 'error', a.message || ''); reload(); });
              else reload();
            });
        }).fail(fail);
    });
  });

  function load(force) {
    loading = true;
    if (!data) root.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري تحميل المتجر…</div>';
    api({ action: 'catalog', force: force ? 1 : 0 }).done(function (res) {
      data = res;
      if (!res.status) { renderUpdates(); return renderError(res); }
      render();
      renderUpdates();
    }).fail(function () { data = null; renderError({ message: 'تعذّر الاتصال بالخادم' }); upRoot.innerHTML = '<div class="card"><div class="card-body text-center text-muted py-5">تعذّر الاتصال بالمتجر. <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-plu="check">إعادة المحاولة</button></div></div>'; })
      .always(function () { loading = false; });
  }

  function toolbar(res) {
    return '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">' +
      '<div class="text-muted small"><i class="mdi mdi-storefront-outline"></i> <span dir="ltr">' + esc(res.store_url || '') + '</span>' +
      (res.cached_at ? ' · محدَّث ' + esc(res.cached_at) : '') + '</div>' + '</div>';
  }

  function renderError(res) {
    var noKey = res.code === 'no_key';
    root.innerHTML = toolbar(res || {}) + '<div class="card"><div class="card-body text-center py-5">' +
      '<i class="mdi ' + (noKey ? 'mdi-shield-key-outline' : 'mdi-cloud-alert-outline') + ' text-primary" style="font-size:52px"></i>' +
      '<h5 class="mt-3">' + 'تعذّر تحميل المتجر' + '</h5>' +
      '<p class="text-muted mx-auto" style="max-width:560px">' + esc(res.message || '') +
      '</p>' +
      (noKey ? '' : '<button type="button" class="btn btn-outline-secondary" data-plm="refresh"><i class="mdi mdi-refresh"></i> إعادة المحاولة</button>') +
      '</div></div>';
  }

  function actionBtn(p) {
    if (p.blocking) return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>غير متوافقة</button>';
    if (p.paid && !p.license && p.state !== 'installed') return (p.buy_url ? '<a class="btn btn-sm btn-primary" href="' + esc(p.buy_url) + '" target="_blank" rel="noopener"><i class="mdi mdi-cart-outline"></i> شراء · ' + esc(priceFrom(p)) + '</a>' : '') + '<button type="button" class="btn btn-sm btn-outline-primary" data-plm="license" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-key-outline"></i> لديّ ترخيص</button>';
    if (p.state === 'update') return '<button type="button" class="btn btn-sm btn-warning" data-plm="install" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-update"></i> تحديث إلى ' + esc(p.version) + '</button>';
    if (p.state === 'installed') return p.active ? '<span class="btn btn-sm btn-success disabled">مفعّلة</span>' : '<button type="button" class="btn btn-sm btn-outline-primary" data-pl="activate" data-slug="' + esc(p.slug) + '">تفعيل</button>';
    return '<button type="button" class="btn btn-sm btn-primary" data-plm="install" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-download-outline"></i> تثبيت</button>';
  }

  function card(p) {
    var tags = [];
    if (p.featured) tags.push('<span class="badge bg-label-warning">مميّزة</span>');
    if (p.paid) tags.push(p.license ? '<span class="badge bg-label-success"><i class="mdi mdi-key-variant"></i> مرخّصة</span>' : '<span class="badge bg-label-info">مدفوعة · من ' + esc(priceFrom(p)) + '</span>');
    else tags.push('<span class="badge bg-label-secondary">مجانية</span>');
    if (p.category_label) tags.push('<span class="badge bg-label-primary">' + esc(p.category_label) + '</span>');
    if (p.state === 'installed') tags.push('<span class="badge bg-label-success">مثبّتة</span>');
    if (p.state === 'update') tags.push('<span class="badge bg-label-danger">مثبّتة ' + esc(p.installed_version) + ' · يوجد تحديث</span>');
    var icon = p.icon ? '<img src="' + esc(p.icon) + '" alt="" style="width:52px;height:52px;border-radius:14px;object-fit:cover;flex:none">'
      : '<span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-label-primary" style="width:52px;height:52px;font-size:26px;flex:none"><i class="mdi mdi-puzzle-outline"></i></span>';
    return '<div class="col-md-6 col-xl-4 mb-4"><div class="card h-100"><div class="card-body d-flex flex-column gap-2">' +
      '<div class="d-flex gap-3 align-items-start">' + icon + '<div class="flex-grow-1"><div class="d-flex justify-content-between gap-2"><h5 class="mb-0">' + esc(p.name) + '</h5><small class="text-muted" dir="ltr">v' + esc(p.version) + '</small></div>' +
      '<div class="small text-muted">' + esc(p.author || '') + '</div></div></div>' +
      (tags.length ? '<div class="d-flex flex-wrap gap-1">' + tags.join('') + '</div>' : '') +
      (p.description ? '<p class="mb-0 small" style="display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">' + esc(p.description) + '</p>' : '') +
      (p.blocking ? '<div class="text-danger small"><i class="mdi mdi-close-octagon-outline"></i> ' + esc(p.blocking) + '</div>' : '') +
      '</div><div class="card-footer d-flex flex-wrap gap-2">' + actionBtn(p) +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-plm="details" data-slug="' + esc(p.slug) + '">التفاصيل</button>' +
      (p.homepage ? '<a class="btn btn-sm btn-outline-secondary" href="' + esc(p.homepage) + '" target="_blank" rel="noopener"><i class="mdi mdi-open-in-new"></i> الصفحة</a>' : '') +
      (p.paid && (p.license || p.state === 'installed') ? '<button type="button" class="btn btn-sm btn-text-secondary" data-plm="license" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-key-outline"></i> الترخيص</button>' : '') +
      '</div></div></div>';
  }

  function render() {
    var all = data.plugins || [];
    var list = all.filter(function (p) {
      if (filter === 'update' && p.state !== 'update') return false;
      if (filter === 'installed' && p.state === 'install') return false;
      if (filter === 'new' && p.state !== 'install') return false;
      return !q || (p.name + ' ' + p.slug + ' ' + p.description + ' ' + p.category_label).toLowerCase().indexOf(q) > -1;
    });
    var cnt = function (fn) { return all.filter(fn).length; };
    var chip = function (k, label, n) { return '<button type="button" class="btn btn-sm ' + (filter === k ? 'btn-secondary' : 'btn-outline-secondary') + '" data-plm-f="' + k + '">' + label + ' (' + n + ')</button>'; };
    var html = toolbar(data) +
      '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3"><div class="d-flex flex-wrap gap-2">' +
      chip('', 'الكل', all.length) + chip('new', 'غير مثبّتة', cnt(function (p) { return p.state === 'install'; })) +
      chip('installed', 'مثبّتة', cnt(function (p) { return p.state !== 'install'; })) + chip('update', 'تحديثات', cnt(function (p) { return p.state === 'update'; })) +
      '</div><input type="search" class="form-control form-control-sm" style="max-width:240px" id="plQ" placeholder="ابحث عن إضافة…" value="' + esc(q) + '"></div>';
    html += list.length ? '<div class="row">' + list.map(card).join('') + '</div>'
      : '<div class="card"><div class="card-body text-center text-muted py-5">' + (all.length ? 'لا توجد إضافات بهذا التصنيف' : 'لا توجد إضافات منشورة في المتجر بعد') + '</div></div>';
    root.innerHTML = html;
    var inp = document.getElementById('plQ');
    if (inp && q) { inp.focus(); inp.setSelectionRange(q.length, q.length); }
  }

  var upRoot = document.getElementById('plUpdates');
  function updList() { return ((data && data.plugins) || []).filter(function (p) { return p.state === 'update'; }); }
  function renderUpdates() {
    if (!upRoot || !data) return;
    var badge = document.getElementById('plUpdCount');
    if (!data.status) {
      upRoot.innerHTML = '<div class="card"><div class="card-body text-center text-muted py-5">' + esc(data.message || 'تعذّر الاتصال بالمتجر') + ' <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-plu="check">إعادة المحاولة</button></div></div>';
      return;
    }
    var list = updList();
    if (badge) { badge.textContent = list.length; badge.hidden = !list.length; }
    var ready = list.filter(function (p) { return !p.blocking && !(p.paid && !p.license); });
    var head = '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">' +
      '<div class="text-muted small"><i class="mdi mdi-clock-outline"></i> آخر تحقق: ' + esc(data.cached_at || '—') + '</div>' +
      '<div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-plu="check"><i class="mdi mdi-refresh"></i> تحقق الآن</button>' +
      (ready.length > 1 ? '<button type="button" class="btn btn-sm btn-primary" data-plu="all"><i class="mdi mdi-update"></i> تحديث الكل (' + ready.length + ')</button>' : '') + '</div></div>';
    if (!list.length) {
      upRoot.innerHTML = head + '<div class="card"><div class="card-body text-center py-5"><i class="mdi mdi-check-circle-outline text-success" style="font-size:52px"></i><h5 class="mt-3 mb-1">كل إضافاتك محدّثة</h5><p class="text-muted mb-0">ستظهر هنا أي إضافة مثبّتة يصدر لها إصدار أحدث في المتجر.</p></div></div>';
      return;
    }
    upRoot.innerHTML = head + '<div class="card"><div class="list-group list-group-flush">' + list.map(function (p) {
      var icon = p.icon ? '<img src="' + esc(p.icon) + '" alt="" style="width:44px;height:44px;border-radius:12px;object-fit:cover;flex:none">'
        : '<span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-label-primary" style="width:44px;height:44px;font-size:22px;flex:none"><i class="mdi mdi-puzzle-outline"></i></span>';
      var log = (p.changelog || '').split('\n').filter(Boolean)[0] || '';
      var btn = p.blocking ? '<span class="badge bg-label-danger">' + esc(p.blocking) + '</span>'
        : (p.paid && !p.license ? '<button type="button" class="btn btn-sm btn-outline-primary" data-plm="license" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-key-outline"></i> أدخل الترخيص للتحديث</button>'
        : '<button type="button" class="btn btn-sm btn-warning" data-plu="one" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-update"></i> تحديث</button>');
      return '<div class="list-group-item py-3" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center" data-plu-row="' + esc(p.slug) + '">' + icon +
        '<div style="flex:1 1 260px;min-width:0"><div class="fw-semibold">' + esc(p.name) + '</div>' +
        '<div class="small"><span class="text-muted" dir="ltr">v' + esc(p.installed_version) + '</span> <i class="mdi mdi-arrow-left"></i> <b dir="ltr">v' + esc(p.version) + '</b>' + (p.active ? ' · <span class="text-success">مفعّلة</span>' : '') + '</div>' +
        (log ? '<div class="small text-muted mt-1" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">' + esc(log) + '</div>' : '') + '</div>' +
        '<div class="d-flex gap-2">' + btn + '<button type="button" class="btn btn-sm btn-outline-secondary" data-plm="details" data-slug="' + esc(p.slug) + '">ما الجديد</button></div></div>';
    }).join('') + '</div></div><p class="small text-muted mt-3 mb-0"><i class="mdi mdi-shield-check-outline"></i> قبل كل تحديث تُحفظ نسخة من الإصدار الحالي في <code>backups/plugins</code>، وتبقى الإضافة على حالتها (مفعّلة أو معطّلة) وتحتفظ بإعداداتها.</p>';
  }
  function runUpdate(slug) {
    var row = upRoot.querySelector('[data-plu-row="' + slug + '"]'), b = row && row.querySelector('[data-plu="one"]');
    if (b) { b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> جاري التحديث…'; }
    return api({ action: 'install', slug: slug }).then(function (res) {
      if (row) row.querySelector('.d-flex.gap-2').innerHTML = res.status ? '<span class="badge bg-label-success"><i class="mdi mdi-check"></i> تم التحديث</span>' : '<span class="badge bg-label-danger">' + esc(res.message || 'تعذّر التحديث') + '</span>';
      return res;
    }, function () { if (row) row.querySelector('.d-flex.gap-2').innerHTML = '<span class="badge bg-label-danger">خطأ في الخادم</span>'; return { status: false }; });
  }
  $(document).on('click', '[data-plu="check"]', function () { upRoot.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> جاري التحقق من التحديثات…</div>'; load(true); });
  $(document).on('click', '[data-plu="one"]', function () {
    var slug = this.getAttribute('data-slug');
    runUpdate(slug).then(function (res) { if (res && res.status) { toast('success', res.message); setTimeout(function () { reload('updates'); }, 900); } });
  });
  $(document).on('click', '[data-plu="all"]', function () {
    var ready = updList().filter(function (p) { return !p.blocking && !(p.paid && !p.license); });
    Swal.fire({ title: 'تحديث ' + ready.length + ' إضافات؟', html: 'تُحدَّث واحدة تلو الأخرى، مع نسخة احتياطية لكل منها قبل الاستبدال.', icon: 'question', showCancelButton: true, confirmButtonText: 'تحديث الكل', cancelButtonText: 'إلغاء' })
      .then(function (r) {
        if (!r.isConfirmed) return;
        var btn = upRoot.querySelector('[data-plu="all"]'); if (btn) btn.disabled = true;
        var ok = 0, chain = Promise.resolve();
        ready.forEach(function (p) { chain = chain.then(function () { return runUpdate(p.slug).then(function (res) { if (res && res.status) ok++; }); }); });
        chain.then(function () {
          Swal.fire({ icon: ok === ready.length ? 'success' : 'warning', title: 'تم تحديث ' + ok + ' من ' + ready.length, confirmButtonText: 'تم' }).then(function () { reload('updates'); });
        });
      });
  });

  var find = function (slug) { return (data.plugins || []).filter(function (p) { return p.slug === slug; })[0]; };

  $(document).on('click', '[data-plm-f]', function () { filter = this.getAttribute('data-plm-f'); render(); });
  $(document).on('input', '#plQ', function () { q = this.value.trim().toLowerCase(); render(); });
  $(document).on('click', '[data-plm="refresh"]', function () { load(true); });

  $(document).on('click', '[data-plm="details"]', function () {
    var p = find(this.getAttribute('data-slug'));
    if (!p) return;
    Swal.fire({
      title: esc(p.name) + ' <small class="text-muted" dir="ltr">v' + esc(p.version) + '</small>', width: 680,
      html: '<div class="text-start" dir="rtl">' + (p.description ? '<p>' + esc(p.description) + '</p>' : '') +
        (p.blocking ? '<div class="alert alert-danger small">' + esc(p.blocking) + '</div>' : '') +
        (p.screenshots && p.screenshots.length ? '<div class="d-flex gap-2 mb-3 pb-2" style="overflow-x:auto;scroll-snap-type:x mandatory">' + p.screenshots.map(function (s) {
          return '<a href="' + esc(s.url) + '" target="_blank" rel="noopener" style="flex:0 0 82%;scroll-snap-align:start;text-decoration:none"><img src="' + esc(s.url) + '" alt="' + esc(s.caption || '') + '" loading="lazy" style="width:100%;aspect-ratio:16/10;object-fit:cover;border-radius:10px;border:1px solid rgba(127,127,127,.25)">' +
            (s.caption ? '<span class="d-block small text-muted mt-1">' + esc(s.caption) + '</span>' : '') + '</a>';
        }).join('') + '</div>' : '') +
        (p.changelog ? '<h6>ما الجديد</h6><p class="small" style="white-space:pre-line">' + esc(p.changelog) + '</p>' : '') +
        '<p class="small text-muted mb-0">' + [p.author ? 'المطوّر: ' + esc(p.author) : '', p.category_label ? esc(p.category_label) : '', p.size ? 'الحجم: ' + (p.size / 1048576).toFixed(2) + ' ميجابايت' : '', p.downloads ? p.downloads + ' تثبيت' : ''].filter(Boolean).join(' · ') + '</p></div>',
      showCancelButton: true, cancelButtonText: 'إغلاق',
      showConfirmButton: !p.blocking && p.state !== 'installed', confirmButtonText: p.state === 'update' ? 'تحديث الآن' : 'تثبيت'
    }).then(function (r) { if (r.isConfirmed) install(p); });
  });

  $(document).on('click', '[data-plm="install"]', function () { var p = find(this.getAttribute('data-slug')); if (p) install(p); });
  $(document).on('click', '[data-plm="license"]', function () { var p = find(this.getAttribute('data-slug')); if (p) licenseDialog(p, install); });

  function install(p) {
    var upd = p.state === 'update';
    Swal.fire({
      title: upd ? 'تحديث «' + p.name + '» إلى ' + p.version + '؟' : 'تثبيت «' + p.name + '»؟',
      html: upd ? 'تُحفظ نسخة احتياطية من الإصدار الحالي في backups/plugins، وتبقى الإضافة على حالتها.' : 'تُنزَّل الإضافة ويُتحقق من توقيع المتجر وبصمة الملف قبل تثبيتها. لن تعمل حتى تفعّلها.',
      icon: 'question', showCancelButton: true, confirmButtonText: upd ? 'تحديث' : 'تثبيت', cancelButtonText: 'إلغاء'
    }).then(function (r) {
      if (!r.isConfirmed) return;
      Swal.fire({ title: 'جاري التنزيل والتحقق…', allowOutsideClick: false, didOpen: function () { Swal.showLoading(); } });
      api({ action: 'install', slug: p.slug }).done(function (res) {
        if (!res.status) { if (res.code === 'license_required') return licenseDialog(p, install); return Swal.fire('تعذّر التثبيت', res.message || '', 'error'); }
        Swal.fire({ icon: 'success', title: res.message, html: (res.warnings || []).map(esc).join('<br>') || '',
          showDenyButton: !res.active, denyButtonText: 'تفعيل الآن', denyButtonColor: '#4a971c', confirmButtonText: 'تم' })
          .then(function (x) {
            if (x.isDenied) api({ action: 'activate', slug: res.slug }).done(function (a) { toast(a.status ? 'success' : 'error', a.message || ''); reload(curTab === 'updates' ? 'updates' : 'store'); });
            else reload(curTab === 'updates' ? 'updates' : 'store');
          });
      }).fail(fail);
    });
  }

  var t = (/[?&]tab=(store|updates)/.exec(location.search) || [])[1] || ({ '#store': 'store', '#updates': 'updates' })[location.hash];
  if (t) showTab(t);
})();
