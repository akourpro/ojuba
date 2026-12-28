(function () {
  var root = document.getElementById('ojCz');
  if (!root || !window.OJCZ) return;
  var spec = window.OJCZ.spec || {};
  var darkSel = window.OJCZ.dark || '';
  var slug = root.getAttribute('data-theme');
  var frame = document.getElementById('czFrame');
  var form = document.getElementById('czForm');
  var darkOn = false;

  function inputs() { return root.querySelectorAll('.cz-in'); }
  function values() {
    var v = {};
    inputs().forEach(function (el) { v[el.getAttribute('data-key')] = el.value; });
    return v;
  }
  function isDefault(el) { return (el.getAttribute('data-default') || '') === el.value; }

  function buildCss(v) {
    var light = [], global = [], dark = [], fonts = {};
    Object.keys(spec).forEach(function (key) {
      var c = spec[key];
      var el = root.querySelector('.cz-in[data-key="' + key + '"]');
      var elD = root.querySelector('.cz-in[data-key="' + key + '__dark"]');
      if (c.type === 'color') {
        if (el && !isDefault(el)) c.vars.forEach(function (n) { light.push(n + ':' + el.value); });
        if (elD && darkSel && !isDefault(elD)) c.vars.forEach(function (n) { dark.push(n + ':' + elD.value); });
      } else if (c.type === 'derived' && c.from) {
        var src = root.querySelector('.cz-in[data-key="' + c.from + '"]');
        var srcD = root.querySelector('.cz-in[data-key="' + c.from + '__dark"]');
        var mix = Math.max(1, Math.min(100, parseInt(c.mix || 14, 10)));
        var base = c.transparent || !c.base ? 'transparent' : c.base;
        if (src && !isDefault(src)) c.vars.forEach(function (n) { light.push(n + ':color-mix(in srgb,' + src.value + ' ' + mix + '%,' + base + ')'); });
        if (srcD && darkSel && !isDefault(srcD)) c.vars.forEach(function (n) { dark.push(n + ':color-mix(in srgb,' + srcD.value + ' ' + mix + '%,' + base + ')'); });
      } else if (c.type === 'font' && el && !isDefault(el)) {
        var opt = el.options[el.selectedIndex];
        var fb = (opt && opt.getAttribute('data-fallback')) || 'sans-serif';
        if (opt && opt.getAttribute('data-weights')) fonts[el.value] = opt.getAttribute('data-weights');
        c.vars.forEach(function (n) { global.push(n + ':"' + el.value + '",' + fb); });
      } else if (c.type === 'range' && el && !isDefault(el)) {
        c.vars.forEach(function (n) { global.push(n + ':' + el.value + (el.getAttribute('data-unit') || 'px')); });
      }
    });
    var css = '';
    if (light.length) css += ':root{' + light.join(';') + '}';
    if (global.length) css += ':root,html[lang]{' + global.join(';') + '}';
    if (dark.length) css += darkSel + '{' + dark.join(';') + '}';
    if (v.custom_css) css += '\n' + v.custom_css.replace(/<\/style/gi, '');
    return { css: css, fonts: fonts };
  }

  function applyDark(doc) {
    if (!darkSel || !doc) return;
    var html = doc.documentElement;
    var m;
    if ((m = darkSel.match(/^html\.([\w-]+)$/))) html.classList.toggle(m[1], darkOn);
    else if ((m = darkSel.match(/^(?:html)?\[([\w-]+)=["']?([\w-]+)["']?\]$/))) {
      if (darkOn) html.setAttribute(m[1], m[2]); else html.setAttribute(m[1], 'light');
    } else if ((m = darkSel.match(/^body\.([\w-]+)$/))) doc.body.classList.toggle(m[1], darkOn);
  }

  function apply() {
    if (!frame) return;
    var doc;
    try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc || !doc.head) return;
    var b = buildCss(values());
    var st = doc.getElementById('ojCustomize');
    if (!st) { st = doc.createElement('style'); st.id = 'ojCustomize'; }
    doc.head.appendChild(st);
    st.textContent = b.css;
    var fam = Object.keys(b.fonts).map(function (f) { return 'family=' + f.replace(/ /g, '+') + ':wght@' + b.fonts[f]; });
    var link = doc.getElementById('ojCustomizeFonts');
    if (fam.length) {
      var href = 'https://fonts.googleapis.com/css2?' + fam.join('&') + '&display=swap';
      if (!link) { link = doc.createElement('link'); link.rel = 'stylesheet'; link.id = 'ojCustomizeFonts'; doc.head.insertBefore(link, st); }
      if (link.getAttribute('href') !== href) link.setAttribute('href', href);
    }
    applyDark(doc);
  }

  var device = 1280;
  function fit() {
    if (!frame) return;
    var wrap = frame.parentNode;
    var avail = wrap.clientWidth;
    var h = Math.max(520, window.innerHeight - 210);
    var scale = Math.min(1, avail / device);
    frame.style.width = device + 'px';
    frame.style.height = (h / scale) + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    frame.style.transformOrigin = 'top right';
    frame.style.right = Math.max(0, (avail - device * scale) / 2) + 'px';
    wrap.style.height = h + 'px';
  }
  window.addEventListener('resize', fit);
  setTimeout(fit, 0);

  if (frame) {
    frame.addEventListener('load', function () {
      apply();
      try { frame.contentWindow.addEventListener('ojuba:page', function () { setTimeout(apply, 30); }); } catch (e) {}
    });
  }

  root.addEventListener('input', function (e) {
    var el = e.target.closest('.cz-in');
    if (!el) return;
    var row = el.closest('.cz-row');
    if (row && el.type === 'color') { var hx = row.querySelector('.cz-hex'); if (hx && !/__dark$/.test(el.getAttribute('data-key'))) hx.textContent = el.value; }
    if (el.type === 'range') { var out = el.closest('.mb-3').querySelector('.cz-out'); if (out) out.textContent = el.value + (el.getAttribute('data-unit') || ''); }
    apply();
  });
  root.addEventListener('change', function (e) { if (e.target.closest('.cz-in')) apply(); });

  root.addEventListener('click', function (e) {
    var r = e.target.closest('.cz-reset');
    if (r) {
      r.closest('.cz-row').querySelectorAll('.cz-in').forEach(function (el) { el.value = el.getAttribute('data-default') || el.value; });
      var hx = r.closest('.cz-row').querySelector('.cz-hex'); var first = r.closest('.cz-row').querySelector('.cz-in');
      if (hx && first) hx.textContent = first.value;
      apply();
      return;
    }
    var w = e.target.closest('[data-cz-w]');
    if (w && frame) {
      root.querySelectorAll('[data-cz-w]').forEach(function (b) { b.classList.toggle('active', b === w); });
      device = w.getAttribute('data-cz-w') === '390px' ? 390 : 1280;
      fit();
    }
  });

  var darkBtn = document.getElementById('czDark');
  if (darkBtn) {
    if (!darkSel) darkBtn.style.display = 'none';
    darkBtn.addEventListener('click', function () { darkOn = !darkOn; darkBtn.classList.toggle('active', darkOn); apply(); });
  }
  var pageSel = document.getElementById('czPage');
  var home = frame ? (frame.getAttribute('data-home') || frame.getAttribute('src')) : '';
  var czSlug = frame ? (frame.getAttribute('data-cz') || '') : '';
  if (pageSel && frame) pageSel.addEventListener('change', function () { frame.src = home + (pageSel.value || '') + (czSlug ? '?oj_cz=' + encodeURIComponent(czSlug) : ''); });

  var themeSel = document.getElementById('czTheme');
  if (themeSel) themeSel.addEventListener('change', function () {
    var url = new URL('customize?theme=' + encodeURIComponent(themeSel.value), document.baseURI).href;
    if (window.OJ && OJ.go) OJ.go(url); else location.href = url;
  });

  function send(payload) {
    return $.ajax({ type: 'POST', url: 'api/customize', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload) });
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    send({ action: 'save', theme: slug, values: values() }).done(function (r) {
      Swal.fire({ icon: r.status ? 'success' : 'error', title: r.status ? 'تم الحفظ' : 'خطأ', text: r.message || '', timer: r.status ? 1600 : undefined, showConfirmButton: !r.status });
    }).fail(function () {
      Swal.fire({ icon: 'error', title: 'تعذّر الحفظ', text: 'حاول مرة أخرى.' });
    }).always(function () { btn.disabled = false; });
  });
  document.getElementById('czResetAll').addEventListener('click', function () {
    Swal.fire({ icon: 'warning', title: 'استعادة الأصل؟', text: 'تُحذف كل تخصيصات هذا القالب ويعود لألوانه وخطوطه الأصلية.', showCancelButton: true, confirmButtonText: 'نعم، استعد', cancelButtonText: 'إلغاء' }).then(function (res) {
      if (!res.isConfirmed) return;
      send({ action: 'reset', theme: slug }).done(function (r) {
        inputs().forEach(function (el) { if (el.getAttribute('data-key') === 'custom_css') el.value = ''; else el.value = el.getAttribute('data-default') || el.value; });
        root.querySelectorAll('.cz-row').forEach(function (row) { var hx = row.querySelector('.cz-hex'), f = row.querySelector('.cz-in'); if (hx && f) hx.textContent = f.value; });
        root.querySelectorAll('input[type=range].cz-in').forEach(function (el) { var out = el.closest('.mb-3').querySelector('.cz-out'); if (out) out.textContent = el.value + (el.getAttribute('data-unit') || ''); });
        apply();
        Swal.fire({ icon: r.status ? 'success' : 'error', title: r.message || '', timer: 1500, showConfirmButton: false });
      });
    });
  });
})();
