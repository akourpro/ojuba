(function () {
  'use strict';
  var html = document.documentElement, body = document.body;
  var OJ = window.OJ = window.OJ || {};

  function setTopTitle() {
    var el = document.getElementById('ojTitle');
    if (!el) return;
    var t = (document.title || '').replace(/\s*·\s*(لوحة التحكم|Dashboard)\s*$/, '').trim();
    if (!t) { var a = document.querySelector('#ojNav a.active span'); t = a ? a.textContent : 'لوحة التحكم'; }
    el.textContent = t;
    document.title = t + ' · لوحة التحكم';
  }
  function scrollNavToActive() {
    var nav = document.getElementById('ojNav'), a = nav && nav.querySelector('a.active');
    if (!a) return;
    var nr = nav.getBoundingClientRect(), ar = a.getBoundingClientRect();
    if (ar.top < nr.top + 8 || ar.bottom > nr.bottom - 8) nav.scrollTop += (ar.top - nr.top) - nav.clientHeight / 2 + ar.height / 2;
  }
  setTopTitle(); scrollNavToActive();

  function navSave(key, val) {
    var st = {}; try { st = JSON.parse(localStorage.getItem('oj-nav') || '{}') || {}; } catch (e) {}
    st[key] = val; try { localStorage.setItem('oj-nav', JSON.stringify(st)); } catch (e) {}
  }
  document.addEventListener('click', function (e) {
    var h = e.target.closest && e.target.closest('#ojNav .oj-nav-h');
    if (h) {
      var g = h.closest('.oj-nav-g'), closed = !g.classList.contains('is-closed');
      g.classList.toggle('is-closed', closed); h.setAttribute('aria-expanded', closed ? 'false' : 'true');
      navSave('g:' + g.dataset.g, closed ? 0 : 1); return;
    }
    var p = e.target.closest && e.target.closest('#ojNav .oj-nav-p');
    if (p) {
      var s = p.closest('.oj-nav-sub'), open = !s.classList.contains('is-open');
      s.classList.toggle('is-open', open); p.setAttribute('aria-expanded', open ? 'true' : 'false');
      navSave('s:' + s.dataset.s, open ? 1 : 0);
    }
  });

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-side-open]')) body.classList.add('side-open');
    if (e.target.closest('[data-side-close]')) body.classList.remove('side-open');
  });

  var top = document.querySelector('.oj-top');
  var onScroll = function () { if (top) top.classList.toggle('scrolled', window.scrollY > 4); };
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  function applyTheme(theme) {
    var dark = theme === 'dark';
    html.classList.toggle('dark-style', dark);
    html.classList.toggle('light-style', !dark);
    html.setAttribute('data-oj-theme', theme);
    var core = document.querySelector('.template-customizer-core-css');
    var th = document.querySelector('.template-customizer-theme-css');
    if (core) core.href = 'assets/vendor/css/' + (document.documentElement.dir === 'ltr' ? '' : 'rtl/') + (dark ? 'core-dark.css' : 'core.css');
    if (th) th.href = 'assets/vendor/css/' + (document.documentElement.dir === 'ltr' ? '' : 'rtl/') + (dark ? 'theme-ojuba-dark.css' : 'theme-ojuba.css');
    try { localStorage.setItem('theme', theme); } catch (e) {}
    document.dispatchEvent(new CustomEvent('oj:theme', { detail: { theme: theme } }));
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('#theme-toggle')) applyTheme(html.classList.contains('dark-style') ? 'light' : 'dark');
  });

  var prog = document.getElementById('ojProgress');
  function progStart() { if (!prog) return; prog.className = 'oj-progress'; void prog.offsetWidth; prog.className = 'oj-progress run'; }
  function progDone() { if (!prog) return; prog.className = 'oj-progress done'; setTimeout(function () { prog.className = 'oj-progress'; }, 450); }
  window.addEventListener('pageshow', function () { if (prog) prog.className = 'oj-progress'; });

  var pal = document.getElementById('ojPal'), q = document.getElementById('ojPalQ'), list = document.getElementById('ojPalList');
  var items = [];
  function buildItems() {
    items = [].slice.call(document.querySelectorAll('#ojNav a[href]')).map(function (a) {
      var g = a.closest('.oj-nav-g'), h = g && g.querySelector('.oj-nav-h span');
      var sub = a.closest('.oj-nav-sub'), p = sub && sub.querySelector('.oj-nav-p span');
      var ic = a.querySelector('i.mdi'), label = a.querySelector('span').textContent.trim();
      var group = [h ? h.textContent.trim() : 'البداية', p ? p.textContent.trim() : ''].filter(Boolean).join(' › ');
      if (sub) ic = sub.querySelector('.oj-nav-p i.mdi');
      return { href: a.getAttribute('href'), label: label, group: group, icon: ic ? ic.className : 'mdi mdi-link', blank: a.target === '_blank' };
    });
    items.push({ href: 'account', label: 'حسابي', group: 'الحساب', icon: 'mdi mdi-account-outline' });
    items.push({ href: 'auth/logout', label: 'تسجيل الخروج', group: 'الحساب', icon: 'mdi mdi-logout', noPjax: true });
  }
  buildItems();
  var norm = function (s) { return String(s).toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652ـ]/g, ''); };
  var sel = 0, shown = [];
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function render() {
    var v = norm(q.value.trim());
    shown = items.filter(function (it) { return !v || norm(it.label + ' ' + it.group).indexOf(v) !== -1; });
    if (sel >= shown.length) sel = 0;
    list.innerHTML = shown.length ? shown.map(function (it, i) {
      return '<a href="' + esc(it.href) + '"' + (it.blank ? ' target="_blank" rel="noopener"' : '') + (it.noPjax ? ' data-no-pjax' : '') + ' class="' + (i === sel ? 'on' : '') + '" data-i="' + i + '"><i class="' + esc(it.icon) + '"></i><span>' + esc(it.label) + '</span><small>' + esc(it.group) + '</small></a>';
    }).join('') : '<div class="oj-empty-s"><i class="mdi mdi-magnify-close"></i>لا نتائج</div>';
  }
  function openPal() { if (!pal) return; pal.hidden = false; body.classList.add('pal-open'); q.value = ''; sel = 0; render(); setTimeout(function () { q.focus(); }, 10); }
  function closePal() { if (!pal) return; pal.hidden = true; body.classList.remove('pal-open'); }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-oj-palette]')) { e.preventDefault(); openPal(); return; }
    if (pal && !pal.hidden && (e.target === pal || e.target.closest('#ojPalList a'))) closePal();
  });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K' || e.code === 'KeyK')) { e.preventDefault(); pal && pal.hidden ? openPal() : closePal(); return; }
    if (!pal || pal.hidden) return;
    if (e.key === 'Escape') { closePal(); return; }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!shown.length) return;
      sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length; render();
      var on = list.querySelector('a.on'); if (on) on.scrollIntoView({ block: 'nearest' });
    }
    if (e.key === 'Enter' && shown[sel]) {
      e.preventDefault();
      var it = shown[sel]; closePal();
      if (it.blank) window.open(it.href, '_blank');
      else if (it.noPjax || !canPjax) location.href = it.href;
      else go(new URL(it.href, document.baseURI).href, true);
    }
  });
  if (q) q.addEventListener('input', function () { sel = 0; render(); });
  if (list) list.addEventListener('mousemove', function (e) {
    var a = e.target.closest('a[data-i]'); if (!a) return;
    var i = +a.dataset.i; if (i !== sel) { sel = i; [].forEach.call(list.children, function (x, j) { x.classList.toggle('on', j === i); }); }
  });

  var content = document.getElementById('ojContent');
  var canPjax = !!(content && window.fetch && window.DOMParser && history.pushState && OJ.cleanup);
  var BASE = new URL(document.baseURI);
  var SKIP_EXT = /\.(pdf|zip|rar|gz|xml|csv|xlsx?|docx?|pptx?|txt|json|png|jpe?g|gif|webp|svg|ico|mp4|mp3|sql)$/i;

  function eligible(u) {
    if (u.origin !== location.origin) return false;
    if (u.pathname.indexOf(BASE.pathname) !== 0) return false;
    var rel = u.pathname.slice(BASE.pathname.length);
    if (/^(auth|api|tmp|assets)(\/|$)/i.test(rel)) return false;
    if (/(^|\/)migrate(\.php)?$/i.test(rel)) return false;
    if (SKIP_EXT.test(u.pathname)) return false;
    if (/(^|[?&])(download|export|start_preview|stop_preview)=/i.test(u.search)) return false;
    return true;
  }

  var loadedSrc = {};
  [].forEach.call(document.scripts, function (s) { if (s.src) loadedSrc[s.src.split('?')[0]] = true; });
  var isVendor = function (src) { return /\/(assets\/vendor|vendor|libs)\//.test(src); };

  function runScripts(root) {
    var scripts = [].slice.call(root.querySelectorAll('script'));
    return scripts.reduce(function (p, old) {
      return p.then(function () {
        var type = (old.getAttribute('type') || '').toLowerCase();
        if (type && type !== 'text/javascript' && type !== 'application/javascript' && type !== 'module') return;
        var src = old.src, key = src ? src.split('?')[0] : '';
        if (src && (isVendor(src) || /\/js\/(sweetalert2|jquery|js\.cookie)/.test(src))) {
          if (loadedSrc[key]) { old.remove(); return; }
          loadedSrc[key] = true;
          return new Promise(function (res) {
            var s = document.createElement('script'); s.src = src; s.async = false;
            var prev = OJ.ctx; OJ.ctx = false;
            s.onload = s.onerror = function () { OJ.ctx = prev; res(); };
            old.replaceWith(s);
          });
        }
        if (src) {

          return fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (code) {
            exec(code, src, old);
          }).catch(function () { exec('', src, old); });
        }
        exec(old.textContent, '', old);
      });
    }, Promise.resolve());
  }
  function exec(code, src, old) {
    var s = document.createElement('script');
    if (code) s.textContent = '{\n' + code + '\n}' + (src ? '\n//# sourceURL=' + src : '');
    old.replaceWith(s);
  }

  function resetUi() {
    try { if (window.Swal && Swal.isVisible && Swal.isVisible()) Swal.close(); } catch (e) {}
    document.querySelectorAll('.modal.show').forEach(function (m) { try { bootstrap.Modal.getInstance(m) && bootstrap.Modal.getInstance(m).hide(); } catch (e) {} });
    document.querySelectorAll('.modal-backdrop, .tooltip, .popover').forEach(function (x) { x.remove(); });
    body.classList.remove('modal-open', 'side-open');
    body.style.overflow = ''; body.style.paddingRight = '';
  }
  function afterSwap() {
    try {
      if (window.bootstrap && bootstrap.Tooltip) [].forEach.call(content.querySelectorAll('[data-bs-toggle="tooltip"]'), function (el) { new bootstrap.Tooltip(el); });
    } catch (e) {}
    if (window.Helpers && Helpers.initCustomOptionCheck) try { Helpers.initCustomOptionCheck(); } catch (e) {}
  }

  var navToken = 0;
  function swapFrom(htmlText, url, push, scrollY) {
    var doc = new DOMParser().parseFromString(htmlText, 'text/html');
    var nContent = doc.getElementById('ojContent');
    if (!nContent) { location.href = url; return false; }

    OJ.cleanup();
    resetUi();

    document.querySelectorAll('body > .note-modal, body > .note-modal-backdrop, body > .note-popover, body > .note-dropdown-menu').forEach(function (el) { el.remove(); });
    if (push === 'push') history.pushState({ oj: 1, y: 0 }, '', url);
    else if (push === 'replace') history.replaceState({ oj: 1, y: 0 }, '', url);

    var t = doc.querySelector('title');
    document.title = t ? t.textContent : document.title;
    var nNav = doc.getElementById('ojNav'), nav = document.getElementById('ojNav');
    if (nNav && nav) { var st = nav.scrollTop; nav.innerHTML = nNav.innerHTML; if (window.ojNavState) ojNavState(); nav.scrollTop = st; }
    var nAct = doc.querySelector('.oj-top-actions'), act = document.querySelector('.oj-top-actions');
    if (nAct && act) act.innerHTML = nAct.innerHTML;
    var nCsrf = doc.querySelector('meta[name="_csrf"]'), csrf = document.querySelector('meta[name="_csrf"]');
    if (nCsrf && csrf) csrf.setAttribute('content', nCsrf.getAttribute('content'));

    content.classList.remove('oj-ready');
    content.innerHTML = nContent.innerHTML;
    setTopTitle(); buildItems(); scrollNavToActive();
    window.scrollTo(0, typeof scrollY === 'number' ? scrollY : 0);

    OJ.pjax = true; OJ.ctx = true;
    var done = function () {
      OJ.ctx = false;
      if (typeof window.onload === 'function') { try { OJ.inCtx(window.onload).call(window, new Event('load')); } catch (e) { console.error(e); } }
      afterSwap();
      document.dispatchEvent(new CustomEvent('oj:page', { detail: { url: url } }));

      var meta = content.querySelector('meta[http-equiv="refresh" i], meta[http-equiv="Refresh"]');
      if (meta) {
        var m = /^\s*(\d+)\s*(?:;\s*url\s*=\s*['"]?([^'"]+)['"]?)?/i.exec(meta.getAttribute('content') || '');
        if (m) {
          var my = navToken, target = m[2] ? new URL(m[2], document.baseURI).href : location.href;
          setTimeout(function () { if (my === navToken) navigate(target); }, (+m[1] || 0) * 1000);
        }
      }
      var h = content.querySelector('h4, h1, h2');
      if (h && document.activeElement === body) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); }
    };
    runScripts(content).then(done, done);
    return true;
  }

  function navigate(url) { var u; try { u = new URL(url, document.baseURI); } catch (e) { location.href = url; return; } if (canPjax && eligible(u)) go(u.href, true); else location.href = u.href; }

  var ENC_RE = /[<>"'`;\\]|--|\/\*|\b(select|union|insert|update|delete|drop|script|iframe|object|embed|onerror|onload|javascript|alert|eval|exec|sleep|benchmark|concat|base64)\b/i;
  function ojB64(s) { var b = new TextEncoder().encode(s), out = ''; for (var i = 0; i < b.length; i += 0x8000) out += String.fromCharCode.apply(null, b.subarray(i, i + 0x8000)); return btoa(out); }
  function encSkip(n) { return !n || n.charAt(0) === '_' || n === 'submit'; }
  OJ.encodeFd = function (fd) {
    var out = new FormData(), any = false;
    fd.forEach(function (v, k) {
      if (typeof v === 'string' && !encSkip(k) && v.indexOf('ojb64:') !== 0 && ENC_RE.test(v)) { out.append(k, 'ojb64:' + ojB64(v)); any = true; }
      else out.append(k, v);
    });
    if (!any) return fd;
    out.append('_ojenc', '1');
    return out;
  };

  window.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !(f instanceof HTMLFormElement) || (f.getAttribute('method') || 'get').toUpperCase() !== 'POST') return;
    var made = [], moved = [];
    Array.prototype.forEach.call(f.elements, function (el) {
      var t = (el.type || '').toLowerCase();
      if (!el.name || encSkip(el.name) || el.disabled || el.tagName === 'SELECT' || /^(file|checkbox|radio|submit|button|image|reset)$/.test(t)) return;
      if (!ENC_RE.test(el.value || '')) return;
      var h = document.createElement('input'); h.type = 'hidden'; h.name = el.name; h.value = 'ojb64:' + ojB64(el.value);
      el.parentNode.insertBefore(h, el.nextSibling); made.push(h);
      moved.push([el, el.name]); el.removeAttribute('name');
    });
    if (!made.length) return;
    var m = document.createElement('input'); m.type = 'hidden'; m.name = '_ojenc'; m.value = '1'; f.appendChild(m); made.push(m);
    setTimeout(function () { made.forEach(function (h) { h.remove(); }); moved.forEach(function (x) { x[0].setAttribute('name', x[1]); }); }, 0);
  });
  var lastSubmitter = null;
  function blockedAlert(code) {
    if (lastSubmitter) { lastSubmitter.disabled = false; lastSubmitter.classList.remove('oj-busy'); }
    var msg = 'رفض الخادم حفظ البيانات (رمز ' + code + '). غالباً جدار حماية الاستضافة (ModSecurity) اعترض المحتوى. لم تُفقد بياناتك في الصفحة؛ جرّب مرة أخرى، وإن تكرر فاطلب من الاستضافة استثناء مجلد لوحة التحكم abma.';
    if (window.Swal) Swal.fire({ icon: 'error', title: 'تعذّر الحفظ', text: msg, confirmButtonText: 'حسناً' }); else alert(msg);
  }

  function load(url, init, mode, scrollY) {
    var my = ++navToken;
    progStart();
    content.classList.add('oj-swapping');
    init = init || {};
    init.credentials = 'same-origin';
    init.headers = Object.assign({ 'X-OJ-PJAX': '1', 'Accept': 'text/html' }, init.headers || {});
    return fetch(url, init).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      var finalUrl = r.url || url;
      if (/\/auth\/login/.test(finalUrl)) { location.href = finalUrl; throw 0; }
      if ((init.method || 'GET') === 'POST' && !r.ok) {
        return r.text().then(function (t) { if (t.indexOf('id="ojContent"') === -1) throw { blocked: r.status }; return { t: t, u: finalUrl, redirected: r.redirected }; });
      }
      if (ct.indexOf('text/html') === -1 || !eligible(new URL(finalUrl))) {
        if ((init.method || 'GET') === 'GET') location.href = url; else location.href = finalUrl;
        throw 0;
      }
      return r.text().then(function (t) { return { t: t, u: finalUrl, redirected: r.redirected }; });
    }).then(function (res) {
      if (my !== navToken) return;
      var hash = new URL(url).hash;
      var finalUrl = res.u + (hash && res.u.indexOf('#') === -1 ? hash : '');
      swapFrom(res.t, finalUrl, mode === 'push' || (res.redirected && mode !== 'none') ? 'push' : mode, scrollY);
      if (hash) { var el = document.getElementById(hash.slice(1)); if (el) el.scrollIntoView(); }
    }).catch(function (e) {
      if (e && e.blocked) { blockedAlert(e.blocked); return; }
      if (e !== 0 && my === navToken) { if ((init.method || 'GET') === 'GET') location.href = url; else console.error(e); }
    }).finally(function () {
      if (my === navToken) { content.classList.remove('oj-swapping'); progDone(); }
    });
  }

  function go(url, push) {
    history.replaceState(Object.assign({}, history.state, { oj: 1, y: window.scrollY }), '');
    return load(url, null, push ? 'push' : 'none');
  }
  OJ.go = navigate;

  if (canPjax) {
    history.replaceState(Object.assign({}, history.state, { oj: 1 }), '');
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';

    window.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target.closest('a[href]');
      if (!a || a.hasAttribute('download') || a.hasAttribute('data-no-pjax') || a.hasAttribute('data-bs-toggle')) return;
      if (a.target && a.target !== '_self') return;
      var raw = a.getAttribute('href') || '';
      if (!raw || raw.charAt(0) === '#' || /^(javascript:|mailto:|tel:|data:)/i.test(raw)) return;
      var u; try { u = new URL(a.href); } catch (err) { return; }
      if (!eligible(u)) { if (a.target !== '_blank') progStart(); return; }
      if (u.pathname === location.pathname && u.search === location.search && u.hash) return;
      e.preventDefault();
      body.classList.remove('side-open');
      go(u.href, true);
    });

    window.addEventListener('submit', function (e) {
      var f = e.target;
      if (e.defaultPrevented || !(f instanceof HTMLFormElement) || f.hasAttribute('data-no-pjax')) return;
      var sb = e.submitter || null;
      var tgt = (sb && sb.hasAttribute('formtarget')) ? sb.getAttribute('formtarget') : f.target;
      if (tgt && tgt !== '_self') return;
      var action = new URL((sb && sb.hasAttribute('formaction')) ? sb.getAttribute('formaction') : (f.getAttribute('action') || location.href), document.baseURI);
      if (!eligible(action)) return;
      var method = ((sb && sb.hasAttribute('formmethod')) ? sb.getAttribute('formmethod') : (f.getAttribute('method') || 'get')).toUpperCase();
      var fd;
      try { fd = e.submitter ? new FormData(f, e.submitter) : new FormData(f); } catch (err) { fd = new FormData(f); if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value || ''); }
      e.preventDefault();
      if (e.submitter) { e.submitter.disabled = true; e.submitter.classList.add('oj-busy'); }
      if (method === 'GET') {
        action.search = new URLSearchParams(fd).toString();
        go(action.href, true);
      } else {
        history.replaceState(Object.assign({}, history.state, { oj: 1, y: window.scrollY }), '');
        lastSubmitter = e.submitter || null;
        load(action.href, { method: 'POST', body: OJ.encodeFd(fd) }, 'replace', window.scrollY);
      }
    });

    window.addEventListener('popstate', function (e) {
      if (!e.state || !e.state.oj) return;
      load(location.href, null, 'none', e.state.y || 0);
    });

    var pre = {}, hoverT;
    document.addEventListener('mouseover', function (e) {
      var a = e.target.closest && e.target.closest('#ojNav a[href]');
      if (!a || a.target === '_blank') return;
      clearTimeout(hoverT);
      hoverT = setTimeout(function () {
        var u = a.href; if (pre[u] || !eligible(new URL(u))) return;
        pre[u] = 1;
        var l = document.createElement('link'); l.rel = 'prefetch'; l.href = u; document.head.appendChild(l);
      }, 120);
    });
  }
})();
