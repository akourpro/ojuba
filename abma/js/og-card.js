/**
 * توليد صور المشاركة (og:image) لصفحات الأعمال داخل المتصفح — بخطوط وألوان القالب النشط
 * (templates/<theme>/og.json). يعمل تلقائياً بصفحة "معرض الأعمال" بلوحة التحكم: يسأل
 * abma/api/og?action=pending عن البطاقات الناقصة أو القديمة، يرسمها على <canvas>، ويرفعها.
 * المتصفح يتولّى تشكيل الحروف العربية والاتجاه، لذلك الرسم هنا وليس في PHP/GD.
 */
(function () {
  'use strict';
  var W = 1200, H = 630;
  // مسار مطلق داخل لوحة التحكم (الصفحة قد تُفتح بـ /abma/portfolio أو /abma/portfolio/)
  var API = location.pathname.replace(/(\/abma\/).*$/, '$1') + 'api/og';

  function loadImg(src) {
    return new Promise(function (res) {
      if (!src) return res(null);
      var im = new Image();
      im.onload = function () { res(im); };
      im.onerror = function () { res(null); };
      im.src = src + (src.indexOf('?') > -1 ? '&' : '?') + 'og=' + Date.now();
    });
  }
  function mix(hex, other, t) {
    var p = function (h) { h = h.replace('#', ''); if (h.length === 3) h = h.split('').map(function (c) { return c + c; }).join(''); return [0, 2, 4].map(function (i) { return parseInt(h.substr(i, 2), 16); }); };
    var a = p(hex), b = p(other);
    return 'rgb(' + a.map(function (v, i) { return Math.round(v + (b[i] - v) * t); }).join(',') + ')';
  }
  function rgba(hex, a) { var h = hex.replace('#', ''); if (h.length === 3) h = h.split('').map(function (c) { return c + c; }).join(''); var n = parseInt(h, 16); return 'rgba(' + (n >> 16 & 255) + ',' + (n >> 8 & 255) + ',' + (n & 255) + ',' + a + ')'; }
  function rr(x, c, y, w, h, r) { x.beginPath(); x.moveTo(c + r, y); x.arcTo(c + w, y, c + w, y + h, r); x.arcTo(c + w, y + h, c, y + h, r); x.arcTo(c, y + h, c, y, r); x.arcTo(c, y, c + w, y, r); x.closePath(); }
  function wrap(x, text, maxW, maxLines) {
    var words = String(text || '').split(/\s+/).filter(Boolean), lines = [], cur = '';
    for (var i = 0; i < words.length; i++) {
      var t = cur ? cur + ' ' + words[i] : words[i];
      if (x.measureText(t).width > maxW && cur) {
        lines.push(cur); cur = words[i];
        if (lines.length === maxLines) { cur = ''; break; }
      } else cur = t;
    }
    if (cur && lines.length < maxLines) lines.push(cur);
    var used = lines.join(' ').split(/\s+/).length;
    if (used < words.length && lines.length) {
      var last = lines[lines.length - 1];
      while (last && x.measureText(last + '…').width > maxW) last = last.replace(/\s*\S+$/, '');
      lines[lines.length - 1] = last + '…';
    }
    return lines;
  }
  function fitFont(x, text, family, weight, size, maxW, min) {
    while (size > min) { x.font = weight + ' ' + size + 'px "' + family + '"'; if (x.measureText(text).width <= maxW) break; size -= 4; }
    return size;
  }

  async function ensureFonts(cfg) {
    var f = cfg.fonts || {};
    if (f.css && !document.querySelector('link[data-og-fonts]')) {
      var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = f.css; l.setAttribute('data-og-fonts', '1');
      document.head.appendChild(l);
      await new Promise(function (r) { l.onload = r; l.onerror = r; setTimeout(r, 4000); });
    }
    var probes = ['أبجد Abc'];
    try {
      await Promise.all([
        document.fonts.load(f.display_weight + ' 80px "' + f.display + '"', probes[0]),
        document.fonts.load(f.body_weight + ' 30px "' + f.body + '"', probes[0]),
        document.fonts.load(f.body_bold + ' 30px "' + f.body + '"', probes[0])
      ]);
    } catch (e) {}
  }

  async function render(cfg, d) {
    var C = cfg.colors, F = cfg.fonts, rtl = d.lang === 'ar';
    var cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    var x = cv.getContext('2d');
    var col = d.color || C.brand;

    // الخلفية + توهّج بلون النظام + شبكة نقاط خفيفة
    x.fillStyle = C.bg; x.fillRect(0, 0, W, H);
    var tx = rtl ? 300 : W - 300, ty = 300;
    var g = x.createRadialGradient(tx, ty, 20, tx, ty, 560);
    g.addColorStop(0, rgba(col, .34)); g.addColorStop(1, rgba(col, 0));
    x.fillStyle = g; x.fillRect(0, 0, W, H);
    var g2 = x.createRadialGradient(rtl ? W : 0, 0, 10, rtl ? W : 0, 0, 520);
    g2.addColorStop(0, rgba(C.brand, .10)); g2.addColorStop(1, rgba(C.brand, 0));
    x.fillStyle = g2; x.fillRect(0, 0, W, H);
    x.fillStyle = 'rgba(255,255,255,.055)';
    for (var gx = 15; gx < W; gx += 30) for (var gy = 15; gy < H; gy += 30) { x.beginPath(); x.arc(gx, gy, 1.1, 0, 7); x.fill(); }

    // حلقات حول المربع
    x.strokeStyle = rgba(col, .28); x.lineWidth = 1.5;
    [175, 225].forEach(function (R) { x.beginPath(); x.arc(tx, ty, R, 0, 7); x.stroke(); });

    // المربع الثلاثي الأبعاد بلون النظام
    var S = 230, X0 = tx - S / 2, Y0 = ty - S / 2, R0 = S * .24;
    x.save(); x.shadowColor = 'rgba(0,0,0,.55)'; x.shadowBlur = 50; x.shadowOffsetY = 30;
    x.fillStyle = mix(col, '#000000', .45); rr(x, X0, Y0 + 18, S, S, R0); x.fill(); x.restore();
    var fg = x.createLinearGradient(X0, Y0, X0 + S, Y0 + S);
    fg.addColorStop(0, mix(col, '#ffffff', .28)); fg.addColorStop(.5, col); fg.addColorStop(1, mix(col, '#000000', .12));
    x.fillStyle = fg; rr(x, X0, Y0, S, S, R0); x.fill();
    x.save(); rr(x, X0, Y0, S, S, R0); x.clip();
    var hl = x.createLinearGradient(0, Y0, 0, Y0 + S * .5); hl.addColorStop(0, 'rgba(255,255,255,.22)'); hl.addColorStop(1, 'rgba(255,255,255,0)');
    x.fillStyle = hl; x.fillRect(X0, Y0, S, S * .5); x.restore();
    var img = await loadImg(d.image);
    if (img) {
      // نفس منطق القالب: شعار بخلفية شفافة يُرسم بالأبيض فوق لون النظام، وصورة عادية تملأ وجه المربع
      var probe = document.createElement('canvas'); probe.width = img.width; probe.height = img.height;
      var pc = probe.getContext('2d'); pc.drawImage(img, 0, 0);
      var transparent = false;
      try {
        var pts = [[0, 0], [img.width - 1, 0], [0, img.height - 1], [img.width - 1, img.height - 1], [img.width >> 1, 1]];
        transparent = pts.some(function (q) { return pc.getImageData(q[0], q[1], 1, 1).data[3] < 20; });
      } catch (e) {}
      if (transparent) {
        pc.globalCompositeOperation = 'source-in'; pc.fillStyle = '#ffffff'; pc.fillRect(0, 0, img.width, img.height);
        var box = S * .58, k = Math.min(box / img.width, box / img.height), iw = img.width * k, ih = img.height * k;
        x.save(); x.shadowColor = 'rgba(0,0,0,.28)'; x.shadowBlur = 14; x.shadowOffsetY = 5;
        x.drawImage(probe, tx - iw / 2, ty - ih / 2, iw, ih); x.restore();
      } else {
        var kc = Math.max(S / img.width, S / img.height), cw2 = img.width * kc, ch2 = img.height * kc;
        x.save(); rr(x, X0, Y0, S, S, R0); x.clip(); x.drawImage(img, tx - cw2 / 2, ty - ch2 / 2, cw2, ch2); x.restore();
      }
    } else {
      x.fillStyle = '#fff'; x.font = F.display_weight + ' 120px "' + F.display + '"'; x.textAlign = 'center'; x.textBaseline = 'middle';
      x.fillText((d.name || '?').charAt(0), tx, ty + 6);
    }

    // النصوص
    var textW = 600, ax = rtl ? W - 80 : 80;
    x.direction = rtl ? 'rtl' : 'ltr'; x.textAlign = rtl ? 'right' : 'left'; x.textBaseline = 'alphabetic';
    var y = 150;
    if (d.category) {
      x.font = F.body_bold + ' 28px "' + F.body + '"';
      var cw = x.measureText(d.category).width + 46, cx = rtl ? ax - cw : ax;
      x.fillStyle = rgba(col, .14); rr(x, cx, y - 36, cw, 50, 25); x.fill();
      x.strokeStyle = rgba(col, .55); x.lineWidth = 1.5; rr(x, cx, y - 36, cw, 50, 25); x.stroke();
      x.fillStyle = mix(col, '#ffffff', .35); x.fillText(d.category, rtl ? ax - 23 : ax + 23, y - 2);
      y += 100;
    } else y += 50;
    var ns = fitFont(x, d.name, F.display, F.display_weight, 112, textW, 60);
    x.fillStyle = C.text; x.font = F.display_weight + ' ' + ns + 'px "' + F.display + '"';
    x.fillText(d.name, ax, y + ns * .55);
    y += ns * .55 + 62;
    if (d.lead) {
      x.font = F.body_weight + ' 31px "' + F.body + '"'; x.fillStyle = C.muted;
      wrap(x, d.lead, textW, 3).forEach(function (ln) { x.fillText(ln, ax, y); y += 48; });
    }

    // التذييل: شعار الموقع + النطاق، وشريط سفلي بلون النظام
    var logo = await loadImg(d.logo), fy = H - 62;
    x.strokeStyle = C.line; x.lineWidth = 1; x.beginPath(); x.moveTo(rtl ? W - 80 - textW : 80, fy - 46); x.lineTo(rtl ? W - 80 : 80 + textW, fy - 46); x.stroke();
    var lx = ax;
    if (logo) {
      var lh = 40, lw = logo.width * (lh / logo.height);
      x.drawImage(logo, rtl ? ax - lw : ax, fy - lh + 8, lw, lh);
      lx = rtl ? ax - lw - 24 : ax + lw + 24;
    } else if (d.site_name) {
      x.font = F.display_weight + ' 34px "' + F.display + '"'; x.fillStyle = C.brand; x.fillText(d.site_name, ax, fy);
      lx = rtl ? ax - x.measureText(d.site_name).width - 24 : ax + x.measureText(d.site_name).width + 24;
    }
    if (d.domain) {
      x.direction = 'ltr'; x.textAlign = rtl ? 'right' : 'left';
      x.font = F.body_weight + ' 24px "' + F.body + '"'; x.fillStyle = C.muted; x.fillText(d.domain, lx, fy - 2);
    }
    var bar = x.createLinearGradient(0, 0, W, 0);
    bar.addColorStop(rtl ? 1 : 0, col); bar.addColorStop(rtl ? 0 : 1, C.brand);
    x.fillStyle = bar; x.fillRect(0, H - 8, W, 8);

    return await new Promise(function (r) { cv.toBlob(r, 'image/png'); });
  }

  // ── تخطيط "cv" (قالب akour): نص التعريف بجانب لقطة شاشة داخل إطار متصفح ──────────
  async function renderCV(cfg, d) {
    var C = cfg.colors, F = cfg.fonts, rtl = d.lang === 'ar';
    var MONO = F.mono || 'IBM Plex Mono', GOLD = C.brand, col = d.color || GOLD;
    try { await document.fonts.load('500 20px "' + MONO + '"', 'a'); } catch (e) {}
    var cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    var x = cv.getContext('2d');
    var pad = 72, tw = 500;
    var fw = 620, fh = 430, fy = 100, fx = rtl ? -50 : W - fw + 50;
    var vcx = fx + fw / 2, vcy = fy + fh / 2;

    // خلفية + شبكة خطوط تتلاشى + توهّجان
    x.fillStyle = C.bg; x.fillRect(0, 0, W, H);
    x.strokeStyle = 'rgba(255,255,255,.045)'; x.lineWidth = 1;
    for (var gx = 0.5; gx < W; gx += 44) { x.beginPath(); x.moveTo(gx, 0); x.lineTo(gx, H); x.stroke(); }
    for (var gy = 0.5; gy < H; gy += 44) { x.beginPath(); x.moveTo(0, gy); x.lineTo(W, gy); x.stroke(); }
    var vg = x.createRadialGradient(W / 2, H * .35, 120, W / 2, H * .35, 760);
    vg.addColorStop(0, rgba(C.bg, 0)); vg.addColorStop(1, rgba(C.bg, 1));
    x.fillStyle = vg; x.fillRect(0, 0, W, H);
    var g = x.createRadialGradient(vcx, vcy, 30, vcx, vcy, 560);
    g.addColorStop(0, rgba(col, .30)); g.addColorStop(1, rgba(col, 0));
    x.fillStyle = g; x.fillRect(0, 0, W, H);
    var g2 = x.createRadialGradient(rtl ? W : 0, 0, 10, rtl ? W : 0, 0, 560);
    g2.addColorStop(0, rgba(GOLD, .12)); g2.addColorStop(1, rgba(GOLD, 0));
    x.fillStyle = g2; x.fillRect(0, 0, W, H);

    // إطار المتصفح
    x.save(); x.shadowColor = 'rgba(0,0,0,.6)'; x.shadowBlur = 60; x.shadowOffsetY = 30;
    x.fillStyle = C.surface; rr(x, fx, fy, fw, fh, 18); x.fill(); x.restore();
    x.save(); rr(x, fx, fy, fw, fh, 18); x.clip();
    x.fillStyle = '#121417'; x.fillRect(fx, fy, fw, 44);
    ['#ff5f57', '#febc2e', '#28c840'].forEach(function (c, i) { x.fillStyle = c; x.beginPath(); x.arc(rtl ? fx + fw - 26 - i * 20 : fx + 26 + i * 20, fy + 22, 6, 0, 7); x.fill(); });
    var pill = d.link || d.domain || '';
    x.font = '500 15px "' + MONO + '"'; x.direction = 'ltr'; x.textAlign = 'left'; x.textBaseline = 'middle';
    var pw = Math.min(fw - 200, x.measureText(pill).width + 44), px = rtl ? fx + fw - 100 - pw : fx + 100;
    x.fillStyle = 'rgba(255,255,255,.06)'; rr(x, px, fy + 10, pw, 24, 12); x.fill();
    x.fillStyle = '#a7a39a'; x.fillText(pill, px + 22, fy + 23);
    var cx0 = fx, cy0 = fy + 44, cw = fw, ch = fh - 44;
    var shot = await loadImg(d.shot);
    if (shot) {
      var k = cw / shot.width; if (shot.height * k < ch) k = ch / shot.height;
      var dw = shot.width * k, dh = shot.height * k;
      x.drawImage(shot, rtl ? cx0 + cw - dw : cx0, cy0, dw, dh);
      var sh = x.createLinearGradient(0, cy0, 0, cy0 + 26); sh.addColorStop(0, 'rgba(0,0,0,.28)'); sh.addColorStop(1, 'rgba(0,0,0,0)');
      x.fillStyle = sh; x.fillRect(cx0, cy0, cw, 26);
    } else {
      // لا توجد لقطة: بطاقة كود بأسلوب القالب
      x.fillStyle = '#0b0c0e'; x.fillRect(cx0, cy0, cw, ch);
      x.font = '500 23px "' + MONO + '"'; x.textBaseline = 'alphabetic'; x.direction = 'ltr'; x.textAlign = 'left';
      var lines = [
        [['<?php', '#e3a6ff']], [],
        [['$project', '#8ec5ff'], [' = [', '#e8e5dc']],
        [["    'name'", '#a5d6a7'], ['  => ', GOLD], ["'" + d.name + "'", '#a5d6a7'], [',', '#e8e5dc']],
        [["    'type'", '#a5d6a7'], ['  => ', GOLD], ["'" + (d.category || 'project') + "'", '#a5d6a7'], [',', '#e8e5dc']],
        [["    'by'", '#a5d6a7'], ['    => ', GOLD], ["'" + (d.site_name || '') + "'", '#a5d6a7'], [',', '#e8e5dc']],
        [['];', '#e8e5dc']]
      ];
      var ly = cy0 + 58;
      lines.forEach(function (ln, i) {
        var lx = cx0 + 34;
        x.fillStyle = '#3f434a'; x.fillText(String(i + 1), lx, ly); lx += 40;
        ln.forEach(function (seg) { x.font = /[\u0600-\u06FF]/.test(seg[0]) ? F.body_weight + ' 23px "' + F.body + '"' : '500 23px "' + MONO + '"'; x.fillStyle = seg[1]; x.fillText(seg[0], lx, ly); lx += x.measureText(seg[0]).width; });
        ly += 44;
      });
      x.fillStyle = GOLD; x.fillRect(cx0 + 74, ly - 34, 11, 26);
    }
    x.restore();
    x.strokeStyle = 'rgba(255,255,255,.09)'; x.lineWidth = 1; rr(x, fx + .5, fy + .5, fw - 1, fh - 1, 18); x.stroke();

    // شعار العمل كبلاطة فوق زاوية الإطار
    var logo = await loadImg(d.image);
    if (logo) {
      var T = 104, tx = rtl ? fx + fw - T - 34 : fx - 0 + 34, ty = fy + fh - T / 2;
      tx = rtl ? Math.min(fx + fw - T + 30, W - pad - tw - T - 30) : Math.max(fx - 30, pad + tw + 30);
      x.save(); x.shadowColor = 'rgba(0,0,0,.5)'; x.shadowBlur = 30; x.shadowOffsetY = 14;
      x.fillStyle = col; rr(x, tx, ty, T, T, 26); x.fill(); x.restore();
      x.save(); rr(x, tx, ty, T, T, 26); x.clip();
      var lk = Math.max(T / logo.width, T / logo.height);
      x.drawImage(logo, tx + (T - logo.width * lk) / 2, ty + (T - logo.height * lk) / 2, logo.width * lk, logo.height * lk); x.restore();
      x.strokeStyle = 'rgba(255,255,255,.18)'; rr(x, tx + .5, ty + .5, T - 1, T - 1, 26); x.stroke();
    }

    // عمود النص
    var ax = rtl ? W - pad : pad, end = rtl ? W - pad - tw : pad + tw;
    x.textBaseline = 'alphabetic';
    x.direction = 'ltr'; x.textAlign = rtl ? 'right' : 'left';
    x.font = '500 20px "' + MONO + '"'; x.fillStyle = GOLD;
    x.fillText('~/portfolio', ax, 112);
    x.direction = rtl ? 'rtl' : 'ltr';
    var y = 150;
    if (d.category) {
      x.font = F.body_bold + ' 21px "' + F.body + '"';
      var cw2 = x.measureText(d.category).width + 36, chx = rtl ? ax - cw2 : ax;
      x.fillStyle = rgba(col, .16); rr(x, chx, y, cw2, 40, 20); x.fill();
      x.strokeStyle = rgba(col, .6); x.lineWidth = 1.2; rr(x, chx, y, cw2, 40, 20); x.stroke();
      x.fillStyle = mix(col, '#ffffff', .45); x.textBaseline = 'middle'; x.fillText(d.category, rtl ? ax - 18 : ax + 18, y + 21);
      x.textBaseline = 'alphabetic'; y += 40;
    }
    var ns = fitFont(x, d.name, F.display, F.display_weight, 80, tw, 52), nameLines = [d.name];
    x.font = F.display_weight + ' ' + ns + 'px "' + F.display + '"';
    if (x.measureText(d.name).width > tw) { nameLines = wrap(x, d.name, tw, 2); }
    x.fillStyle = C.text; y += 26;
    nameLines.forEach(function (ln) { y += ns * 1.08; x.fillText(ln, ax, y); });
    var lead = String(d.lead || '').replace(new RegExp('^' + String(d.name || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*[—–-]\\s*'), '');
    if (lead) {
      y += 22;
      x.font = F.body_weight + ' 25px "' + F.body + '"'; x.fillStyle = C.muted;
      wrap(x, lead, tw, nameLines.length > 1 ? 2 : 3).forEach(function (ln) { y += 40; x.fillText(ln, ax, y); });
    }

    // التذييل: هوية صاحب السيرة + النطاق
    var fyy = H - 78;
    x.strokeStyle = C.line; x.lineWidth = 1; x.beginPath(); x.moveTo(rtl ? end : ax, fyy - 34); x.lineTo(rtl ? ax : end, fyy - 34); x.stroke();
    var mr = 24, mcx = rtl ? ax - mr : ax + mr;
    var mg = x.createLinearGradient(mcx - mr, fyy - mr, mcx + mr, fyy + mr); mg.addColorStop(0, mix(GOLD, '#ffffff', .25)); mg.addColorStop(1, GOLD);
    x.fillStyle = mg; x.beginPath(); x.arc(mcx, fyy + 6, mr, 0, 7); x.fill();
    x.fillStyle = '#1a1408'; x.font = F.display_weight + ' 24px "' + F.display + '"'; x.textAlign = 'center'; x.textBaseline = 'middle';
    x.fillText((d.site_name || '?').charAt(0), mcx, fyy + 8);
    x.textAlign = rtl ? 'right' : 'left'; x.textBaseline = 'alphabetic';
    var nx = rtl ? ax - mr * 2 - 16 : ax + mr * 2 + 16;
    x.fillStyle = C.text; x.font = F.body_bold + ' 22px "' + F.body + '"'; x.fillText(d.site_name || '', nx, fyy + (d.byline ? 2 : 14));
    if (d.byline) { x.fillStyle = C.muted; x.font = F.body_weight + ' 17px "' + F.body + '"'; x.fillText(d.byline, nx, fyy + 28); }

    var bar = x.createLinearGradient(0, 0, W, 0);
    bar.addColorStop(rtl ? 1 : 0, GOLD); bar.addColorStop(rtl ? 0 : 1, col);
    x.fillStyle = bar; x.fillRect(0, H - 6, W, 6);
    return await new Promise(function (r) { cv.toBlob(r, 'image/png'); });
  }

  async function run(opts) {
    opts = opts || {};
    var res = await fetch(API + '?action=pending' + (opts.force ? '&force=1' : ''), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return null; });
    if (!res || !res.status || !res.items.length) return { done: 0, total: 0 };
    await ensureFonts(res.config);
    var token = (document.querySelector('meta[name="_csrf"]') || {}).content || '', done = 0;
    for (var i = 0; i < res.items.length; i++) {
      var it = res.items[i];
      try {
        var blob = await (it.data.layout === 'cv' ? renderCV : render)(res.config, it.data);
        var fd = new FormData();
        fd.append('action', 'save'); fd.append('id', it.id); fd.append('lang', it.data.lang); fd.append('hash', it.hash);
        fd.append('file', blob, 'og.png');
        var ok = await fetch(API, { method: 'POST', body: fd, headers: { '_csrf': token, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); });
        if (ok && ok.status) done++;
        if (opts.onProgress) opts.onProgress(i + 1, res.items.length);
      } catch (e) { if (window.console) console.warn('og-card', e); }
    }
    return { done: done, total: res.items.length };
  }

  window.OjubaOgCards = { run: run, render: render, renderCV: renderCV };
  // تشغيل تلقائي صامت بصفحة معرض الأعمال (بعد أي حفظ يعود المستخدم إليها)
  if (document.querySelector('[data-og-autorun]')) {
    run().then(function (r) {
      var el = document.querySelector('[data-og-status]');
      if (el && r.total) el.textContent = 'تم تحديث ' + r.done + ' من ' + r.total + ' صورة مشاركة';
    });
  }
})();
