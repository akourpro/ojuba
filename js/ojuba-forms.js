/* باني النماذج — إرسال نماذج أُعجوبة من الموقع العام (api/form).
   يُضمَّن تلقائياً مع أول نموذج في الصفحة (renderFormHtml). يربط كل <form data-ojf> مرة واحدة
   (سمة data-ojf-ready)، فيعمل بعد التنقّل بدون تحديث (js/ojuba-spa.js) وعند وجود أكثر من نموذج. */
(function () {
  function msgs(form) {
    var en = (form.querySelector('[name="_lang"]') || {}).value === 'en';
    return {
      required: en ? 'This field is required' : 'هذا الحقل مطلوب',
      email: en ? 'Enter a valid email address' : 'أدخل بريداً إلكترونياً صحيحاً',
      check: en ? 'Please check the highlighted fields' : 'راجع الحقول المحددة',
      fail: en ? 'Something went wrong — please try again' : 'حدث خطأ، حاول مرة أخرى'
    };
  }

  function clearErrors(form) {
    form.querySelectorAll('.ojf-f.is-invalid').forEach(function (f) { f.classList.remove('is-invalid'); });
    form.querySelectorAll('.ojf-err').forEach(function (e) { e.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach(function (e) { e.removeAttribute('aria-invalid'); });
  }

  function setError(form, key, text) {
    var box = form.querySelector('.ojf-f[data-key="' + key + '"]');
    if (!box) return null;
    box.classList.add('is-invalid');
    var e = box.querySelector('.ojf-err');
    if (e) e.textContent = text;
    var input = box.querySelector('input,select,textarea');
    if (input) input.setAttribute('aria-invalid', 'true');
    return input;
  }

  function showMsg(form, text, ok) {
    var m = form.querySelector('.ojf-msg');
    if (!m) return;
    m.className = 'ojf-msg ' + (ok ? 'is-ok' : 'is-bad');
    m.textContent = text || '';
  }

  /* ---------- الحقول الشرطية ---------- */
  function rawValue(form, key) {
    var box = form.querySelector('.ojf-f[data-key="' + key + '"]');
    if (!box || box.hidden) return null;
    var inputs = box.querySelectorAll('input:not([type=hidden]),select,textarea');
    if (!inputs.length) return [];
    var t = inputs[0].type;
    if (t === 'checkbox' || t === 'radio') {
      return Array.prototype.filter.call(inputs, function (i) { return i.checked; }).map(function (i) { return String(i.value); });
    }
    if (t === 'file') return inputs[0].files && inputs[0].files.length ? ['1'] : [];
    var v = String(inputs[0].value || '').trim();
    return v ? [v] : [];
  }
  function condMet(form, c) {
    var vals = rawValue(form, c.field);
    if (vals === null) return false; // الحقل المصدر مخفي
    var src = form.querySelector('.ojf-f[data-key="' + c.field + '"]');
    var isOpt = src && /ojf-t-(select|radio|checkbox)\b/.test(src.className);
    var match = vals.some(function (v) { return isOpt ? v === String(c.value) : v.toLowerCase() === String(c.value || '').toLowerCase(); });
    if (c.op === 'filled') return vals.length > 0;
    if (c.op === 'empty') return vals.length === 0;
    if (c.op === 'not') return !match;
    return match;
  }
  function applyConds(form) {
    form.querySelectorAll('.ojf-f[data-cond]').forEach(function (box) {
      var c; try { c = JSON.parse(box.getAttribute('data-cond')); } catch (e) { return; }
      var show = condMet(form, c);
      box.hidden = !show;
      box.querySelectorAll('input,select,textarea').forEach(function (i) { i.disabled = !show; });
    });
  }

  /* ---------- الخطوات ---------- */
  function stepsOf(form) { return Array.prototype.slice.call(form.querySelectorAll('.ojf-step')); }
  function hasVisible(step) { return !!step.querySelector('.ojf-f[data-key]:not([hidden])'); }
  function showStep(form, i) {
    var steps = stepsOf(form);
    if (!form.classList.contains('is-stepped')) return;
    i = Math.max(0, Math.min(i, steps.length - 1));
    form._step = i;
    steps.forEach(function (s, n) { s.classList.toggle('is-active', n === i); });
    var vis = steps.filter(hasVisible), pos = vis.indexOf(steps[i]) + 1, total = vis.length || 1;
    var last = !steps.slice(i + 1).some(hasVisible);
    var q = function (sel) { return form.querySelector(sel); };
    if (q('.ojf-prev')) q('.ojf-prev').hidden = !steps.slice(0, i).some(hasVisible);
    if (q('.ojf-next')) q('.ojf-next').hidden = last;
    if (q('.ojf-submit')) q('.ojf-submit').hidden = !last;
    var txt = q('.ojf-progress-txt'), bar = q('.ojf-progress-bar span');
    if (txt) txt.textContent = (txt.getAttribute('data-tpl') || '%1$d / %2$d').replace('%1$d', pos).replace('%2$d', total);
    if (bar) bar.style.width = Math.round(pos / total * 100) + '%';
  }
  function move(form, dir) {
    var steps = stepsOf(form), i = form._step || 0;
    do { i += dir; } while (i > 0 && i < steps.length - 1 && !hasVisible(steps[i]));
    showStep(form, i);
    var top = form.getBoundingClientRect().top + window.scrollY - 90;
    if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
    var first = steps[form._step].querySelector('.ojf-f:not([hidden]) input:not([type=hidden]),.ojf-f:not([hidden]) select,.ojf-f:not([hidden]) textarea');
    if (first) first.focus({ preventScroll: true });
  }

  /* تحقق أوّلي في المتصفح (الخادم يتحقق مجدداً دائماً) */
  function validate(form, scope) {
    var t = msgs(form), first = null, bad = false;
    (scope || form).querySelectorAll('.ojf-f[data-key]:not([hidden])').forEach(function (box) {
      var key = box.getAttribute('data-key');
      var inputs = box.querySelectorAll('input:not([type=hidden]),select,textarea');
      if (!inputs.length) return;
      var group = inputs[0].type === 'checkbox' || inputs[0].type === 'radio';
      var required = box.querySelector('[required]') || (group && box.querySelector('.ojf-req'));
      var err = null;
      if (group) {
        var any = Array.prototype.some.call(inputs, function (i) { return i.checked; });
        if (required && !any) err = t.required;
      } else {
        var el = inputs[0], v = (el.type === 'file') ? (el.files && el.files.length ? 'x' : '') : String(el.value || '').trim();
        if (required && !v) err = t.required;
        else if (v && el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) err = t.email;
      }
      if (err) { bad = true; var i = setError(form, key, err); if (!first) first = i; }
    });
    if (bad) { showMsg(form, t.check, false); if (first) first.focus(); }
    return !bad;
  }

  function bind(form) {
    if (form.hasAttribute('data-ojf-ready')) return;
    form.setAttribute('data-ojf-ready', '1');
    applyConds(form);
    if (form.classList.contains('ojf-multi') && stepsOf(form).length > 1) {
      form.classList.add('is-stepped');
      var pg = form.querySelector('.ojf-progress'); if (pg) pg.hidden = false;
      var s0 = 0; var all = stepsOf(form); while (s0 < all.length - 1 && !hasVisible(all[s0])) s0++;
      showStep(form, s0);
    }
    form.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-step]');
      if (!b) return;
      if (b.getAttribute('data-step') === 'next') {
        clearErrors(form); showMsg(form, '', true);
        if (!validate(form, stepsOf(form)[form._step || 0])) return;
        move(form, 1);
      } else move(form, -1);
    });
    var onChange = function () { applyConds(form); if (form.classList.contains('is-stepped')) showStep(form, form._step || 0); };
    form.addEventListener('change', onChange);
    form.addEventListener('input', onChange);
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      clearErrors(form);
      showMsg(form, '', true);
      if (form.classList.contains('is-stepped')) {
        // تحقق من كل الخطوات، والانتقال لأول خطوة فيها خطأ
        var steps = stepsOf(form);
        for (var n = 0; n < steps.length; n++) {
          if (!validate(form, steps[n])) { showStep(form, n); return; }
        }
      } else if (!validate(form)) return;
      var btn = form.querySelector('.ojf-btn');
      var label = btn ? btn.innerHTML : '';
      if (btn) { btn.disabled = true; btn.textContent = btn.getAttribute('data-sending') || '…'; }
      form.setAttribute('aria-busy', 'true');
      fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.status) {
            if (res.redirect) { window.location.href = res.redirect; return; }
            form.reset();
            applyConds(form);
            if (form.classList.contains('is-stepped')) showStep(form, 0);
            form.classList.add('is-sent');
            showMsg(form, res.message, true);
          } else {
            var first = null;
            if (res && res.errors) {
              Object.keys(res.errors).forEach(function (k) { var i = setError(form, k, res.errors[k]); if (!first) first = i; });
              if (first && form.classList.contains('is-stepped')) {
                var st = first.closest('.ojf-step'); var idx = stepsOf(form).indexOf(st); if (idx > -1) showStep(form, idx);
              }
            }
            showMsg(form, (res && res.message) || msgs(form).fail, false);
            if (first) first.focus();
          }
        })
        .catch(function () { showMsg(form, msgs(form).fail, false); })
        .then(function () {
          if (btn) { btn.disabled = false; btn.innerHTML = label; }
          form.removeAttribute('aria-busy');
        });
    });
    form.addEventListener('input', function (e) {
      var box = e.target.closest && e.target.closest('.ojf-f.is-invalid');
      if (box) { box.classList.remove('is-invalid'); var er = box.querySelector('.ojf-err'); if (er) er.textContent = ''; }
    });
  }

  document.querySelectorAll('form[data-ojf]').forEach(bind);
})();
