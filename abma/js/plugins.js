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
  var reload = function (tab) { var u = new URL('plugins' + (tab ? '?tab=' + tab : '') + (tab ? '&' : '?') + 'r=' + Date.now(), location.href).href; if (window.OJ && OJ.go) OJ.go(u); else location.href = u; };
  var fail = function (xhr) { Swal.fire('خطأ', xhr && xhr.status === 405 ? 'انتهت الجلسة — حدّث الصفحة وأعد المحاولة' : 'تعذّر تنفيذ الطلب', 'error'); };
  var data = null, filter = '', q = '', loading = false;

  var showTab = function (name) {
    var store = name === 'store';
    document.getElementById('plStoreWrap').hidden = !store;
    document.getElementById('plInstalled').hidden = store;
    [].forEach.call(document.querySelectorAll('.nav-link[data-pl-tab]'), function (b) {
      var on = b.getAttribute('data-pl-tab') === name;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    if (store && !data && !loading) load(true);
  };
  $(document).on('click', '[data-pl-tab]', function () { if (this.classList.contains('badge')) filter = 'update'; showTab(this.getAttribute('data-pl-tab')); if (data) render(); });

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
      if (!res.status) return renderError(res);
      render();
    }).fail(function () { renderError({ message: 'تعذّر الاتصال بالخادم' }); })
      .always(function () { loading = false; });
  }

  function toolbar(res) {
    return '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">' +
      '<div class="text-muted small"><i class="mdi mdi-storefront-outline"></i> <span dir="ltr">' + esc(res.store_url || '') + '</span>' +
      (res.cached_at ? ' · محدَّث ' + esc(res.cached_at) : '') + '</div>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-plm="settings"><i class="mdi mdi-cog-outline"></i> إعدادات المتجر</button></div>';
  }

  function renderError(res) {
    var noKey = res.code === 'no_key';
    root.innerHTML = toolbar(res || {}) + '<div class="card"><div class="card-body text-center py-5">' +
      '<i class="mdi ' + (noKey ? 'mdi-shield-key-outline' : 'mdi-cloud-alert-outline') + ' text-primary" style="font-size:52px"></i>' +
      '<h5 class="mt-3">' + (noKey ? 'اربط موقعك بمتجر الإضافات' : 'تعذّر تحميل المتجر') + '</h5>' +
      '<p class="text-muted mx-auto" style="max-width:560px">' + esc(res.message || '') +
      (noKey ? '<br>المفتاح العام يضمن أن كل إضافة تثبّتها صادرة فعلاً من المتجر ولم تُعدَّل. تجده بصفحة «سجل الإضافات» في موقع المتجر.' : '') + '</p>' +
      '<button type="button" class="btn btn-primary" data-plm="settings"><i class="mdi mdi-cog-outline"></i> إعدادات المتجر</button>' +
      (noKey ? '' : ' <button type="button" class="btn btn-outline-secondary" data-plm="refresh"><i class="mdi mdi-refresh"></i> إعادة المحاولة</button>') +
      '</div></div>';
  }

  function actionBtn(p) {
    if (p.blocking) return '<button type="button" class="btn btn-sm btn-outline-secondary" disabled>غير متوافقة</button>';
    if (p.state === 'update') return '<button type="button" class="btn btn-sm btn-warning" data-plm="install" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-update"></i> تحديث إلى ' + esc(p.version) + '</button>';
    if (p.state === 'installed') return p.active ? '<span class="btn btn-sm btn-success disabled">مفعّلة</span>' : '<button type="button" class="btn btn-sm btn-outline-primary" data-pl="activate" data-slug="' + esc(p.slug) + '">تفعيل</button>';
    return '<button type="button" class="btn btn-sm btn-primary" data-plm="install" data-slug="' + esc(p.slug) + '"><i class="mdi mdi-download-outline"></i> تثبيت</button>';
  }

  function card(p) {
    var tags = [];
    if (p.featured) tags.push('<span class="badge bg-label-warning">مميّزة</span>');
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

  var find = function (slug) { return (data.plugins || []).filter(function (p) { return p.slug === slug; })[0]; };

  $(document).on('click', '[data-plm-f]', function () { filter = this.getAttribute('data-plm-f'); render(); });
  $(document).on('input', '#plQ', function () { q = this.value.trim().toLowerCase(); render(); });
  $(document).on('click', '[data-plm="refresh"]', function () { load(true); });

  $(document).on('click', '[data-plm="settings"]', function () {
    var d = data || {};
    Swal.fire({
      title: 'إعدادات متجر الإضافات',
      html: '<div class="text-start" dir="rtl">' +
        '<label class="form-label">رابط المتجر</label><input id="plUrl" class="form-control mb-1" dir="ltr" placeholder="' + esc(d.default_url || 'https://plugins.ojuba.net/') + '" value="' + esc(d.url_setting || '') + '">' +
        '<small class="text-muted d-block mb-3">اتركه فارغاً لاستخدام المتجر الرسمي.</small>' +
        '<label class="form-label">المفتاح العام للمتجر (PEM)</label><textarea id="plKey" class="form-control" dir="ltr" rows="6" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PUBLIC KEY-----">' + esc(d.pubkey_setting || '') + '</textarea>' +
        '<small class="text-muted d-block">' + (d.has_key && !d.custom_key ? 'المفتاح الرسمي مدمج بالسكربت — الصق مفتاحاً هنا فقط إن كنت تستخدم متجراً آخر.' : 'انسخه من صفحة «سجل الإضافات» في لوحة تحكم موقع المتجر.') + '</small></div>',
      showCancelButton: true, confirmButtonText: 'حفظ', cancelButtonText: 'إلغاء', width: 620,
      preConfirm: function () {
        return api({ action: 'settings', url: document.getElementById('plUrl').value, pubkey: document.getElementById('plKey').value })
          .then(function (r) { if (!r.status) { Swal.showValidationMessage(r.message); return false; } return r; });
      }
    }).then(function (r) { if (r.isConfirmed) { toast('success', 'تم حفظ إعدادات المتجر'); data = null; load(true); } });
  });

  $(document).on('click', '[data-plm="details"]', function () {
    var p = find(this.getAttribute('data-slug'));
    if (!p) return;
    Swal.fire({
      title: esc(p.name) + ' <small class="text-muted" dir="ltr">v' + esc(p.version) + '</small>', width: 680,
      html: '<div class="text-start" dir="rtl">' + (p.description ? '<p>' + esc(p.description) + '</p>' : '') +
        (p.blocking ? '<div class="alert alert-danger small">' + esc(p.blocking) + '</div>' : '') +
        (p.changelog ? '<h6>ما الجديد</h6><p class="small" style="white-space:pre-line">' + esc(p.changelog) + '</p>' : '') +
        '<p class="small text-muted mb-0">' + [p.author ? 'المطوّر: ' + esc(p.author) : '', p.category_label ? esc(p.category_label) : '', p.size ? 'الحجم: ' + (p.size / 1048576).toFixed(2) + ' ميجابايت' : '', p.downloads ? p.downloads + ' تثبيت' : ''].filter(Boolean).join(' · ') + '</p></div>',
      showCancelButton: true, cancelButtonText: 'إغلاق',
      showConfirmButton: !p.blocking && p.state !== 'installed', confirmButtonText: p.state === 'update' ? 'تحديث الآن' : 'تثبيت'
    }).then(function (r) { if (r.isConfirmed) install(p); });
  });

  $(document).on('click', '[data-plm="install"]', function () { var p = find(this.getAttribute('data-slug')); if (p) install(p); });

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
        if (!res.status) return Swal.fire('تعذّر التثبيت', res.message || '', 'error');
        Swal.fire({ icon: 'success', title: res.message, html: (res.warnings || []).map(esc).join('<br>') || '',
          showDenyButton: !res.active, denyButtonText: 'تفعيل الآن', denyButtonColor: '#4a971c', confirmButtonText: 'تم' })
          .then(function (x) {
            if (x.isDenied) api({ action: 'activate', slug: res.slug }).done(function (a) { toast(a.status ? 'success' : 'error', a.message || ''); reload('store'); });
            else reload('store');
          });
      }).fail(fail);
    });
  }

  if (/[?&]tab=store/.test(location.search) || location.hash === '#store') showTab('store');
})();
