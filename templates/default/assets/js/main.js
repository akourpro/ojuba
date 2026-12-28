(function () {
    'use strict';
    var d = document, root = d.documentElement, body = d.body;
    var $ = function (s, c) { return (c || d).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); };

    var header = $('#siteHeader'), toTop = $('.nq-top'), bar = $('.nq-progress span'), entry = $('#entryContent');
    function onScroll() {
        var y = window.scrollY || 0;
        if (header) header.classList.toggle('is-scrolled', y > 10);
        if (toTop) toTop.classList.toggle('is-visible', y > 600);
        if (bar && entry) {
            var r = entry.getBoundingClientRect(), h = entry.offsetHeight - window.innerHeight * .6;
            var p = h > 0 ? Math.min(1, Math.max(0, -r.top / h)) : 0;
            bar.style.transform = 'scaleX(' + p + ')';
        }
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    if (toTop) toTop.addEventListener('click', function (e) { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); });

    var mode = $('.nq-mode');
    function syncMode() {
        var dark = root.classList.contains('dark');
        if (mode) mode.setAttribute('aria-pressed', dark ? 'true' : 'false');
        var tc = $('meta[name="theme-color"]'); if (tc) tc.content = dark ? '#0e1526' : '#f6f2ea';
    }
    if (mode) mode.addEventListener('click', function () {
        root.classList.toggle('dark');
        try { localStorage.setItem('naqsh-mode', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) {}
        syncMode();
    });
    syncMode();

    var burger = $('.nq-burger'), nav = $('#mainNav');
    function closeNav() {
        if (!nav) return;
        nav.classList.remove('is-open'); body.classList.remove('nav-open');
        if (burger) burger.setAttribute('aria-expanded', 'false');
    }
    if (burger && nav) {
        burger.addEventListener('click', function () {
            var open = !nav.classList.contains('is-open');
            nav.classList.toggle('is-open', open); body.classList.toggle('nav-open', open);
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        d.addEventListener('click', function (e) {
            if (body.classList.contains('nav-open') && !nav.contains(e.target) && !burger.contains(e.target)) closeNav();
        });
    }
    d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeNav(); closeSearch(); } });

    $$('.nq-sub-toggle').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var li = btn.parentNode, open = !li.classList.contains('is-open');
            $$('.nq-menu > li.is-open').forEach(function (x) { if (x !== li) { x.classList.remove('is-open'); var b = $('.nq-sub-toggle', x); if (b) b.setAttribute('aria-expanded', 'false'); } });
            li.classList.toggle('is-open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    var sBtn = $('.nq-search-toggle'), sBox = $('#headerSearch');
    function closeSearch() { if (sBox) { sBox.classList.remove('is-open'); if (sBtn) sBtn.setAttribute('aria-expanded', 'false'); } }
    if (sBtn && sBox) sBtn.addEventListener('click', function () {
        var open = !sBox.classList.contains('is-open');
        sBox.classList.toggle('is-open', open); sBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var inp = $('input', sBox); if (inp) setTimeout(function () { inp.focus(); }, 30); }
    });

    $$('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var url = b.getAttribute('data-copy'), lbl = $('span', b), old = lbl ? lbl.textContent : '';
            var done = function () { b.classList.add('is-done'); if (lbl) lbl.textContent = b.getAttribute('data-done') || old; setTimeout(function () { b.classList.remove('is-done'); if (lbl) lbl.textContent = old; }, 1800); };
            if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, done); else { var t = d.createElement('textarea'); t.value = url; body.appendChild(t); t.select(); try { d.execCommand('copy'); } catch (e) {} body.removeChild(t); done(); }
        });
    });
    $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

    function countUp(el) {
        var target = parseFloat(String(el.getAttribute('data-count')).replace(/[^\d.]/g, ''));
        if (!target || isNaN(target)) return;
        var dec = (String(target).split('.')[1] || '').length, start = null, dur = 1400;
        var step = function (t) { if (!start) start = t; var p = Math.min(1, (t - start) / dur), v = target * (1 - Math.pow(1 - p, 3)); el.textContent = v.toFixed(dec); if (p < 1) requestAnimationFrame(step); };
        requestAnimationFrame(step);
    }

    var items = $$('.reveal'), nums = $$('[data-count]');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in-view'); io.unobserve(e.target); } });
        }, { rootMargin: '0px 0px -8% 0px', threshold: .08 });
        items.forEach(function (el, i) { el.style.transitionDelay = (i % 3) * 80 + 'ms'; io.observe(el); });
        var io2 = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { countUp(e.target); io2.unobserve(e.target); } });
        }, { threshold: .4 });
        nums.forEach(function (el) { io2.observe(el); });
    } else {
        items.forEach(function (el) { el.classList.add('in-view'); });
    }
    setTimeout(function () { $$('.reveal:not(.in-view)').forEach(function (el) { el.classList.add('in-view'); }); }, 3500);

})();
