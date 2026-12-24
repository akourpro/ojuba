/* القالب الافتراضي لأُعجوبة — IIFE بلا DOMContentLoaded (يُعاد تشغيله تلقائياً مع js/ojuba-spa.js بعد كل تنقّل) */
(function () {
  'use strict';
  var d = document, root = d.documentElement, body = d.body;
  var header = d.getElementById('siteHeader');
  var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || d).querySelectorAll(sel)); };

  /* ---------- الوضع الليلي ---------- */
  $$('.mode-toggle').forEach(function (btn) {
    btn.setAttribute('aria-pressed', root.classList.contains('dark') ? 'true' : 'false');
    btn.addEventListener('click', function () {
      root.classList.add('mode-switching');
      var dark = root.classList.toggle('dark');
      try { localStorage.setItem('default-mode', dark ? 'dark' : 'light'); } catch (e) {}
      var tc = d.querySelector('meta[name="theme-color"]');
      if (tc) tc.content = dark ? '#191817' : '#faf8f4';
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
      setTimeout(function () { root.classList.remove('mode-switching'); }, 60);
    });
  });

  /* ---------- البحث في الهيدر ---------- */
  var sBtn = d.querySelector('.search-toggle');
  if (sBtn) {
    sBtn.addEventListener('click', function () {
      var open = body.classList.toggle('search-open');
      sBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        body.classList.remove('nav-open');
        var inp = d.getElementById('headerSearchInput');
        if (inp) setTimeout(function () { inp.focus(); }, 30);
      }
    });
  }

  /* ---------- قائمة الجوال + القوائم الفرعية ---------- */
  var nBtn = d.querySelector('.nav-toggle');
  if (nBtn) {
    nBtn.addEventListener('click', function () {
      var open = body.classList.toggle('nav-open');
      nBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) body.classList.remove('search-open');
    });
  }
  $$('.submenu-toggle').forEach(function (b) {
    b.addEventListener('click', function () {
      var li = b.parentNode, open = li.classList.toggle('is-open');
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { body.classList.remove('nav-open', 'search-open'); }
  });

  /* ---------- الهيدر الثابت (يختفي عند النزول ويظهر عند الصعود) + زر الأعلى + شريط القراءة ---------- */
  var toTop = d.querySelector('.to-top');
  var bar = d.querySelector('.read-progress__bar');
  var entry = d.getElementById('entryContent');
  var lastY = window.pageYOffset, ticking = false;
  function onScroll() {
    var y = window.pageYOffset;
    if (header) {
      header.classList.toggle('is-scrolled', y > 8);
      var hide = y > 320 && y > lastY && !body.classList.contains('nav-open') && !body.classList.contains('search-open');
      header.classList.toggle('is-hidden', hide);
    }
    if (toTop) toTop.classList.toggle('is-visible', y > 600);
    if (bar && entry) {
      var r = entry.getBoundingClientRect();
      var total = entry.offsetHeight - window.innerHeight * 0.6;
      var p = total > 0 ? Math.min(1, Math.max(0, -r.top / total)) : 0;
      bar.style.setProperty('--progress', p.toFixed(4));
    }
    lastY = y; ticking = false;
  }
  window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();
  if (toTop) toTop.addEventListener('click', function (e) { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); });

  /* ---------- شرائح المقالات المختارة ---------- */
  $$('.hero').forEach(function (hero) {
    var slides = $$('.hero__slide', hero), bars = $$('.hero__bar', hero);
    if (slides.length < 2) return;
    var cur = 0, ms = parseInt(hero.getAttribute('data-interval'), 10) || 6000, timer = null;
    var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    function go(n) {
      cur = (n + slides.length) % slides.length;
      slides.forEach(function (s, k) { s.classList.toggle('is-active', k === cur); s.setAttribute('aria-hidden', k === cur ? 'false' : 'true'); });
      bars.forEach(function (b, k) {
        b.classList.toggle('is-active', k === cur);
        var s = b.querySelector('span'); if (s) { s.style.animation = 'none'; void s.offsetWidth; s.style.animation = ''; }
      });
      restart();
    }
    function restart() { clearTimeout(timer); if (!reduce && hero.classList.contains('is-playing') && !hero.classList.contains('is-paused')) timer = setTimeout(function () { go(cur + 1); }, ms); }
    if (reduce) hero.classList.remove('is-playing');
    bars.forEach(function (b, k) { b.addEventListener('click', function () { go(k); }); });
    $$('.hero__arrow', hero).forEach(function (a) { a.addEventListener('click', function () { go(cur + parseInt(a.getAttribute('data-dir'), 10)); }); });
    hero.addEventListener('mouseenter', function () { hero.classList.add('is-paused'); clearTimeout(timer); });
    hero.addEventListener('mouseleave', function () { hero.classList.remove('is-paused'); restart(); });
    hero.addEventListener('focusin', function () { hero.classList.add('is-paused'); clearTimeout(timer); });
    hero.addEventListener('focusout', function () { hero.classList.remove('is-paused'); restart(); });
    var sx = null;
    hero.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; }, { passive: true });
    hero.addEventListener('touchend', function (e) {
      if (sx === null) return;
      var dx = e.changedTouches[0].clientX - sx; sx = null;
      if (Math.abs(dx) > 40) { var rtl = root.dir === 'rtl'; go(cur + ((dx < 0) !== rtl ? 1 : -1)); }
    });
    restart();
  });

  /* ---------- عرض جميع الأقسام ---------- */
  $$('.sections-more__btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var grid = d.getElementById(btn.getAttribute('aria-controls'));
      if (!grid) return;
      var open = grid.classList.toggle('is-expanded');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      var l = btn.querySelector('.sections-more__label');
      if (l) l.textContent = l.getAttribute(open ? 'data-less' : 'data-more');
    });
  });

  /* ---------- نسخ الرابط + الطباعة ---------- */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var url = b.getAttribute('data-copy'), span = b.querySelector('span'), old = span ? span.textContent : '';
      var done = function () {
        b.classList.add('is-done'); if (span) span.textContent = b.getAttribute('data-done') || old;
        setTimeout(function () { b.classList.remove('is-done'); if (span) span.textContent = old; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(done, done);
      else { var t = d.createElement('textarea'); t.value = url; body.appendChild(t); t.select(); try { d.execCommand('copy'); } catch (e) {} body.removeChild(t); done(); }
    });
  });
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* ---------- روابط المحتوى الخارجية تفتح بنافذة جديدة ---------- */
  $$('.entry-content a[href^="http"]').forEach(function (a) {
    if (a.hostname && a.hostname !== location.hostname) { a.target = '_blank'; a.rel = 'noopener'; }
  });
})();
