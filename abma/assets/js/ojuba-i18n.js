(function () {
  'use strict';
  if (window.ojI18nReady) return;
  window.ojI18nReady = true;
  var D = window.OJ_I18N || {};
  var AR = /[\u0600-\u06FF]/;
  var norm = function (s) { return String(s).replace(/\s+/g, ' ').trim(); };
  var dict = {}, tpl = {};
  var NUM = /\d+(?:[.,:]\d+)*/g;
  Object.keys(D).forEach(function (k) { var n = norm(k); dict[n] = D[k]; if (n.indexOf('#') > -1) tpl[n] = D[k]; });

  var SLOT = /«([^»]{1,80})»|\d+(?:[.,:]\d+)*/g;
  function byTpl(core) {
    var vals = [];
    var k = core.replace(SLOT, function (m0, q) { vals.push(q != null ? (dict[norm(q)] != null ? dict[norm(q)] : q) : m0); return q != null ? '«#»' : '#'; });
    if (!vals.length || tpl[k] == null) return null;
    var i = 0;
    return tpl[k].replace(/#/g, function () { return vals[i++] || ''; });
  }

  var RUN = /[\u0621-\u064A\u064B-\u065F\u0640\u0670-\u06D3][\u0621-\u064A\u064B-\u065F\u0640\u0670-\u06D3\s\/]*[\u0621-\u064A\u064B-\u065F\u0640\u0670-\u06D3]|[\u0621-\u064A\u064B-\u065F\u0640\u0670-\u06D3]/g;
  function t(text) {
    if (text == null) return text;
    text = String(text);
    if (!AR.test(text)) return text;
    var m = /^(\s*)([\s\S]*?)(\s*)$/.exec(text);
    var core = norm(m[2]);
    if (dict[core] != null) return m[1] + dict[core] + m[3];
    var p = /^([\s\-–—|·•:,،*]*)([\s\S]*?)([\s\-–—|·•:,،*]*)$/.exec(core);
    if (p && p[2] && dict[p[2]] != null) return m[1] + p[1] + dict[p[2]] + p[3] + m[3];
    var tp = byTpl(core);
    if (tp != null) return m[1] + tp + m[3];
    if (/ [—·|] /.test(core)) return m[1] + core.split(/( [—·|] )/).map(function (seg, i) { return i % 2 ? seg : t(seg); }).join('') + m[3];
    var out = core.replace(RUN, function (r) {
      var k = norm(r);
      if (dict[k] != null) return dict[k];
      return r;
    });
    return m[1] + out + m[3];
  }
  window.ojT = t;

  var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, NOSCRIPT: 1, CODE: 1, PRE: 1 };
  function skipped(el) {
    for (var e = el; e && e.nodeType === 1; e = e.parentNode) {
      if (SKIP[e.nodeName]) return true;
      if (e.isContentEditable || (e.hasAttribute && e.hasAttribute('data-oj-noi18n'))) return true;
      if (e.classList && (e.classList.contains('note-editable') || e.classList.contains('ojfb-pv-frame'))) return true;
    }
    return false;
  }
  var ATTRS = ['placeholder', 'title', 'aria-label', 'alt', 'data-bs-original-title', 'data-original-title'];
  function doAttrs(el) {
    if (!el.getAttribute) return;
    for (var i = 0; i < ATTRS.length; i++) {
      var v = el.getAttribute(ATTRS[i]);
      if (v && AR.test(v)) { var n = t(v); if (n !== v) el.setAttribute(ATTRS[i], n); }
    }
    if (el.nodeName === 'INPUT' && /^(submit|button|reset)$/i.test(el.type) && AR.test(el.value)) {
      var nv = t(el.value); if (nv !== el.value) el.value = nv;
    }
  }
  function doText(node) {
    var v = node.nodeValue;
    if (!v || !AR.test(v)) return;
    if (skipped(node.parentNode)) return;
    var n = t(v);
    if (n !== v) node.nodeValue = n;
  }
  function walk(root) {
    if (!root) return;
    if (root.nodeType === 3) { doText(root); return; }
    if (root.nodeType !== 1 && root.nodeType !== 9 && root.nodeType !== 11) return;
    if (root.nodeType === 1) { if (skipped(root)) return; doAttrs(root); }
    var tw = document.createTreeWalker(root, 5, null);
    var n;
    while ((n = tw.nextNode())) {
      if (n.nodeType === 3) doText(n);
      else if (!skipped(n)) doAttrs(n);
    }
  }
  window.ojI18nWalk = walk;

  var pending = [], sched = false;
  function flush() {
    sched = false;
    var list = pending; pending = [];
    for (var i = 0; i < list.length; i++) {
      var r = list[i];
      if (r.type === 'characterData') doText(r.target);
      else if (r.type === 'attributes') { if (!skipped(r.target)) doAttrs(r.target); }
      else for (var j = 0; j < r.addedNodes.length; j++) walk(r.addedNodes[j]);
    }
  }
  var mo = new MutationObserver(function (recs) {
    for (var i = 0; i < recs.length; i++) pending.push(recs[i]);
    if (!sched) { sched = true; if (window.queueMicrotask) window.queueMicrotask(flush); else setTimeout(flush, 0); }
  });
  function start() {
    walk(document.body);
    if (document.title && AR.test(document.title)) document.title = t(document.title);
    mo.observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS.concat(['value']) });
  }
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);

  ['alert', 'confirm', 'prompt'].forEach(function (fn) {
    var orig = window[fn];
    if (typeof orig !== 'function') return;
    window[fn] = function (msg) {
      var a = Array.prototype.slice.call(arguments);
      if (a.length) a[0] = t(a[0]);
      return orig.apply(window, a);
    };
  });

  function wrapSwal() {
    if (!window.Swal || window.Swal.__ojI18n || typeof window.Swal.fire !== 'function') return;
    var f = window.Swal.fire;
    window.Swal.fire = function () {
      var a = Array.prototype.slice.call(arguments);
      if (a[0] && typeof a[0] === 'object') {
        var o = Object.assign({}, a[0]);
        ['title', 'text', 'confirmButtonText', 'cancelButtonText', 'denyButtonText', 'inputPlaceholder', 'footer', 'titleText'].forEach(function (k) { if (typeof o[k] === 'string') o[k] = t(o[k]); });
        a[0] = o;
      } else {
        for (var i = 0; i < a.length; i++) if (typeof a[i] === 'string') a[i] = t(a[i]);
      }
      return f.apply(this, a);
    };
    window.Swal.__ojI18n = true;
  }
  wrapSwal();
  document.addEventListener('DOMContentLoaded', wrapSwal);
  window.addEventListener('load', wrapSwal);
  document.addEventListener('oj:page', function () { wrapSwal(); walk(document.body); });
})();
