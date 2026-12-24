/* =====================================================================
 * Ojuba SPA — التنقّل وتبديل اللغة بدون تحديث لكل قوالب الموقع العام
 * ---------------------------------------------------------------------
 * يُحقن تلقائياً قبل </head> عبر safeRender() (twigload.php) لأي قالب لا يعلن
 * "spa": false في theme.json. لا يحتاج أي تعديل في ملفات القوالب.
 *
 * الفكرة: نجلب الصفحة كاملة بـ fetch ونستبدل كل عناصر <body> (عدا السكربتات)،
 * ونحدّث الوسوم الوصفية بالـ<head>، ثم نعيد تشغيل سكربتات الصفحة (main.js
 * للقالب، js/contact.js ...) — ولكي لا تتكرر الأحداث، نسجّل كل ما تربطه
 * سكربتات الصفحة على window/document/html/body ونزيله قبل كل تنقّل.
 * المكتبات (jQuery، SweetAlert، functions.js، Bootstrap...) تُحمَّل مرة واحدة.
 * أي حالة غير مألوفة ⇒ تحميل عادي للصفحة (لا كسر أبداً).
 * ===================================================================== */
(function () {
  'use strict';
  if (window.OJSPA || !window.fetch || !window.DOMParser || !history.pushState) return;
  var SPA = window.OJSPA = { rec: [], gen: 0, navigated: false };
  var html = document.documentElement;

  /* ---------- المكتبات: ما تربطه يبقى دائماً ولا يُعاد تشغيلها ---------- */
  var LIB_RE = /(jquery|js\.cookie|sweetalert|\/js\/functions\.js|bootstrap|popper|googletagmanager|gtag|analytics|ojuba-spa\.js|swiper|aos(\.min)?\.js|gsap|lottie|chart(\.min)?\.js|summernote)/i;
  var isLibSrc = function (src) { return !!src && (LIB_RE.test(src) || new URL(src, location.href).origin !== location.origin && !/\/templates\//.test(src)); };
  var fromLib = function () { var cs = document.currentScript; return !!(cs && cs.src && isLibSrc(cs.src)); };
  var isGlobal = function (t) { return t === window || t === document || t === html || t === document.body; };
  var own = false; // ربط هذا الملف نفسه لا يُسجَّل

  /* ---------- تسجيل مستمعي الصفحة ---------- */
  var origAdd = EventTarget.prototype.addEventListener;
  EventTarget.prototype.addEventListener = function (type, fn, opts) {
    if (!own && !SPA._inJq && fn && isGlobal(this) && !fromLib()) {
      if ((type === 'DOMContentLoaded' || type === 'load') && SPA.navigated) {
        // الحدث وقع مسبقاً: شغّله الآن
        var self = this, f = typeof fn === 'function' ? fn : fn.handleEvent.bind(fn);
        setTimeout(function () { try { f.call(self, new Event(type)); } catch (e) { console.error(e); } }, 0);
        return;
      }
      SPA.rec.push(['n', this, type, fn, opts]);
    }
    return origAdd.call(this, type, fn, opts);
  };
  var origInterval = window.setInterval;
  window.setInterval = function () {
    var id = origInterval.apply(window, arguments);
    if (!own && !fromLib()) SPA.rec.push(['i', id]);
    return id;
  };
  // المؤقّتات المؤجّلة (استطلاع دوري بـ setTimeout متسلسل مثل live-scores): تُلغى عند المغادرة
  var origTimeout = window.setTimeout, timers = new Set();
  window.setTimeout = function (fn, ms) {
    if (own || fromLib() || typeof fn !== 'function') return origTimeout.apply(window, arguments);
    var args = Array.prototype.slice.call(arguments, 2), id;
    id = origTimeout.call(window, function () { timers.delete(id); fn.apply(window, args); }, ms);
    timers.add(id);
    return id;
  };
  SPA.wait = function (ms) { return new Promise(function (r) { origTimeout.call(window, r, ms); }); }; // مهلة لا تُلغى بالتنقّل
  // حلقات الرسم (شبكات/كوكبات متحركة): تتوقف تلقائياً عند مغادرة الصفحة
  var origRaf = window.requestAnimationFrame;
  if (origRaf) window.requestAnimationFrame = function (cb) {
    if (own || fromLib()) return origRaf.call(window, cb);
    var g = SPA.gen;
    return origRaf.call(window, function (t) { if (g === SPA.gen) cb(t); });
  };
  var origOnScroll = null;

  function patchJq() {
    var $ = window.jQuery;
    if (!$ || !$.fn || $.fn.__ojspa) return;
    $.fn.__ojspa = true;
    ['on', 'one'].forEach(function (m) {
      var orig = $.fn[m];
      $.fn[m] = function () {
        var args = Array.prototype.slice.call(arguments);
        if (!own && !fromLib()) {
          for (var i = 0; i < this.length; i++) {
            if (isGlobal(this[i])) {
              // $(window).on('load') بعد التنقّل: الحدث وقع مسبقاً
              if (SPA.navigated && this[i] === window && args[0] === 'load') {
                var f = args[args.length - 1];
                if (typeof f === 'function') setTimeout(function () { f.call(window, $.Event('load')); }, 0);
                return this;
              }
              SPA.rec.push(['j', this, args]); break;
            }
          }
        }
        var prev = SPA._inJq; SPA._inJq = true;
        try { return orig.apply(this, args); } finally { SPA._inJq = prev; }
      };
    });
  }
  patchJq();

  function cleanup() {
    var list = SPA.rec; SPA.rec = [];
    SPA.gen++;
    timers.forEach(function (id) { clearTimeout(id); }); timers.clear();
    list.forEach(function (r) {
      try {
        if (r[0] === 'n') r[1].removeEventListener(r[2], r[3], r[4]);
        else if (r[0] === 'i') clearInterval(r[1]);
        else if (r[0] === 'j') {
          var a = r[2], types = a[0];
          if (typeof types === 'object') r[1].off(types, typeof a[1] === 'string' ? a[1] : undefined);
          else {
            var fn = null;
            for (var k = a.length - 1; k > 0; k--) if (typeof a[k] === 'function') { fn = a[k]; break; }
            var sel = typeof a[1] === 'string' ? a[1] : undefined;
            if (fn) r[1].off(types, sel, fn); else r[1].off(types, sel);
          }
        }
      } catch (e) { }
    });
    window.onscroll = origOnScroll; window.onresize = null; window.onload = null;
    try { if (window.jQuery && jQuery.fn.modal) jQuery('.modal-backdrop').remove(); } catch (e) { }
    html.style.overflow = ''; document.body.style.overflow = '';
  }

  /* ---------- أي الروابط تُفتح بدون تحديث ---------- */
  var SKIP_PATH = /^\/?(abma|api|files|install|backups|compilation_cache|includes|templates|lp)(\/|$)/i;
  var SKIP_EXT = /\.(pdf|zip|rar|xml|rss|txt|json|png|jpe?g|gif|webp|avif|svg|ico|mp4|mp3|docx?|xlsx?|pptx?|csv)$/i;
  var SKIP_QS = /(^|[?&])(start_preview|stop_preview|download|export)=/i;
  var LANG_QS = /(^|[?&])lang=/i;
  var SKIP_NAME = /^\/?(sitemap|robots|feed|rss|blogs\.rss)(\.xml|\.txt)?$/i;
  function sitePath() { try { return new URL(document.baseURI).pathname; } catch (e) { return '/'; } }
  function eligible(url) {
    if (url.origin !== location.origin) return false;
    var p = url.pathname, sp = sitePath();
    if (p.indexOf(sp) !== 0 && p + '/' !== sp) return false;
    var rel = p.slice(sp.length);
    return !(SKIP_PATH.test(rel) || SKIP_NAME.test(rel) || SKIP_EXT.test(p) || SKIP_QS.test(url.search));
  }
  function samePage(u) {
    if (u.pathname !== location.pathname) return false;
    return u.search === location.search || (!!u.hash && u.search === '');
  }

  /* ---------- الجلب + كاش قصير ---------- */
  var cache = {};
  function getPage(href) {
    href = href.split('#')[0];
    var isLang = LANG_QS.test(href);
    if (isLang) cache = {};
    var hit = cache[href];
    if (hit && Date.now() - hit.t < 30000) return hit.p;
    var p = fetch(href, { credentials: 'same-origin', headers: { 'X-SPA': '1', 'Accept': 'text/html' } }).then(function (r) {
      var ct = r.headers.get('content-type') || '';
      if (!r.ok && r.status !== 404) throw new Error('http ' + r.status);
      if (ct.indexOf('text/html') < 0) throw new Error('not html');
      if (r.redirected && !eligible(new URL(r.url))) throw new Error('redirected out');
      return r.text().then(function (t) { return { text: t, url: r.url }; });
    });
    if (!isLang) { cache[href] = { p: p, t: Date.now() }; p.catch(function () { delete cache[href]; }); }
    return p;
  }

  /* ---------- شريط التحميل ---------- */
  own = true;
  var st = document.createElement('style');
  st.textContent = '#ojSpaBar{position:fixed;top:0;inset-inline:0;height:3px;z-index:2147483646;pointer-events:none;opacity:0;transform-origin:left;transform:scaleX(0);background:var(--primary,var(--accent,#5b3df6));transition:transform .4s ease,opacity .3s}[dir=rtl] #ojSpaBar{transform-origin:right}#ojSpaBar.on{opacity:1;transform:scaleX(.7);transition:transform 8s cubic-bezier(.1,.6,.2,1),opacity .2s}#ojSpaBar.done{opacity:0;transform:scaleX(1);transition:transform .25s,opacity .35s .2s}';
  document.head.appendChild(st);
  own = false;
  var bar = null;
  function barEl() {
    if (!bar || !bar.isConnected) { bar = document.createElement('div'); bar.id = 'ojSpaBar'; bar.setAttribute('aria-hidden', 'true'); bar.setAttribute('data-spa-keep', ''); document.body.appendChild(bar); }
    return bar;
  }
  var loadStart = function () { var b = barEl(); b.classList.remove('done'); void b.offsetWidth; b.classList.add('on'); };
  var loadEnd = function () { var b = barEl(); b.classList.add('done'); setTimeout(function () { b.classList.remove('on', 'done'); }, 450); };

  /* ---------- تحديث <head> ---------- */
  function syncHead(doc) {
    document.title = doc.title;
    ['description', 'keywords', 'robots'].forEach(function (n) {
      var a = document.querySelector('meta[name="' + n + '"]'), b = doc.querySelector('meta[name="' + n + '"]');
      if (a && b) a.setAttribute('content', b.getAttribute('content'));
      else if (b) document.head.appendChild(document.importNode(b, true));
      else if (a) a.remove();
    });
    var SEL = 'meta[property^="og:"], meta[name^="twitter:"], link[rel="canonical"], link[rel="alternate"][hreflang], link[rel="prev"], link[rel="next"]';
    document.querySelectorAll(SEL).forEach(function (el) { el.remove(); });
    doc.querySelectorAll(SEL).forEach(function (el) { document.head.appendChild(document.importNode(el, true)); });
    document.querySelectorAll('head script[type="application/ld+json"]').forEach(function (el) { el.remove(); });
    doc.querySelectorAll('head script[type="application/ld+json"]').forEach(function (el) {
      var s = document.createElement('script'); s.type = 'application/ld+json'; s.textContent = el.textContent; document.head.appendChild(s);
    });
    // ملفات تنسيق خاصة بصفحة معيّنة غير محمّلة بعد
    var have = {};
    document.querySelectorAll('link[rel="stylesheet"]').forEach(function (l) { have[l.href] = 1; });
    doc.querySelectorAll('head link[rel="stylesheet"]').forEach(function (l) {
      var u = new URL(l.getAttribute('href'), doc.baseURI || document.baseURI).href;
      if (!have[u]) { var n = document.createElement('link'); n.rel = 'stylesheet'; n.href = u; document.head.appendChild(n); }
    });
    var hs = {};
    document.querySelectorAll('head style').forEach(function (s) { hs[s.textContent] = 1; });
    doc.querySelectorAll('head style').forEach(function (s) { if (!hs[s.textContent]) document.head.appendChild(document.importNode(s, true)); });
  }

  /* ---------- استبدال <body> وتشغيل سكربتات الصفحة ---------- */
  function scriptList(doc) {
    // سكربتات الصفحة بترتيبها: كل سكربتات <body> غير المكتبات
    return [].slice.call(doc.body.querySelectorAll('script')).filter(function (s) {
      var t = (s.type || '').toLowerCase();
      if (t && t !== 'text/javascript' && t !== 'module' && t !== 'application/javascript') return false;
      return !(s.src && isLibSrc(s.getAttribute('src') && new URL(s.getAttribute('src'), document.baseURI).href));
    });
  }
  function runScripts(list, i) {
    i = i || 0;
    if (i >= list.length) return Promise.resolve();
    var old = list[i];
    return new Promise(function (resolve) {
      var s = document.createElement('script');
      for (var k = 0; k < old.attributes.length; k++) {
        var a = old.attributes[k];
        if (a.name !== 'defer' && a.name !== 'async') s.setAttribute(a.name, a.value);
      }
      if (old.src) {
        // نجلب نص الملف (من كاش المتصفح غالباً) وننفّذه داخل كتلة {} حتى لا تفشل
        // تعريفات const/let/class العليا عند تشغيل الملف مرة ثانية بنفس الصفحة
        var src = new URL(old.getAttribute('src'), document.baseURI).href;
        s.removeAttribute('src');
        fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (code) {
          s.textContent = '{\n' + code + '\n}\n//# sourceURL=' + src;
          old.parentNode.replaceChild(s, old);
          resolve();
        }).catch(function () { resolve(); });
      } else {
        // كتلة {} تمنع "Identifier has already been declared" لـ let/const عند زيارة الصفحة مرة ثانية
        var code = old.textContent;
        s.textContent = /^\s*(import|export)\b/m.test(code) ? code : '{\n' + code + '\n}';
        old.parentNode.replaceChild(s, old);
        resolve();
      }
    }).then(function () { return runScripts(list, i + 1); });
  }

  function swapBody(doc) {
    var keep = function (el) { return el.tagName === 'SCRIPT' && isLibSrc(el.src) || el.hasAttribute('data-spa-keep'); };
    [].slice.call(document.body.children).forEach(function (el) { if (!keep(el)) el.remove(); });
    var anchor = null;
    [].slice.call(document.body.children).some(function (el) { if (el.tagName === 'SCRIPT') { anchor = el; return true; } });
    [].slice.call(doc.body.childNodes).forEach(function (n) {
      if (n.nodeType === 1 && n.tagName === 'SCRIPT' && isLibSrc(n.src)) return;     // مكتبة محمّلة مسبقاً
      document.body.insertBefore(document.importNode(n, true), anchor);
    });
    // سمات <body> (class/data-*) و lang/dir للصفحة
    [].slice.call(document.body.attributes).forEach(function (a) { if (a.name !== 'style') document.body.removeAttribute(a.name); });
    [].slice.call(doc.body.attributes).forEach(function (a) { document.body.setAttribute(a.name, a.value); });
    ['lang', 'dir'].forEach(function (a) { var v = doc.documentElement.getAttribute(a); if (v) html.setAttribute(a, v); });
  }

  function reloadLangStrings() {
    // نصوص تنبيهات js/functions.js تُحمَّل مرة واحدة حسب اللغة: نجدّدها عند تبديل اللغة
    if (!window.jQuery || typeof window.langu === 'undefined') return;
    var file = html.getAttribute('lang') === 'en' ? 'enjs.php' : 'arjs.php';
    jQuery.ajax({ url: new URL('includes/lang/' + file, document.baseURI).href, dataType: 'json' })
      .done(function (d) { window.langu = d; });
  }

  var navToken = 0;
  function go(href, push, scrollY) {
    var token = ++navToken;
    loadStart();
    getPage(href).then(function (res) {
      if (token !== navToken) return;
      var doc = new DOMParser().parseFromString(res.text, 'text/html');
      // صفحة هبوط مستقلة (قد تكون هي الرئيسية) مستند مختلف البنية: تحميل عادي
      if (!doc.body || !doc.body.children.length || doc.querySelector('meta[http-equiv="refresh" i]') || doc.documentElement.classList.contains('ojl-doc')) { location.href = href; return; }
      var langChanged = doc.documentElement.getAttribute('lang') !== html.getAttribute('lang');

      var finalUrl = res.url && eligible(new URL(res.url)) ? res.url : href;
      var hash = new URL(href).hash;
      if (hash && finalUrl.indexOf('#') < 0) finalUrl += hash;
      if (push) {
        history.replaceState(Object.assign({}, history.state, { ojspa: 1, y: window.scrollY }), '');
        history.pushState({ ojspa: 1, y: 0 }, '', finalUrl);
      }

      var list = scriptList(doc);
      cleanup();
      syncHead(doc);
      swapBody(doc);
      SPA.navigated = true;
      patchJq();
      if (langChanged) { cache = {}; reloadLangStrings(); }

      var place = function () {
        if (typeof scrollY === 'number') window.scrollTo(0, scrollY);
        else if (hash && document.getElementById(decodeURIComponent(hash.slice(1)))) document.getElementById(decodeURIComponent(hash.slice(1))).scrollIntoView();
        else window.scrollTo(0, 0);
      };
      place();
      // السكربتات المضافة (بعد swapBody) هي نسخ DOMParser غير منفّذة: نعيد إنشاءها
      var live = [].slice.call(document.body.querySelectorAll('script')).filter(function (s) { return list.some(function (o) { return o.outerHTML === s.outerHTML; }); });
      runScripts(live).then(function () {
        if (token !== navToken) return;
        if (typeof scrollY !== 'number' && hash) place();
        var h1 = document.querySelector('main h1, h1');
        if (h1 && !h1.hasAttribute('tabindex')) { h1.setAttribute('tabindex', '-1'); h1.focus({ preventScroll: true }); }
        if (typeof window.gtag === 'function') { try { gtag('event', 'page_view', { page_location: location.href, page_title: document.title }); } catch (e) { } }
        document.dispatchEvent(new CustomEvent('ojuba:page', { detail: { url: finalUrl, langChanged: langChanged } }));
        loadEnd();
      });
    }).catch(function () {
      if (token === navToken) location.href = href;
    });
  }
  SPA.go = function (url) { go(new URL(url, document.baseURI).href, true); };

  /* ---------- المستمعون (على window حتى يأتوا بعد أي مستمع للقالب يمنع السلوك الافتراضي) ---------- */
  own = true;
  if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
  history.replaceState(Object.assign({}, history.state, { ojspa: 1 }), '');

  window.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.hasAttribute('download') || a.hasAttribute('data-no-spa') || a.closest('[data-no-spa]')) return;
    if (a.target && a.target !== '_self') return;
    var raw = a.getAttribute('href') || '';
    if (/^(mailto:|tel:|javascript:|whatsapp:|sms:)/i.test(raw)) return;
    var url; try { url = new URL(a.href); } catch (err) { return; }
    if (!eligible(url)) return;
    if (samePage(url)) {
      if (url.hash) return;           // قسم بنفس الصفحة: تمرير عادي
      e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); return;
    }
    e.preventDefault();
    go(url.href, true);
  });

  window.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f || f.tagName !== 'FORM' || f.hasAttribute('data-no-spa')) return;
    if ((f.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    if (f.target && f.target !== '_self') return;
    var url; try { url = new URL(f.getAttribute('action') || location.href, document.baseURI); } catch (err) { return; }
    if (!eligible(url)) return;
    e.preventDefault();
    url.search = new URLSearchParams(new FormData(f, e.submitter)).toString();
    go(url.href, true);
  });

  window.addEventListener('popstate', function (e) {
    if (!e.state || !e.state.ojspa) return;
    go(location.href, false, e.state.y || 0);
  });

  var hoverT;
  document.addEventListener('mouseover', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('data-no-spa')) return;
    clearTimeout(hoverT);
    hoverT = setTimeout(function () {
      try { var u = new URL(a.href); if (eligible(u) && !samePage(u) && !LANG_QS.test(u.search)) getPage(u.href).catch(function () {}); } catch (err) {}
    }, 90);
  });
  document.addEventListener('touchstart', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    try { var u = new URL(a.href); if (eligible(u) && !samePage(u) && !LANG_QS.test(u.search)) getPage(u.href).catch(function () {}); } catch (err) {}
  }, { passive: true });
  own = false;
  // jQuery قد يُحمَّل بعد هذا الملف في بعض القوالب
  document.addEventListener('DOMContentLoaded', patchJq);
})();
