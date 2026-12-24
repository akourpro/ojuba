/* =====================================================================
 * Ojuba Admin — حارس التنقّل بدون تحديث (يُحمَّل في <head> بعد jQuery مباشرة)
 * ---------------------------------------------------------------------
 * سكربتات الصفحات كُتبت لتحميل كامل للصفحة: تربط أحداثاً على document/window،
 * وتشغّل setInterval، وتنتظر DOMContentLoaded. عند التنقّل بدون تحديث يجب:
 *   1) إزالة ما ربطته الصفحة السابقة (وإلا تتكرر الأحداث: حذف مرتين...)
 *   2) تشغيل مستمعي DOMContentLoaded/load فوراً (فالحدث وقع مسبقاً)
 * لذلك نسجّل كل ما يُربط على document/window/body أثناء "سياق الصفحة"
 * (OJ.ctx = true) فقط — سكربتات الغلاف (الفوتر) تُحمَّل والسياق مغلق فلا تُمسّ.
 * ===================================================================== */
(function () {
  'use strict';
  var OJ = window.OJ = window.OJ || {};
  OJ.ctx = true;      // يُغلَق أول الفوتر، ويُفتح أثناء تشغيل سكربتات صفحة جديدة
  OJ.pjax = false;    // true بعد أول تنقّل بدون تحديث
  OJ.rec = [];        // [نوع, هدف, ...] لما يجب إزالته عند مغادرة الصفحة

  // سكربتات المكتبات (assets/vendor) تُحمَّل مرة واحدة: ما تربطه يبقى دائماً
  var fromVendor = function () {
    var cs = document.currentScript;
    return !!(cs && cs.src && /\/(assets\/vendor|vendor|libs)\//.test(cs.src));
  };
  var isGlobal = function (t) {
    return t === window || t === document || t === document.documentElement || t === document.body;
  };
  // يشغّل fn وسياق الصفحة مفتوح (لمستمعي ready/load المؤجّلة)
  OJ.inCtx = function (fn) {
    return function () {
      var prev = OJ.ctx; OJ.ctx = true;
      try { return fn.apply(this, arguments); } finally { OJ.ctx = prev; }
    };
  };

  /* ---------- addEventListener الأصلي ---------- */
  var origAdd = EventTarget.prototype.addEventListener;
  EventTarget.prototype.addEventListener = function (type, fn, opts) {
    if (OJ.ctx && !OJ._inJq && fn && isGlobal(this) && !fromVendor()) {
      if ((type === 'DOMContentLoaded' || type === 'load') && OJ.pjax) {
        // الحدث وقع مسبقاً في التنقّل بدون تحديث: شغّله الآن
        var self = this, f = OJ.inCtx(typeof fn === 'function' ? fn : fn.handleEvent.bind(fn));
        setTimeout(function () { try { f.call(self, new Event(type)); } catch (e) { console.error(e); } }, 0);
        return;
      }
      var wrapped = (type === 'DOMContentLoaded' || type === 'load') && typeof fn === 'function' ? OJ.inCtx(fn) : fn;
      OJ.rec.push(['n', this, type, wrapped, opts]);
      return origAdd.call(this, type, wrapped, opts);
    }
    return origAdd.call(this, type, fn, opts);
  };

  /* ---------- المؤقّتات الدورية ---------- */
  var origInterval = window.setInterval;
  window.setInterval = function () {
    var id = origInterval.apply(window, arguments);
    if (OJ.ctx && !fromVendor()) OJ.rec.push(['i', id]);
    return id;
  };

  /* ---------- jQuery: on/one على document/window/body + ready ---------- */
  var $ = window.jQuery;
  if ($ && $.fn) {
    ['on', 'one'].forEach(function (m) {
      var orig = $.fn[m];
      $.fn[m] = function () {
        if (OJ.ctx && !fromVendor()) {
          for (var i = 0; i < this.length; i++) {
            if (isGlobal(this[i])) { OJ.rec.push(['j', this, Array.prototype.slice.call(arguments)]); break; }
          }
        }
        // ربط jQuery الداخلي (addEventListener لمقبض واحد) لا يُسجَّل كحدث صفحة
        var prev = OJ._inJq; OJ._inJq = true;
        try { return orig.apply(this, arguments); } finally { OJ._inJq = prev; }
      };
    });
    var origReady = $.fn.ready;
    $.fn.ready = function (fn) {
      if (OJ.ctx && typeof fn === 'function') fn = OJ.inCtx(fn);
      return origReady.call(this, fn);
    };
  }

  /* ---------- إزالة كل ما ربطته الصفحة الحالية ---------- */
  OJ.cleanup = function () {
    var list = OJ.rec; OJ.rec = [];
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
    window.onload = null;
  };
})();
