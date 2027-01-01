(function () {
  if (window.OJMarket) return;
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var norm = function (s) {
    return String(s || '').toLowerCase().replace(/[\u064B-\u065F\u0670]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه');
  };
  var top = function (list, key, n) {
    return list.slice().sort(function (a, b) { return key === 'updated' ? String(b.updated || '').localeCompare(String(a.updated || '')) : (b[key] || 0) - (a[key] || 0); }).slice(0, n);
  };

  function view(o) {
    var p = o.p, st = o.st, all = o.items || [];
    var counts = {};
    all.forEach(function (it) { var k = o.catOf(it); counts[k] = (counts[k] || 0) + 1; });
    var q = norm(st.q).trim(), words = q ? q.split(/\s+/) : [];
    var fil = (o.filters || []).filter(function (x) { return x[0] === st.f; })[0];
    var list = all.filter(function (it) {
      if (st.cat && o.catOf(it) !== st.cat) return false;
      if (st.sub && (it.subcategory || '') !== st.sub) return false;
      if (fil && fil[2] && !fil[2](it)) return false;
      if (!words.length) return true;
      var hay = norm([it.name, it.slug, it.description, it.author, (o.cats.filter(function (c) { return c.key === o.catOf(it); })[0] || {}).label].join(' '));
      return words.every(function (w) { return hay.indexOf(w) > -1; });
    });

    var side = '<aside class="oj-mk-side"><div class="oj-mk-search"><i class="mdi mdi-magnify"></i><input type="search" id="' + p + 'Q" placeholder="ابحث في ' + esc(o.noun[1]) + '…" value="' + esc(st.q) + '" aria-label="بحث"></div>' +
      '<nav class="oj-mk-cats" aria-label="التصنيفات"><div class="oj-mk-cap">التصنيفات</div>' +
      '<button type="button" class="oj-mk-cat' + (!st.cat ? ' is-on' : '') + '" data-' + p + '-cat=""><i class="mdi mdi-view-grid-outline"></i><span>الكل</span><b>' + all.length + '</b></button>' +
      o.cats.filter(function (c) { return counts[c.key]; }).map(function (c) {
        var html = '<button type="button" class="oj-mk-cat' + (st.cat === c.key && !st.sub ? ' is-on' : (st.cat === c.key ? ' is-open' : '')) + '" data-' + p + '-cat="' + esc(c.key) + '"><i class="mdi ' + esc(c.icon) + '"></i><span>' + esc(c.label) + '</span><b>' + counts[c.key] + '</b></button>';
        if (st.cat === c.key && (c.subs || []).length) {
          var sc = {};
          all.forEach(function (it) { if (o.catOf(it) === c.key && it.subcategory) sc[it.subcategory] = (sc[it.subcategory] || 0) + 1; });
          var subs = c.subs.filter(function (x) { return sc[x.key]; });
          if (subs.length > 1) {
            html += '<div class="oj-mk-subs">' + subs.map(function (x) {
              return '<button type="button" class="oj-mk-sub' + (st.sub === x.key ? ' is-on' : '') + '" data-' + p + '-sub="' + esc(x.key) + '"><span>' + esc(x.label) + '</span><b>' + sc[x.key] + '</b></button>';
            }).join('') + '</div>';
          }
        }
        return html;
      }).join('') + '</nav></aside>';

    var seg = '<div class="oj-mk-seg" role="group" aria-label="الحالة">' + (o.filters || []).map(function (x) {
      var n = x[2] ? all.filter(x[2]).length : all.length;
      if (x[0] && !n && st.f !== x[0]) return '';
      return '<button type="button" class="' + (st.f === x[0] ? 'is-on' : '') + '" data-' + p + '-f="' + esc(x[0]) + '">' + esc(x[1]) + (x[0] ? ' <b>' + n + '</b>' : '') + '</button>';
    }).join('') + '</div>';

    var main = '<section class="oj-mk-main"><div class="oj-mk-bar">' + seg + (o.toolbar || '') + '</div>';
    var browsing = !st.cat && !st.f && !q;
    if (browsing && all.length > 6) {
      (o.shelves || []).forEach(function (s) {
        if (!s[2] || !s[2].length) return;
        main += '<div class="oj-mk-shelf"><h6 class="oj-mk-h"><i class="mdi ' + esc(s[1]) + '"></i> ' + esc(s[0]) + '</h6><div class="oj-mk-grid">' + s[2].map(o.card).join('') + '</div></div>';
      });
      main += '<h6 class="oj-mk-h"><i class="mdi mdi-view-grid-outline"></i> كل ' + esc(o.noun[1]) + ' <span>' + all.length + '</span></h6>';
    } else if (st.cat || q || st.f) {
      var c = o.cats.filter(function (x) { return x.key === st.cat; })[0];
      var sl = c && st.sub ? ((c.subs || []).filter(function (x) { return x.key === st.sub; })[0] || {}).label : '';
      main += '<h6 class="oj-mk-h">' + (c ? '<i class="mdi ' + esc(c.icon) + '"></i> ' + esc(c.label) + (sl ? ' <i class="mdi mdi-chevron-left"></i> ' + esc(sl) : '') : '<i class="mdi mdi-filter-outline"></i> النتائج') + ' <span>' + list.length + '</span>' +
        '<button type="button" class="oj-mk-clear" data-' + p + '-clear>مسح التصفية</button></h6>';
    }
    main += list.length ? '<div class="oj-mk-grid">' + list.map(o.card).join('') + '</div>'
      : '<div class="oj-mk-empty"><i class="mdi mdi-magnify-close"></i><p>' + (all.length ? 'لا توجد نتائج تطابق اختيارك.' : 'لا يوجد شيء منشور في المتجر بعد.') + '</p>' +
        (all.length ? '<button type="button" class="btn btn-sm btn-outline-secondary" data-' + p + '-clear>مسح التصفية</button>' : '') + '</div>';
    main += '</section>';
    return '<div class="oj-mk">' + side + main + '</div>';
  }

  function badge(b) {
    return b ? '<span class="oj-mk-badge is-' + b[1] + '"' + (b[2] ? ' title="' + esc(b[2]) + '"' : '') + '>' + esc(b[0]) + '</span>' : '';
  }

  window.OJMarket = { esc: esc, view: view, badge: badge, top: top, norm: norm };
})();
