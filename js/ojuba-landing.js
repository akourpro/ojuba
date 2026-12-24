/* صفحات الهبوط — العدّاد التنازلي وإخفاء الزر الثابت عند ظهور النموذج. يعمل أكثر من مرة بأمان (data-ready). */
(function () {
  document.querySelectorAll('.ojl-count[data-until]').forEach(function (box) {
    if (box.hasAttribute('data-ready')) return;
    box.setAttribute('data-ready', '1');
    var until = +box.getAttribute('data-until');
    if (!until) return;
    var pad = function (n) { return n < 10 ? '0' + n : String(n); };
    var timer;
    function tick() {
      var left = Math.max(0, until - Date.now());
      if (!left) {
        clearInterval(timer);
        var t = box.getAttribute('data-ended');
        if (t) { box.textContent = t; box.classList.add('is-ended'); }
        return;
      }
      var s = Math.floor(left / 1000);
      var v = { d: Math.floor(s / 86400), h: Math.floor(s % 86400 / 3600), m: Math.floor(s % 3600 / 60), s: s % 60 };
      Object.keys(v).forEach(function (k) { var el = box.querySelector('[data-u="' + k + '"]'); if (el) el.textContent = pad(v[k]); });
    }
    tick();
    timer = setInterval(tick, 1000);
  });

  var sticky = document.querySelector('.ojl-sticky');
  if (sticky && 'IntersectionObserver' in window) {
    var targets = document.querySelectorAll('.ojl-form, .ojl-cta, .ojl-foot');
    var seen = new Set();
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) seen.add(e.target); else seen.delete(e.target); });
      sticky.classList.toggle('is-off', seen.size > 0);
    }, { threshold: 0.15 });
    targets.forEach(function (t) { io.observe(t); });
  }
})();
