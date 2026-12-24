/* باني النماذج — لوحة التحكم: قائمة النماذج، الباني، صفحة الردود.
   يعمل بعد كل تنقّل PJAX (يُعاد تحميل الملف مع الصفحة ويُنفَّذ داخل كتلة معزولة). */
(function () {
  var $ = window.jQuery;
  var csrf = function () { return $('meta[name="_csrf"]').attr('content'); };
  var api = function (payload) {
    return $.ajax({
      type: 'POST', url: 'api/forms', dataType: 'json', contentType: 'application/json',
      headers: { '_csrf': csrf() }, data: JSON.stringify(payload)
    });
  };
  var toast = function (icon, title) {
    if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2200 });
  };
  var go = function (url) { if (window.OJ && OJ.go) OJ.go(url); else location.href = url; };

  /* ---------- نسخ الأكواد ---------- */
  $(document).on('click', '.oj-copy', function () {
    var src = this.getAttribute('data-copy-from');
    var text = src ? (document.getElementById(src) || {}).textContent : this.getAttribute('data-copy');
    if (!text) return;
    (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { toast('success', 'تم النسخ'); }, function () {
      window.prompt('انسخ الكود:', text);
    });
  });

  /* ---------- حذف نموذج ---------- */
  $(document).on('click', '.oj-form-delete', function () {
    var id = this.getAttribute('data-id'), name = this.getAttribute('data-name');
    Swal.fire({
      title: 'حذف النموذج؟', html: 'سيُحذف «' + $('<i>').text(name).html() + '» وكل ردوده ومرفقاتها نهائياً.',
      icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف نهائي', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545'
    }).then(function (r) {
      if (!r.isConfirmed) return;
      api({ action: 'delete_form', id: id }).done(function (res) {
        if (res.status) { toast('success', res.message); go('forms'); } else Swal.fire('خطأ', res.message || 'تعذّر الحذف', 'error');
      }).fail(function () { Swal.fire('خطأ', 'تعذّر الاتصال', 'error'); });
    });
  });

  /* ---------- الردود: الحالة والحذف ---------- */
  $(document).on('click', '.oj-entry-status', function () {
    var id = this.getAttribute('data-id'), st = this.getAttribute('data-status');
    api({ action: 'entry_status', id: id, status: st }).done(function (res) {
      if (res.status) { toast('success', res.message); go(location.pathname.replace(/^.*\/abma\//, '') + location.search); }
    });
  });
  $(document).on('click', '.oj-entry-delete', function () {
    var id = this.getAttribute('data-id'), back = this.getAttribute('data-back');
    Swal.fire({ title: 'حذف هذا الرد؟', text: 'لا يمكن التراجع عن الحذف.', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
      .then(function (r) {
        if (!r.isConfirmed) return;
        api({ action: 'delete_entry', id: id }).done(function (res) {
          if (res.status) { toast('success', res.message); go(back); } else Swal.fire('خطأ', res.message || '', 'error');
        });
      });
  });

  /* =====================================================================
     الباني
     ===================================================================== */
  var editor = document.getElementById('ojfEditor');
  if (!editor || editor.hasAttribute('data-ready')) return;
  editor.setAttribute('data-ready', '1');

  var TYPES = window.OJF_TYPES || {};
  var hidden = document.getElementById('ojfFields');
  var list = document.getElementById('ojfList');
  var empty = document.getElementById('ojfEmpty');
  var bilingual = editor.getAttribute('data-lang-mode') === 'both';
  var onlyEn = editor.getAttribute('data-lang-mode') === 'en';
  var fields = [];
  try { fields = JSON.parse(hidden.value || '[]') || []; } catch (e) { fields = []; }
  var open = {};

  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var rnd = function () { return 'f' + Math.random().toString(36).slice(2, 8); };
  var slugify = function (s) {
    return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 24);
  };
  var uniqueKey = function (base, self) {
    var k = slugify(base) || rnd(), n = 2, orig = k;
    while (fields.some(function (f) { return f !== self && f.key === k; })) { k = orig + '_' + n++; }
    return k;
  };
  var hasOptions = function (t) { return TYPES[t] && TYPES[t].options; };
  var isLayout = function (t) { return t === 'heading' || t === 'step'; };
  var noPlaceholder = function (t) { return ['radio', 'checkbox', 'consent', 'heading', 'step', 'file', 'date'].indexOf(t) > -1; };
  var noHalf = function (t) { return ['textarea', 'heading', 'step', 'checkbox', 'radio', 'consent'].indexOf(t) > -1; };
  /* الحقول التي يمكن أن يعتمد عليها الحقل رقم i (السابقة له وتحمل قيمة) */
  var condSources = function (i) { return fields.slice(0, i).filter(function (x) { return !isLayout(x.type); }); };
  var optLabel = function (o) { return onlyEn ? (o.en || o.ar) : (o.ar || o.en); };
  function fixConds() {
    fields.forEach(function (f, i) {
      if (!f.cond) return;
      if (f.type === 'step' || !condSources(i).some(function (x) { return x.key === f.cond.field; })) f.cond = null;
    });
  }

  function newField(type, label, opts) {
    var f = {
      key: '', type: type, label: label || (TYPES[type] ? TYPES[type].label : ''), label_en: '',
      placeholder: '', placeholder_en: '', help: '', help_en: '',
      required: !isLayout(type) && type !== 'checkbox', width: 'full', cond: null,
      options: hasOptions(type) ? (opts || [{ ar: 'الخيار الأول', en: 'Option 1' }, { ar: 'الخيار الثاني', en: 'Option 2' }]) : []
    };
    return f;
  }

  var PRESETS = {
    contact: [['text', 'الاسم', 'Name', 'name', 'half'], ['email', 'البريد الإلكتروني', 'Email', 'email', 'half'], ['tel', 'رقم الجوال', 'Phone', 'phone', 'half', false], ['text', 'الموضوع', 'Subject', 'subject', 'half'], ['textarea', 'الرسالة', 'Message', 'message']],
    quote: [['text', 'الاسم الكامل', 'Full name', 'name', 'half'], ['text', 'الشركة', 'Company', 'company', 'half', false], ['email', 'البريد الإلكتروني', 'Email', 'email', 'half'], ['tel', 'رقم الجوال', 'Phone', 'phone', 'half'],
      ['select', 'الخدمة المطلوبة', 'Service needed', 'service', 'full', true, [['تصميم موقع', 'Website design'], ['تطبيق جوال', 'Mobile app'], ['تسويق رقمي', 'Digital marketing'], ['أخرى', 'Other']]],
      ['select', 'الميزانية التقريبية', 'Estimated budget', 'budget', 'full', false, [['أقل من 5,000', 'Under 5,000'], ['5,000 – 20,000', '5,000 – 20,000'], ['أكثر من 20,000', 'Over 20,000']]],
      ['textarea', 'تفاصيل المشروع', 'Project details', 'details'], ['file', 'ملف مرفق', 'Attachment', 'attachment', 'full', false]],
    event: [['text', 'الاسم', 'Name', 'name', 'half'], ['email', 'البريد الإلكتروني', 'Email', 'email', 'half'], ['tel', 'رقم الجوال', 'Phone', 'phone', 'half'], ['text', 'جهة العمل', 'Organization', 'organization', 'half', false],
      ['radio', 'طريقة الحضور', 'Attendance', 'attendance', 'full', true, [['حضوري', 'In person'], ['عن بُعد', 'Online']]], ['consent', 'أوافق على استلام رسائل تخص الفعالية', 'I agree to receive emails about this event', 'consent', 'full', true]],
    job: [['text', 'الاسم الكامل', 'Full name', 'name', 'half'], ['email', 'البريد الإلكتروني', 'Email', 'email', 'half'], ['tel', 'رقم الجوال', 'Phone', 'phone', 'half'], ['text', 'الوظيفة المطلوبة', 'Position', 'position', 'half'],
      ['select', 'سنوات الخبرة', 'Years of experience', 'experience', 'full', true, [['أقل من سنة', 'Less than 1'], ['1 – 3', '1 – 3'], ['4 – 7', '4 – 7'], ['أكثر من 7', 'More than 7']]],
      ['url', 'رابط LinkedIn أو معرض الأعمال', 'LinkedIn or portfolio URL', 'profile', 'full', false], ['file', 'السيرة الذاتية', 'CV / Resume', 'cv'], ['textarea', 'نبذة عنك', 'About you', 'about', 'full', false]],
    survey: [['radio', 'ما مدى رضاك عن الخدمة؟', 'How satisfied are you?', 'rating', 'full', true, [['راضٍ جداً', 'Very satisfied'], ['راضٍ', 'Satisfied'], ['محايد', 'Neutral'], ['غير راضٍ', 'Unsatisfied']]],
      ['checkbox', 'ما الذي أعجبك؟', 'What did you like?', 'liked', 'full', false, [['السرعة', 'Speed'], ['الجودة', 'Quality'], ['التعامل', 'Support'], ['السعر', 'Price']]],
      ['textarea', 'اقتراحاتك', 'Suggestions', 'suggestions', 'full', false], ['email', 'بريدك (اختياري)', 'Your email (optional)', 'email', 'full', false]]
  };

  function condHtml(f, i) {
    if (f.type === 'step') return '';
    var srcs = condSources(i);
    if (!srcs.length) return '<div class="col-12"><div class="ojfb-cond is-off"><i class="mdi mdi-source-branch"></i> يمكنك جعل هذا الحقل يظهر بشرط بعد إضافة حقل قبله.</div></div>';
    var on = !!f.cond, c = f.cond || {};
    var h = '<div class="col-12"><div class="ojfb-cond' + (on ? ' is-on' : '') + '">';
    h += '<label class="switch switch-primary mb-0"><input type="checkbox" class="switch-input" data-p="cond_on"' + (on ? ' checked' : '') + '><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label"><i class="mdi mdi-source-branch"></i> إظهار هذا الحقل بشرط</span></label>';
    if (on) {
      var src = srcs.filter(function (x) { return x.key === c.field; })[0] || srcs[0];
      h += '<div class="ojfb-cond-row"><span>يظهر فقط إذا كان</span>';
      h += '<select class="form-select form-select-sm" data-p="cond_field" aria-label="الحقل">' + srcs.map(function (x) {
        return '<option value="' + esc(x.key) + '"' + (x.key === src.key ? ' selected' : '') + '>' + esc(x.label || x.label_en || x.key) + '</option>';
      }).join('') + '</select>';
      var ops = [['is', hasOptions(src.type) ? 'يساوي' : 'يساوي'], ['not', 'لا يساوي'], ['filled', 'مُعبّأ'], ['empty', 'فارغ']];
      if (src.type === 'checkbox') { ops[0][1] = 'يتضمّن'; ops[1][1] = 'لا يتضمّن'; }
      if (src.type === 'consent') ops = [['filled', 'تمت الموافقة'], ['empty', 'لم تتم الموافقة']];
      var op = ops.some(function (o) { return o[0] === c.op; }) ? c.op : ops[0][0];
      h += '<select class="form-select form-select-sm" data-p="cond_op" aria-label="الشرط">' + ops.map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === op ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>';
      if (op === 'is' || op === 'not') {
        if (hasOptions(src.type)) {
          h += '<select class="form-select form-select-sm" data-p="cond_value" aria-label="القيمة"><option value="">— اختر —</option>' + (src.options || []).map(function (o, n) {
            return '<option value="' + n + '"' + (String(n) === String(c.value) ? ' selected' : '') + '>' + esc(optLabel(o)) + '</option>';
          }).join('') + '</select>';
        } else {
          h += '<input class="form-control form-control-sm" data-p="cond_value" placeholder="القيمة" value="' + esc(c.value || '') + '">';
        }
      }
      h += '</div>';
    }
    return h + '</div></div>';
  }

  function render() {
    fixConds();
    hidden.value = JSON.stringify(fields);
    schedulePreview();
    empty.hidden = fields.length > 0;
    list.innerHTML = fields.map(function (f, i) {
      var t = TYPES[f.type] || { label: f.type };
      var isOpen = !!open[f.key];
      var title = f.label || f.label_en || t.label;
      var en = function (html) { return bilingual ? html : ''; };
      var ar = function (html) { return onlyEn ? '' : html; };
      var body = '';
      if (isOpen) {
        body += '<div class="ojfb-body"><div class="row g-3">';
        body += ar('<div class="col-md-6"><label class="form-label">' + (f.type === 'consent' ? 'نص الموافقة' : 'عنوان الحقل') + ' <sup class="oj-tag">عربي</sup></label><input class="form-control" data-p="label" value="' + esc(f.label) + '"></div>');
        body += en('<div class="col-md-6"><label class="form-label">عنوان الحقل <sup class="oj-tag">English</sup></label><input class="form-control" dir="ltr" data-p="label_en" value="' + esc(f.label_en) + '"></div>');
        if (onlyEn) body += '<div class="col-md-6"><label class="form-label">Label</label><input class="form-control" dir="ltr" data-p="label_en" value="' + esc(f.label_en) + '"></div>';
        if (!noPlaceholder(f.type)) {
          body += ar('<div class="col-md-6"><label class="form-label">نص توضيحي داخل الحقل</label><input class="form-control" data-p="placeholder" value="' + esc(f.placeholder) + '"></div>');
          body += en('<div class="col-md-6"><label class="form-label">Placeholder</label><input class="form-control" dir="ltr" data-p="placeholder_en" value="' + esc(f.placeholder_en) + '"></div>');
          if (onlyEn) body += '<div class="col-md-6"><label class="form-label">Placeholder</label><input class="form-control" dir="ltr" data-p="placeholder_en" value="' + esc(f.placeholder_en) + '"></div>';
        }
        if (hasOptions(f.type)) {
          var lines = (f.options || []).map(function (o) { return bilingual && o.en ? o.ar + ' | ' + o.en : (onlyEn ? (o.en || o.ar) : o.ar); }).join('\n');
          body += '<div class="col-12"><label class="form-label">الخيارات <small class="text-muted">— خيار في كل سطر' + (bilingual ? '، والترجمة بعد علامة | مثل: <span dir="ltr">نعم | Yes</span>' : '') + '</small></label><textarea class="form-control" rows="4" data-p="options">' + esc(lines) + '</textarea></div>';
        }
        body += ar('<div class="col-md-6"><label class="form-label">ملاحظة أسفل الحقل <small class="text-muted">(اختياري)</small></label><input class="form-control" data-p="help" value="' + esc(f.help) + '"></div>');
        body += en('<div class="col-md-6"><label class="form-label">Help text</label><input class="form-control" dir="ltr" data-p="help_en" value="' + esc(f.help_en) + '"></div>');
        body += condHtml(f, i);
        body += '<div class="col-12 d-flex flex-wrap align-items-center gap-4 pt-1">';
        if (!isLayout(f.type)) {
          body += '<label class="switch switch-primary mb-0"><input type="checkbox" class="switch-input" data-p="required"' + (f.required ? ' checked' : '') + '><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label">حقل إلزامي</span></label>';
        }
        if (!noHalf(f.type)) {
          body += '<label class="d-inline-flex align-items-center gap-2 mb-0"><span class="small">العرض:</span><select class="form-select form-select-sm" data-p="width" style="width:auto"><option value="full"' + (f.width !== 'half' ? ' selected' : '') + '>سطر كامل</option><option value="half"' + (f.width === 'half' ? ' selected' : '') + '>نصف سطر</option></select></label>';
        }
        body += '<span class="small text-muted ms-auto" dir="ltr">المعرّف: <code>' + esc(f.key) + '</code></span>';
        body += '</div></div></div>';
      }
      return '<div class="ojfb-field' + (isOpen ? ' is-open' : '') + (isLayout(f.type) ? ' is-heading' : '') + (f.type === 'step' ? ' is-step' : '') + '" draggable="true" data-i="' + i + '">' +
        '<div class="ojfb-head">' +
          '<span class="ojfb-grip" title="اسحب لإعادة الترتيب" aria-hidden="true"><i class="mdi mdi-drag-vertical"></i></span>' +
          '<button type="button" class="ojfb-toggle" data-act="toggle" aria-expanded="' + isOpen + '">' +
            '<span class="ojfb-type">' + esc(t.label) + '</span><span class="ojfb-title">' + esc(title) + '</span>' +
            (f.required ? '<span class="badge bg-label-danger">إلزامي</span>' : '') + (f.width === 'half' ? '<span class="badge bg-label-secondary">نصف</span>' : '') + (f.cond ? '<span class="badge bg-label-info"><i class="mdi mdi-source-branch"></i> شرطي</span>' : '') +
          '</button>' +
          '<span class="ojfb-tools">' +
            '<button type="button" class="btn btn-sm btn-icon" data-act="up" title="أعلى"' + (i === 0 ? ' disabled' : '') + '><i class="mdi mdi-arrow-up"></i></button>' +
            '<button type="button" class="btn btn-sm btn-icon" data-act="down" title="أسفل"' + (i === fields.length - 1 ? ' disabled' : '') + '><i class="mdi mdi-arrow-down"></i></button>' +
            '<button type="button" class="btn btn-sm btn-icon" data-act="dup" title="تكرار"><i class="mdi mdi-content-copy"></i></button>' +
            '<button type="button" class="btn btn-sm btn-icon text-danger" data-act="del" title="حذف"><i class="mdi mdi-delete-outline"></i></button>' +
          '</span>' +
        '</div>' + body + '</div>';
    }).join('');
  }

  function ensureKeys() {
    fields.forEach(function (f) { if (!f.key) f.key = uniqueKey(f.label_en || f.type, f); });
  }

  function add(type) {
    var f = newField(type);
    f.key = uniqueKey(type, f);
    fields.push(f);
    open = {}; open[f.key] = true; pv.follow = true;
    render();
    var el = list.lastElementChild;
    if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); var inp = el.querySelector('input[data-p]'); if (inp) inp.focus(); }
  }

  editor.querySelectorAll('.ojfb-type').forEach(function (b) {
    b.addEventListener('click', function () { add(b.getAttribute('data-type')); });
  });

  var preset = document.getElementById('ojfPreset');
  if (preset) preset.addEventListener('change', function () {
    var p = PRESETS[preset.value];
    if (!p) return;
    var apply = function () {
      fields = p.map(function (r) {
        var f = newField(r[0], r[1], r[6] ? r[6].map(function (o) { return { ar: o[0], en: o[1] }; }) : null);
        f.label_en = r[2]; f.key = r[3]; f.width = r[4] || 'full'; if (r[5] === false) f.required = false; if (r[5] === true) f.required = true;
        return f;
      });
      open = {}; render(); preset.value = '';
    };
    if (fields.length && window.Swal) {
      Swal.fire({ title: 'استبدال الحقول الحالية؟', icon: 'question', showCancelButton: true, confirmButtonText: 'استبدال', cancelButtonText: 'إلغاء' })
        .then(function (r) { if (r.isConfirmed) apply(); else preset.value = ''; });
    } else apply();
  });

  list.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-act]');
    if (!btn) return;
    var card = btn.closest('.ojfb-field'), i = +card.getAttribute('data-i'), f = fields[i];
    var act = btn.getAttribute('data-act');
    if (act === 'toggle') { var was = open[f.key]; open = {}; if (!was) { open[f.key] = true; pv.follow = true; } }
    else if (act === 'up' && i > 0) { fields.splice(i - 1, 0, fields.splice(i, 1)[0]); }
    else if (act === 'down' && i < fields.length - 1) { fields.splice(i + 1, 0, fields.splice(i, 1)[0]); }
    else if (act === 'dup') { var c = JSON.parse(JSON.stringify(f)); c.key = uniqueKey(f.key, c); fields.splice(i + 1, 0, c); open = {}; open[c.key] = true; }
    else if (act === 'del') { fields.splice(i, 1); }
    render();
  });

  var onEdit = function (e) {
    var el = e.target, p = el.getAttribute('data-p');
    if (!p) return;
    var i = +el.closest('.ojfb-field').getAttribute('data-i'), f = fields[i];
    if (p === 'cond_on') {
      var srcs = condSources(i);
      f.cond = el.checked && srcs.length ? { field: srcs[srcs.length - 1].key, op: 'is', value: '' } : null;
      if (e.type === 'change') render();
      return;
    }
    if (p === 'cond_field' || p === 'cond_op' || p === 'cond_value') {
      if (!f.cond) return;
      if (el.tagName === 'SELECT' && e.type !== 'change') return;
      var prop = p.slice(5);
      f.cond[prop] = el.value;
      if (p === 'cond_field') { f.cond.value = ''; var sf = fields.filter(function (x) { return x.key === el.value; })[0]; f.cond.op = sf && sf.type === 'consent' ? 'filled' : 'is'; }
      hidden.value = JSON.stringify(fields);
      schedulePreview();
      if (el.tagName === 'SELECT') render();
      return;
    }
    if (p === 'required') f.required = el.checked;
    else if (p === 'options') {
      f.options = el.value.split('\n').map(function (l) {
        var parts = l.split('|'), a = (parts[0] || '').trim(), b = (parts[1] || '').trim();
        if (onlyEn) return { ar: a, en: a };
        return { ar: a, en: b };
      }).filter(function (o) { return o.ar || o.en; });
    } else f[p] = el.value;
    hidden.value = JSON.stringify(fields);
    schedulePreview();
    if (p === 'label' || p === 'label_en') {
      var t = el.closest('.ojfb-field').querySelector('.ojfb-title');
      if (t) t.textContent = f.label || f.label_en || (TYPES[f.type] || {}).label;
    }
    if (e.type === 'change' && (p === 'required' || p === 'width')) render();
  };
  list.addEventListener('input', onEdit);
  list.addEventListener('change', onEdit);

  /* سحب وإفلات لإعادة الترتيب */
  var dragFrom = null;
  list.addEventListener('dragstart', function (e) {
    var c = e.target.closest && e.target.closest('.ojfb-field');
    if (!c || (e.target.closest('input,textarea,select'))) { e.preventDefault(); return; }
    dragFrom = +c.getAttribute('data-i'); c.classList.add('is-drag');
    e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(dragFrom)); } catch (x) {}
  });
  list.addEventListener('dragover', function (e) {
    if (dragFrom === null) return;
    e.preventDefault();
    var c = e.target.closest('.ojfb-field');
    list.querySelectorAll('.is-over').forEach(function (x) { x.classList.remove('is-over'); });
    if (c) c.classList.add('is-over');
  });
  list.addEventListener('drop', function (e) {
    e.preventDefault();
    var c = e.target.closest('.ojfb-field');
    if (c && dragFrom !== null) {
      var to = +c.getAttribute('data-i');
      if (to !== dragFrom) fields.splice(to, 0, fields.splice(dragFrom, 1)[0]);
    }
    dragFrom = null; render();
  });
  list.addEventListener('dragend', function () { dragFrom = null; list.querySelectorAll('.is-drag,.is-over').forEach(function (x) { x.classList.remove('is-drag', 'is-over'); }); });

  /* الرد التلقائي + معاينة الكود المختصر مع الـ slug */
  var auto = document.getElementById('ojfAuto');
  if (auto) auto.addEventListener('change', function () { editor.querySelector('.ojfb-auto').hidden = !auto.checked; });
  var slug = document.getElementById('ojfSlug'), nameEn = editor.querySelector('[name="name_en"]');
  var paint = function () {
    var s = (slug.value || '').toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '') || (nameEn && nameEn.value ? nameEn.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') : '') || 'slug';
    document.getElementById('code1').textContent = '[form:' + s + ']';
    document.getElementById('code2').textContent = "{{ form('" + s + "') }}";
    editor.querySelectorAll('.ojfb-slug').forEach(function (x) { x.textContent = s; });
  };
  slug.addEventListener('input', paint);
  if (nameEn) nameEn.addEventListener('input', paint);

  editor.addEventListener('submit', function (e) {
    ensureKeys();
    hidden.value = JSON.stringify(fields);
    if (!fields.length) { e.preventDefault(); e.stopImmediatePropagation(); Swal.fire('لا توجد حقول', 'أضف حقلاً واحداً على الأقل قبل الحفظ.', 'warning'); }
  }, true);


  /* =====================================================================
     المعاينة المباشرة — نفس بنية renderFormHtml() بالخادم + css/ojuba-forms.css
     داخل iframe معزول عن أنماط لوحة التحكم.
     ===================================================================== */
  var UI = window.OJF_UI || { ar: {}, en: {} };
  var frame = document.getElementById('ojfPreview');
  var box = document.getElementById('ojfPreviewBox');
  var stage = document.getElementById('ojfPreviewStage');
  var card = document.getElementById('ojfPreviewCard');
  var pv = { lang: onlyEn ? 'en' : 'ar', dev: 'desktop', dark: false, ready: false, timer: 0 };
  var DESK = 640, MOB = 375;

  function pick(ar, en, lang) { ar = ar || ''; en = en || ''; return lang === 'en' ? (en || ar) : (ar || en); }
  function val(name) { var el = editor.querySelector('[name="' + name + '"]'); return el ? el.value : ''; }

  function previewHtml(lang) {
    var t = UI[lang] || {};
    var o = '';
    var title = pick(val('name'), val('name_en'), lang);
    if (title.trim()) o += '<h2 class="pv-title">' + esc(title) + '</h2>';
    o += '<div class="ojf-wrap"><form class="ojf" novalidate>';
    var intro = pick(val('intro'), val('intro_en'), lang);
    if (intro.trim()) o += '<p class="ojf-intro">' + esc(intro).replace(/\n/g, '<br>') + '</p>';
    o += '<div class="ojf-grid">';
    var stepN = 0;
    if (fields.some(function (x) { return x.type === 'step'; })) o += '<div class="pv-step pv-first"><span>' + (lang === 'en' ? 'Step 1' : 'الخطوة 1') + '</span></div>';
    if (!fields.length) o += '<div class="ojf-f pv-empty">' + (lang === 'en' ? 'Add fields to see them here.' : 'أضف حقولاً لتظهر هنا.') + '</div>';
    fields.forEach(function (f) {
      var label = pick(f.label, f.label_en, lang), ph = pick(f.placeholder, f.placeholder_en, lang), help = pick(f.help, f.help_en, lang);
      var star = f.required ? ' <span class="ojf-req">*</span>' : '';
      var opts = function () { return (f.options || []).map(function (op) { return pick(op.ar, op.en, lang); }); };
      var cur = (open[f.key] ? ' pv-cur' : '') + (f.cond ? ' pv-cond' : '');
      var condTag = f.cond ? '<span class="pv-tag">' + (lang === 'en' ? 'Conditional' : 'يظهر بشرط') + '</span>' : '';
      if (f.type === 'step') {
        stepN++;
        o += '</div><div class="pv-step pv-f' + cur + '" data-key="' + esc(f.key) + '"><span>' + (lang === 'en' ? 'Step ' : 'الخطوة ') + (stepN + 1) + '</span>' + (label ? '<b>' + esc(label) + '</b>' : '') + '</div><div class="ojf-grid">';
        return;
      }
      if (f.type === 'heading') {
        o += '<div class="ojf-f ojf-t-heading pv-f' + cur + '" data-key="' + esc(f.key) + '">' + condTag + '<h3 class="ojf-h">' + esc(label) + '</h3>' + (help ? '<p class="ojf-help">' + esc(help) + '</p>' : '') + '</div>';
        return;
      }
      o += '<div class="ojf-f ojf-t-' + esc(f.type) + (f.width === 'half' ? ' ojf-half' : '') + ' pv-f' + cur + '" data-key="' + esc(f.key) + '">' + condTag;
      if (f.type === 'textarea') o += '<label>' + esc(label) + star + '</label><textarea rows="5" placeholder="' + esc(ph) + '"></textarea>';
      else if (f.type === 'select') {
        o += '<label>' + esc(label) + star + '</label><select><option value="">' + esc(ph || t.choose || '') + '</option>';
        opts().forEach(function (x) { o += '<option>' + esc(x) + '</option>'; });
        o += '</select>';
      } else if (f.type === 'radio' || f.type === 'checkbox') {
        o += '<fieldset><legend>' + esc(label) + star + '</legend><div class="ojf-opts">';
        opts().forEach(function (x) { o += '<label class="ojf-opt"><input type="' + f.type + '" name="pv_' + esc(f.key) + '"><span>' + esc(x) + '</span></label>'; });
        o += '</div></fieldset>';
      } else if (f.type === 'consent') o += '<label class="ojf-opt ojf-consent"><input type="checkbox"><span>' + esc(label) + star + '</span></label>';
      else if (f.type === 'file') { o += '<label>' + esc(label) + star + '</label><input type="file">'; if (!help) help = t.files || ''; }
      else {
        var type = ['email', 'tel', 'number', 'url', 'date'].indexOf(f.type) > -1 ? f.type : 'text';
        var ltr = (type === 'email' || type === 'tel' || type === 'url') ? ' dir="ltr"' : '';
        o += '<label>' + esc(label) + star + '</label><input type="' + type + '" placeholder="' + esc(ph) + '"' + ltr + '>';
      }
      if (help) o += '<small class="ojf-help">' + esc(help) + '</small>';
      o += '<div class="ojf-err"></div></div>';
    });
    o += '</div>';
    var submit = pick(val('settings[submit]'), val('settings[submit_en]'), lang) || t.submit || '';
    o += '<div class="ojf-actions"><button type="submit" class="ojf-btn">' + esc(submit) + '</button></div><div class="ojf-msg" role="status"></div>';
    o += '</form></div>';
    return o;
  }

  function fit() {
    if (!frame || !pv.ready) return;
    var doc = frame.contentDocument; if (!doc || !doc.body) return;
    var w = pv.dev === 'mobile' ? MOB : DESK;
    var avail = Math.max(200, stage.clientWidth - 24);
    var scale = Math.min(1, avail / w);
    frame.style.width = w + 'px';
    var h = Math.max(160, doc.documentElement.scrollHeight);
    frame.style.height = h + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    box.style.width = (w * scale) + 'px';
    box.style.height = (h * scale) + 'px';
    box.classList.toggle('is-mobile', pv.dev === 'mobile');
  }

  function paintPreview() {
    if (!frame || !pv.ready) return;
    var doc = frame.contentDocument, root = doc && doc.getElementById('root');
    if (!root) return;
    doc.documentElement.setAttribute('dir', pv.lang === 'en' ? 'ltr' : 'rtl');
    doc.documentElement.setAttribute('lang', pv.lang);
    doc.documentElement.classList.toggle('dark', pv.dark);
    root.innerHTML = previewHtml(pv.lang);
    fit();
    var cur = root.querySelector('.pv-cur');
    if (cur && pv.follow) {
      var sc = frame.getBoundingClientRect().height / frame.offsetHeight || 1;
      stage.scrollTo({ top: Math.max(0, cur.offsetTop * sc - 40), behavior: 'smooth' });
    }
    pv.follow = false;
  }
  function schedulePreview(follow) {
    if (follow) pv.follow = true;
    clearTimeout(pv.timer);
    pv.timer = setTimeout(paintPreview, 120);
  }

  if (frame) {
    var cssUrl = (editor.getAttribute('data-site') || '../') + 'css/ojuba-forms.css';
    var fontUrl = new URL('assets/vendor/fonts/tajawal/', document.baseURI).href;
    frame.srcdoc = '<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><link rel="stylesheet" href="' + esc(cssUrl) + '">' +
      '<style>@font-face{font-family:pvTajawal;src:url(' + fontUrl + 'tajawal-arabic-400-normal.woff2) format("woff2");font-weight:400;unicode-range:U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFF}' +
      '@font-face{font-family:pvTajawal;src:url(' + fontUrl + 'tajawal-arabic-700-normal.woff2) format("woff2");font-weight:700;unicode-range:U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFF}' +
      '@font-face{font-family:pvTajawal;src:url(' + fontUrl + 'tajawal-latin-400-normal.woff2) format("woff2");font-weight:400;unicode-range:U+0000-00FF}' +
      '@font-face{font-family:pvTajawal;src:url(' + fontUrl + 'tajawal-latin-700-normal.woff2) format("woff2");font-weight:700;unicode-range:U+0000-00FF}' +
      'html{background:#fff;color:#1f2033}html.dark{background:#16171f;color:#e8e8f0}' +
      'body{margin:0;padding:28px;font:15px/1.6 pvTajawal,system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif}' +
      '.ojf-wrap{margin:0;max-width:none}.pv-title{margin:0 0 14px;font-size:22px}' +
      '.pv-f{position:relative;border-radius:10px;cursor:pointer;outline:2px solid transparent;outline-offset:6px;transition:outline-color .15s}' +
      '.pv-f:hover{outline-color:rgba(96,60,247,.25)}.pv-f.pv-cur{outline-color:#603cf7}' +
      '.pv-cond{outline:1px dashed rgba(96,60,247,.45)}.pv-tag{position:absolute;top:-10px;inset-inline-end:6px;font-size:11px;font-weight:700;padding:1px 8px;border-radius:99px;background:#efeaff;color:#5a37e6;z-index:1}' +
      '.pv-step{display:flex;align-items:center;gap:10px;margin:22px 0 14px;font-size:13px}.pv-step.pv-first{margin-top:0}.pv-step span{flex:none;padding:3px 10px;border-radius:99px;background:#603cf7;color:#fff;font-weight:700}.pv-step b{font-size:15px}.pv-step::after{content:"";flex:1;height:1px;background:currentColor;opacity:.15}' +
      '.pv-f *{pointer-events:none}.pv-empty{opacity:.55;padding:30px;text-align:center;border:1px dashed currentColor;border-radius:12px}</style></head>' +
      '<body><div id="root"></div></body></html>';
    frame.addEventListener('load', function () {
      pv.ready = true;
      var doc = frame.contentDocument;
      doc.addEventListener('click', function (e) {
        var f = e.target.closest && e.target.closest('.pv-f');
        if (f) {
          var key = f.getAttribute('data-key');
          open = {}; open[key] = true; render();
          var i = fields.findIndex(function (x) { return x.key === key; });
          var el = list.children[i];
          if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); var inp = el.querySelector('input[data-p]'); if (inp) setTimeout(function () { inp.focus({ preventScroll: true }); }, 350); }
          return;
        }
      });
      doc.addEventListener('submit', function (e) {
        e.preventDefault();
        var m = doc.querySelector('.ojf-msg');
        if (m) { m.className = 'ojf-msg is-ok'; m.textContent = pv.lang === 'en' ? 'This is a preview — nothing was sent.' : 'هذه معاينة فقط — لم يُرسل شيء.'; fit(); }
      });
      paintPreview();
      setTimeout(fit, 400); // بعد تحميل الخط
    });
    card.addEventListener('click', function (e) {
      var b = e.target.closest('button'); if (!b) return;
      if (b.hasAttribute('data-pv-lang')) pv.lang = b.getAttribute('data-pv-lang');
      else if (b.hasAttribute('data-pv-dev')) pv.dev = b.getAttribute('data-pv-dev');
      else if (b.hasAttribute('data-pv-theme')) { pv.dark = !pv.dark; b.classList.toggle('is-on', pv.dark); }
      else return;
      var attr = b.hasAttribute('data-pv-lang') ? 'data-pv-lang' : (b.hasAttribute('data-pv-dev') ? 'data-pv-dev' : null);
      if (attr) b.parentNode.querySelectorAll('[' + attr + ']').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      paintPreview();
    });
    editor.addEventListener('input', function (e) { if (!e.target.closest('#ojfList')) schedulePreview(); });
    window.addEventListener('resize', fit);
  }

  ensureKeys();
  render();
})();
