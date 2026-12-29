(function () {
  var form = document.querySelector('form.oj-post');
  var $ = window.jQuery;
  if (!form || !$ || form.hasAttribute('data-oj-seo')) return;
  form.setAttribute('data-oj-seo', '');

  var side = form.querySelector('.oj-post-side');
  if (!side) return;
  var revBox = document.getElementById('ojRevBox');
  var blogId = revBox ? parseInt(revBox.getAttribute('data-blog'), 10) || 0 : 0;
  var modeEl = form.querySelector('[data-lang-mode]');
  var mode = modeEl ? modeEl.getAttribute('data-lang-mode') : 'both';
  var hasEn = mode === 'both' && !!form.querySelector('[name="name_en"]');
  var lang = mode === 'en' ? 'en' : 'ar';

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function f(n) { return form.querySelector('[name="' + n + '"]'); }
  function html(n) {
    var el = f(n); if (!el) return '';
    if ($(el).next('.note-editor').length) { try { return $(el).summernote('code'); } catch (e) { } }
    return el.value || '';
  }
  function norm(s) {
    return String(s || '').toLowerCase()
      .replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
      .replace(/\s+/g, ' ').trim();
  }

  var box = document.createElement('div');
  box.className = 'oj-pbox oj-seo';
  box.innerHTML =
    '<div class="oj-pbox-h"><i class="mdi mdi-magnify-scan"></i> تحسين الظهور (SEO) <span class="oj-seo-score ms-auto"></span></div>' +
    (hasEn ? '<div class="oj-seo-lang btn-group btn-group-sm w-100 mb-2"><button type="button" class="btn btn-outline-secondary active" data-l="ar">العربية</button><button type="button" class="btn btn-outline-secondary" data-l="en">English</button></div>' : '') +
    '<div class="form-floating form-floating-outline mb-2"><input type="text" class="form-control" id="ojSeoKw" placeholder="مثال: تصميم المواقع" data-oj-raw><label>الكلمة المفتاحية</label></div>' +
    '<div class="oj-seo-preview"></div>' +
    '<ul class="oj-seo-list"></ul>' +
    '<button type="button" class="btn btn-sm btn-outline-primary w-100 mt-2" data-oj-links><i class="mdi mdi-link-plus"></i> اقتراح روابط داخلية</button>' +
    '<div class="oj-seo-links"></div>';
  var after = side.querySelector('.oj-pbox');
  side.insertBefore(box, after ? after.nextSibling : side.firstChild);

  var kwInput = box.querySelector('#ojSeoKw');
  function defaultKw() {
    var t = (f(lang === 'en' ? 'tags_en' : 'tags') || {}).value || '';
    return t.split(/[,،]/)[0].trim();
  }
  var kwTouched = false;
  kwInput.value = defaultKw();
  kwInput.addEventListener('input', function () { kwTouched = true; run(); });

  function check(ok, warn, text) { return { s: ok ? 'ok' : (warn ? 'warn' : 'bad'), t: text }; }

  function run() {
    if (!form.isConnected) return;
    var en = lang === 'en';
    if (!kwTouched) kwInput.value = defaultKw();
    var title = (f(en ? 'name_en' : 'name') || {}).value || '';
    var body = html(en ? 'description_en' : 'description');
    var slug = (f('slug') || {}).value || '';
    var kw = norm(kwInput.value);
    var doc = document.createElement('div'); doc.innerHTML = body;
    var text = (doc.textContent || '').replace(/\s+/g, ' ').trim();
    var words = text ? text.split(' ').length : 0;
    var firstP = '';
    var ps = doc.querySelectorAll('p');
    for (var i = 0; i < ps.length; i++) { var tx = ps[i].textContent.trim(); if (tx) { firstP = tx; break; } }
    if (!firstP) firstP = text.slice(0, 300);
    var desc = firstP.length > 158 ? firstP.slice(0, 155).replace(/\s+\S*$/, '') + '…' : firstP;
    var heads = doc.querySelectorAll('h2,h3').length;
    var imgs = doc.querySelectorAll('img'), noAlt = 0;
    imgs.forEach(function (im) { if (!(im.getAttribute('alt') || '').trim()) noAlt++; });
    var host = location.host, inLinks = 0, outLinks = 0;
    doc.querySelectorAll('a[href]').forEach(function (a) {
      var h = a.getAttribute('href') || '';
      if (/^https?:\/\//i.test(h) && h.indexOf(host) === -1) outLinks++; else if (h && h[0] !== '#') inLinks++;
    });
    var hasImage = !!form.querySelector('.oj-pbox-img') || !!((f('image') || {}).files || []).length;
    var tl = title.trim().length;
    var res = [];
    res.push(check(tl >= 30 && tl <= 65, tl > 10 && tl <= 75, 'طول العنوان ' + tl + ' حرفاً' + (tl < 30 ? ' — قصير، الأفضل 30 إلى 65' : tl > 65 ? ' — طويل، قد يُقطع في نتائج البحث' : '')));
    res.push(check(firstP.length >= 120, firstP.length >= 60, firstP.length ? 'الفقرة الأولى تُستخدم وصفاً للمقال (' + Math.min(firstP.length, 999) + ' حرفاً)' + (firstP.length < 120 ? ' — اجعلها 120 حرفاً على الأقل' : '') : 'لا توجد فقرة افتتاحية تُستخدم وصفاً'));
    res.push(check(words >= 300, words >= 150, 'عدد الكلمات ' + words + (words < 300 ? ' — المقالات الأطول من 300 كلمة تُفهرس أفضل' : '')));
    res.push(check(heads > 0 || words < 250, false, heads ? 'يحتوي ' + heads + ' عنواناً فرعياً' : 'أضف عناوين فرعية (عنوان 2) لتقسيم المحتوى'));
    res.push(check(imgs.length === 0 || noAlt === 0, false, imgs.length ? (noAlt ? noAlt + ' من ' + imgs.length + ' صور بلا نص بديل (alt)' : 'كل الصور لها نص بديل') : 'لا صور داخل المحتوى'));
    if (!imgs.length) res[res.length - 1].s = 'warn';
    res.push(check(hasImage, false, hasImage ? 'الصورة البارزة موجودة (تظهر عند المشاركة)' : 'أضف صورة بارزة لتظهر عند المشاركة'));
    res.push(check(inLinks > 0, false, inLinks ? inLinks + ' روابط داخلية' : 'لا روابط داخلية — استخدم «اقتراح روابط داخلية»'));
    res.push(check(outLinks > 0, true, outLinks ? outLinks + ' روابط لمصادر خارجية' : 'لا روابط لمصادر خارجية (اختياري)'));
    if (kw) {
      var nt = norm(title), nb = norm(text), nf = norm(firstP), ns = norm(decodeURIComponent(slug).replace(/-/g, ' '));
      var count = nb.split(kw).length - 1;
      var density = words ? (count * kw.split(' ').length / words) * 100 : 0;
      res.push(check(nt.indexOf(kw) !== -1, false, nt.indexOf(kw) !== -1 ? 'الكلمة المفتاحية في العنوان' : 'ضع الكلمة المفتاحية في العنوان'));
      res.push(check(nf.indexOf(kw) !== -1, false, nf.indexOf(kw) !== -1 ? 'الكلمة المفتاحية في الفقرة الأولى' : 'اذكر الكلمة المفتاحية في الفقرة الأولى'));
      res.push(check(!slug || ns.indexOf(kw) !== -1, true, !slug ? 'الرابط سيُنشأ من العنوان' : (ns.indexOf(kw) !== -1 ? 'الكلمة المفتاحية في الرابط' : 'الرابط لا يحتوي الكلمة المفتاحية')));
      res.push(check(density >= 0.5 && density <= 3, count > 0, 'تكررت ' + count + ' مرة (كثافة ' + density.toFixed(1) + '%)' + (density > 3 ? ' — أكثر من اللازم' : density < 0.5 ? ' — قليلة' : '')));
    }
    var pts = { ok: 1, warn: 0.5, bad: 0 }, sum = 0;
    res.forEach(function (r) { sum += pts[r.s]; });
    var score = Math.round(sum / res.length * 100);
    var cls = score >= 80 ? 'ok' : score >= 50 ? 'warn' : 'bad';
    box.querySelector('.oj-seo-score').innerHTML = '<span class="oj-seo-badge is-' + cls + '">' + score + '</span>';
    box.querySelector('.oj-seo-list').innerHTML = res.map(function (r) { return '<li class="is-' + r.s + '"><i></i><span>' + esc(r.t) + '</span></li>'; }).join('');
    box.querySelector('.oj-seo-preview').innerHTML =
      '<div class="oj-serp" dir="' + (en ? 'ltr' : 'rtl') + '"><div class="oj-serp-url">' + esc(location.host) + ' › ' + esc(decodeURIComponent(slug) || '…') + '</div>' +
      '<div class="oj-serp-t">' + esc(title || 'عنوان المقال') + '</div><div class="oj-serp-d">' + esc(desc || 'تظهر هنا الفقرة الأولى من المقال.') + '</div></div>';
  }

  var tmr = null;
  function later() { clearTimeout(tmr); tmr = setTimeout(run, 400); }
  form.addEventListener('input', later, true);
  form.addEventListener('change', later, true);
  $(form).on('summernote.change', later);
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-l]');
    if (b) {
      lang = b.getAttribute('data-l');
      box.querySelectorAll('[data-l]').forEach(function (x) { x.classList.toggle('active', x === b); });
      kwTouched = false; run();
    }
  });
  setTimeout(run, 1000);

  var lastRange = {};
  form.querySelectorAll('textarea.contents').forEach(function (ta) {
    $(ta).on('summernote.blur summernote.keyup summernote.mouseup', function () { try { $(ta).summernote('saveRange'); lastRange[ta.name] = true; } catch (e) { } });
  });
  var linksBox = box.querySelector('.oj-seo-links');
  box.querySelector('[data-oj-links]').addEventListener('click', function () {
    var en = lang === 'en';
    var q = ((f(en ? 'name_en' : 'name') || {}).value || '') + ' ' + ((f(en ? 'tags_en' : 'tags') || {}).value || '') + ' ' + kwInput.value;
    linksBox.innerHTML = '<div class="small text-muted mt-2">جارٍ البحث…</div>';
    $.ajax({ type: 'POST', url: 'api/blogs', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ action: 'link_suggest', id: blogId, q: q }), dataType: 'json' })
      .done(function (r) {
        var items = (r && r.items) || [];
        if (!items.length) { linksBox.innerHTML = '<div class="small text-muted mt-2">لم نجد محتوى قريباً. أضف كلمات دلالية أو عنواناً أوضح.</div>'; return; }
        linksBox.innerHTML = '<ul class="oj-seo-sugg">' + items.map(function (x, i) {
          return '<li><div><span class="badge bg-label-secondary">' + esc(x.type) + '</span> ' + esc(x.title) + '</div><button type="button" class="btn btn-sm btn-outline-primary" data-ins="' + i + '">إدراج</button></li>';
        }).join('') + '</ul><div class="small text-muted mt-1">ضع المؤشر في المحتوى أو حدّد كلمة، ثم اضغط «إدراج».</div>';
        linksBox._items = items;
      }).fail(function () { linksBox.innerHTML = '<div class="small text-danger mt-2">تعذّر جلب الاقتراحات.</div>'; });
  });
  linksBox.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ins]'); if (!b || !linksBox._items) return;
    var it = linksBox._items[parseInt(b.getAttribute('data-ins'), 10)];
    var ta = f(lang === 'en' ? 'description_en' : 'description');
    if (!ta) return;
    var $n = $(ta);
    try {
      if (lastRange[ta.name]) $n.summernote('restoreRange'); else $n.summernote('focus');
      var sel = window.getSelection ? String(window.getSelection()) : '';
      $n.summernote('createLink', { text: sel || it.title, url: it.url, isNewWindow: false });
      b.disabled = true; b.textContent = 'أُدرج';
      later();
    } catch (er) { }
  });
})();
