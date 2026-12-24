/* باني صفحات الهبوط — قائمة الصفحات + الباني + المعاينة المباشرة (abma/landing).
   المعاينة تُبنى بالخادم نفسه (api/landing action=preview → landingRenderSections) فتطابق الصفحة المنشورة تماماً.
   يعمل بعد كل تنقّل PJAX (الملف يُعاد تنفيذه داخل كتلة معزولة؛ مستمعو document يُزالون عند المغادرة). */
(function () {
  var $ = window.jQuery;
  var csrf = function () { return $('meta[name="_csrf"]').attr('content'); };
  var api = function (payload, type) {
    return $.ajax({ type: 'POST', url: 'api/landing', dataType: type || 'json', contentType: 'application/json', headers: { '_csrf': csrf() }, data: JSON.stringify(payload) });
  };
  var toast = function (icon, title) { if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2200 }); };
  var go = function (url) { if (window.OJ && OJ.go) OJ.go(url); else location.href = url; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

  /* ---------- قائمة الصفحات ---------- */
  $(document).on('click', '.oj-copy[data-copy]', function () {
    var t = this.getAttribute('data-copy');
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { toast('success', 'نُسخ الرابط'); }, function () { window.prompt('انسخ الرابط:', t); });
  });
  $(document).on('click', '.oj-lp-del', function () {
    var id = this.getAttribute('data-id'), name = this.getAttribute('data-name');
    Swal.fire({ title: 'حذف صفحة الهبوط؟', html: 'ستُحذف «' + esc(name) + '» وإحصائياتها نهائياً. ردود النماذج المرسلة منها تبقى في صندوق الوارد.', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف نهائي', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
      .then(function (r) {
        if (!r.isConfirmed) return;
        api({ action: 'delete', id: id }).done(function (res) { if (res.status) { toast('success', res.message); go('landing'); } else Swal.fire('خطأ', res.message || '', 'error'); });
      });
  });
  $(document).on('click', '.oj-lp-home', function () {
    var on = this.getAttribute('data-on') === '1', id = this.getAttribute('data-id');
    var run = function () { api({ action: 'set_home', id: id, on: on ? 1 : 0 }).done(function (res) { if (res.status) { toast('success', res.message); go('landing'); } else Swal.fire('خطأ', res.message || '', 'error'); }); };
    if (!on) return run();
    Swal.fire({ title: 'جعلها الصفحة الرئيسية؟', text: 'ستظهر للزوار عند فتح رابط موقعك بدل الرئيسية المعتادة. يمكنك إلغاء ذلك في أي وقت.', icon: 'question', showCancelButton: true, confirmButtonText: 'نعم، اجعلها الرئيسية', cancelButtonText: 'إلغاء' })
      .then(function (r) { if (r.isConfirmed) run(); });
  });
  $(document).on('click', '.oj-lp-dup', function () {
    api({ action: 'duplicate', id: this.getAttribute('data-id') }).done(function (res) {
      if (res.status) { toast('success', res.message); go('landing/' + res.id + '/edit'); } else Swal.fire('خطأ', res.message || '', 'error');
    });
  });

  /* =====================================================================
     الباني
     ===================================================================== */
  var editor = document.getElementById('ojlEditor');
  if (!editor || editor.hasAttribute('data-ready')) return;
  editor.setAttribute('data-ready', '1');

  var TYPES = window.OJL_TYPES || {};
  var FORMS = window.OJL_FORMS || [];
  var hidden = document.getElementById('ojlSections');
  var list = document.getElementById('ojlList');
  var empty = document.getElementById('ojlEmpty');
  var langMode = editor.getAttribute('data-lang-mode') || 'both';
  var sections = [];
  try { sections = JSON.parse(hidden.value || '[]') || []; } catch (e) { sections = []; }
  var openSec = null, openItem = {};
  var rid = function () { return Math.random().toString(36).slice(2, 10); };

  var SEL = {
    align: { split: 'نص بجانب الصورة', center: 'في المنتصف' },
    cols: { '2': 'عمودان', '3': '3 أعمدة', '4': '4 أعمدة' },
    side: { end: 'الصورة بعد النص', start: 'الصورة قبل النص' }
  };
  var BG = { 'default': 'بدون خلفية', soft: 'خلفية فاتحة', accent: 'بلون الصفحة', dark: 'داكنة' };

  function blank(type) {
    var t = TYPES[type], s = { id: rid(), type: type, hidden: false, bg: 'default', anchor: '', data: {}, items: [] };
    (t.fields || []).forEach(function (f) { if (/^select:/.test(f[1])) s.data[f[0]] = f[1].slice(7).split(',')[0]; });
    if (t.items) s.items = [{}, {}, {}].slice(0, type === 'faq' || type === 'features' ? 3 : 2);
    if (type === 'form') { s.anchor = 'form'; if (FORMS[0]) s.data.form = FORMS[0].slug; }
    if (type === 'hero') s.data.title = 'عنوان يشرح قيمة ما تقدّمه بوضوح';
    return s;
  }

  /* ---------- قوالب البداية ---------- */
  function S(type, data, items, extra) { var s = blank(type); s.data = Object.assign(s.data, data || {}); if (items) s.items = items; return Object.assign(s, extra || {}); }
  var PRESETS = {
    product: function () { return [
      S('hero', { eyebrow: 'جديد', eyebrow_en: 'New', title: 'كل ما يحتاجه فريقك في منصة واحدة', title_en: 'Everything your team needs, in one place', subtitle: 'وفّر ساعات العمل اليدوي كل أسبوع، وتابع كل شيء من لوحة واحدة واضحة.', subtitle_en: 'Save hours of manual work every week and track everything from one clear dashboard.', btn: 'ابدأ تجربة مجانية', btn_en: 'Start free trial', btn_url: '#form', btn2: 'شاهد المزايا', btn2_en: 'See features', btn2_url: '#features', align: 'split' }),
      S('logos', { title: 'تثق بنا فرق في أكثر من 120 منشأة', title_en: 'Trusted by teams at 120+ companies' }, [{ name: 'شركة الأفق' }, { name: 'مجموعة النخبة' }, { name: 'رواد' }, { name: 'منصة سهل' }], { bg: 'soft' }),
      S('features', { title: 'لماذا يختارنا العملاء؟', title_en: 'Why customers choose us', cols: '3' }, [
        { icon: '⚡', title: 'إعداد في دقائق', title_en: 'Set up in minutes', text: 'بدون برمجة ولا تدريب طويل.', text_en: 'No code and no long training.' },
        { icon: '🔒', title: 'آمن وموثوق', title_en: 'Secure & reliable', text: 'بياناتك محمية ونسخ احتياطية يومية.', text_en: 'Your data is protected with daily backups.' },
        { icon: '📊', title: 'تقارير فورية', title_en: 'Instant reports', text: 'اعرف أين تقف في أي لحظة.', text_en: 'Know where you stand at any moment.' }], { anchor: 'features' }),
      S('stats', {}, [{ value: '+120', label: 'منشأة', label_en: 'companies' }, { value: '98%', label: 'رضا العملاء', label_en: 'satisfaction' }, { value: '24/7', label: 'دعم فني', label_en: 'support' }]),
      S('testimonials', { title: 'ماذا يقول عملاؤنا', title_en: 'What our customers say' }, [
        { quote: 'اختصرنا نصف الوقت الذي كنا نقضيه في المتابعة اليدوية.', quote_en: 'We cut our manual follow-up time in half.', name: 'سارة أحمد', role: 'مديرة العمليات', role_en: 'Operations manager' },
        { quote: 'أسهل نظام استخدمناه، والدعم سريع جداً.', quote_en: 'The easiest system we have used, and support is fast.', name: 'خالد العمري', role: 'المدير التنفيذي', role_en: 'CEO' }], { bg: 'soft' }),
      S('faq', { title: 'أسئلة شائعة', title_en: 'FAQ' }, [
        { q: 'هل توجد فترة تجربة مجانية؟', q_en: 'Is there a free trial?', a: 'نعم، 14 يوماً بكل المزايا وبدون بطاقة.', a_en: 'Yes, 14 days with every feature and no card.' },
        { q: 'هل يمكنني الإلغاء في أي وقت؟', q_en: 'Can I cancel anytime?', a: 'نعم، بدون أي التزام.', a_en: 'Yes, with no commitment.' }]),
      S('form', { title: 'اطلب عرضاً تجريبياً', title_en: 'Request a demo', text: 'اترك بياناتك وسنتواصل معك خلال يوم عمل.', text_en: 'Leave your details and we will reach out within a business day.' }, null, { bg: 'soft' })
    ]; },
    event: function () { return [
      S('hero', { eyebrow: 'ويبينار مجاني · مباشر', eyebrow_en: 'Free live webinar', title: 'كيف تضاعف مبيعاتك من الإنترنت في 2027', title_en: 'How to double your online sales in 2027', subtitle: 'جلسة عملية لمدة 60 دقيقة مع خبراء التسويق الرقمي، مع أسئلة وأجوبة مباشرة.', subtitle_en: 'A practical 60-minute session with digital marketing experts and live Q&A.', btn: 'احجز مقعدك', btn_en: 'Save your seat', btn_url: '#form', align: 'center' }, null, { bg: 'dark' }),
      S('countdown', { title: 'يبدأ البث خلال', title_en: 'Starts in', until: new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 16), ended: 'بدأ البث المباشر الآن!', ended_en: 'We are live now!' }),
      S('features', { title: 'ماذا ستتعلم؟', title_en: 'What you will learn', cols: '3' }, [
        { icon: '🎯', title: 'استهداف العميل الصحيح', title_en: 'Target the right customer', text: 'كيف تبني جمهوراً يشتري فعلاً.', text_en: 'Build an audience that actually buys.' },
        { icon: '✍️', title: 'رسائل تبيع', title_en: 'Copy that sells', text: 'صياغة عروض لا تُقاوم.', text_en: 'Write offers people cannot refuse.' },
        { icon: '📈', title: 'قياس وتحسين', title_en: 'Measure & improve', text: 'الأرقام التي يجب أن تراقبها.', text_en: 'The numbers you must watch.' }]),
      S('form', { title: 'سجّل الآن — المقاعد محدودة', title_en: 'Register now — limited seats' }, null, { bg: 'soft' })
    ]; },
    offer: function () { return [
      S('hero', { eyebrow: 'خصم 30% لفترة محدودة', eyebrow_en: '30% off — limited time', title: 'العرض الأقوى لهذا الموسم', title_en: 'The best offer of the season', subtitle: 'احصل على الباقة السنوية بسعر لن يتكرر قبل انتهاء العدّاد.', subtitle_en: 'Get the yearly plan at a price that will not come back.', btn: 'احصل على العرض', btn_en: 'Get the offer', btn_url: '#pricing', align: 'center' }, null, { bg: 'accent' }),
      S('countdown', { title: 'ينتهي العرض خلال', title_en: 'Offer ends in', until: new Date(Date.now() + 3 * 864e5).toISOString().slice(0, 16), ended: 'انتهى العرض', ended_en: 'The offer has ended' }),
      S('pricing', { title: 'اختر باقتك', title_en: 'Choose your plan' }, [
        { name: 'الأساسية', name_en: 'Basic', price: '199 ر.س', period: 'شهرياً', period_en: 'monthly', features: 'حتى 5 مستخدمين\nدعم بالبريد', features_en: 'Up to 5 users\nEmail support', btn: 'اختيار', btn_en: 'Choose', btn_url: '#form' },
        { name: 'الاحترافية', name_en: 'Pro', price: '349 ر.س', period: 'شهرياً', period_en: 'monthly', features: 'مستخدمون بلا حد\nدعم أولوية\nتقارير متقدمة', features_en: 'Unlimited users\nPriority support\nAdvanced reports', btn: 'اختيار', btn_en: 'Choose', btn_url: '#form', featured: true }], { anchor: 'pricing' }),
      S('cta', { title: 'لا تفوّت الفرصة', title_en: "Don't miss out", text: 'العرض صالح حتى نهاية العدّاد فقط.', text_en: 'Valid until the timer runs out.', btn: 'احجز الآن', btn_en: 'Book now', btn_url: '#form' }),
      S('form', { title: 'أكمل طلبك', title_en: 'Complete your order' }, null, { bg: 'soft' })
    ]; },
    lead: function () { return [
      S('media', { title: 'دليل مجاني: 25 فكرة لتحسين تجربة عملائك', title_en: 'Free guide: 25 ways to improve customer experience', text: 'دليل عملي من 30 صفحة يلخّص خبرة سنوات:\n- أخطاء شائعة تخسر بسببها عملاء\n- قوالب جاهزة للاستخدام\n- أمثلة من شركات محلية', text_en: 'A practical 30-page guide:\n- Common mistakes that cost you customers\n- Ready-to-use templates\n- Real local examples', btn: 'حمّل الدليل', btn_en: 'Download the guide', btn_url: '#form', side: 'end' }),
      S('form', { title: 'أين نرسل لك الدليل؟', title_en: 'Where should we send it?' }, null, { bg: 'soft' })
    ]; }
  };

  /* ---------- أدوات الحقول ---------- */
  var biKeys = function (key) {
    if (langMode === 'en') return [[key + '_en', '']];
    if (langMode === 'ar') return [[key, '']];
    return [[key, 'عربي'], [key + '_en', 'English']];
  };
  function inputId(si, ii, k) { return 'ojl_' + si + '_' + (ii === null ? 'x' : ii) + '_' + k; }

  function control(def, vals, si, ii) {
    var key = def[0], kind = def[1], label = def[2], bi = def[3];
    var data = 'data-s="' + si + '" data-i="' + (ii === null ? '' : ii) + '"';
    var h = '';
    if (kind === 'bool') {
      return '<div class="col-12"><label class="switch switch-primary mb-0"><input type="checkbox" class="switch-input" ' + data + ' data-k="' + key + '"' + (vals[key] ? ' checked' : '') + '><span class="switch-toggle-slider"><span class="switch-on"></span><span class="switch-off"></span></span><span class="switch-label">' + esc(label) + '</span></label></div>';
    }
    if (/^select:/.test(kind)) {
      var opts = kind.slice(7).split(',');
      return '<div class="col-md-6"><label class="form-label" for="' + inputId(si, ii, key) + '">' + esc(label) + '</label><select class="form-select form-select-sm" id="' + inputId(si, ii, key) + '" ' + data + ' data-k="' + key + '">' +
        opts.map(function (o) { return '<option value="' + o + '"' + (String(vals[key] || opts[0]) === o ? ' selected' : '') + '>' + esc((SEL[key] || {})[o] || o) + '</option>'; }).join('') + '</select></div>';
    }
    if (kind === 'form') {
      if (!FORMS.length) return '<div class="col-12"><div class="alert alert-warning py-2 small mb-0">لا توجد نماذج بعد — أنشئ نموذجاً من <a href="forms/new">باني النماذج</a> أولاً.</div></div>';
      return '<div class="col-12"><label class="form-label">' + esc(label) + '</label><select class="form-select" ' + data + ' data-k="form"><option value="">— اختر —</option>' +
        FORMS.map(function (f) { return '<option value="' + esc(f.slug) + '"' + (vals.form === f.slug ? ' selected' : '') + '>' + esc(f.name) + '</option>'; }).join('') + '</select>' +
        '<small class="text-muted d-block mt-1">التسجيلات من هذه الصفحة تُحسب في إحصائيتها، وتصل لصندوق الوارد.</small></div>';
    }
    if (kind === 'image') {
      var id = inputId(si, ii, key), v = vals[key] || '';
      return '<div class="col-12"><label class="form-label" for="' + id + '">' + esc(label) + '</label><div class="ojlb-img-row">' +
        (v ? '<img class="ojlb-thumb" src="' + esc(v) + '" alt="">' : '') +
        '<input class="form-control form-control-sm" dir="ltr" id="' + id + '" ' + data + ' data-k="' + key + '" value="' + esc(v) + '" placeholder="https://">' +
        '<button type="button" class="btn btn-sm btn-outline-secondary" data-upload="#' + id + '" title="رفع صورة"><i class="mdi mdi-upload"></i></button>' +
        '<button type="button" class="btn btn-sm btn-outline-secondary media-picker-btn" data-mode="reference" data-ext="image" data-target="#' + id + '" title="من المكتبة"><i class="mdi mdi-image-multiple-outline"></i></button></div></div>';
    }
    if (kind === 'html') {
      return '<div class="col-12"><label class="form-label">' + esc(label) + '</label><textarea class="form-control ojlb-code" rows="6" dir="ltr" ' + data + ' data-k="code" spellcheck="false">' + esc(vals.code || '') + '</textarea><small class="text-muted">يُطبع كما هو في الصفحة المنشورة ولا يُنفَّذ في المعاينة.</small></div>';
    }
    var keys = bi ? biKeys(key) : [[key, '']];
    var col = keys.length > 1 ? 'col-md-6' : 'col-12';
    keys.forEach(function (kk) {
      var id = inputId(si, ii, kk[0]), v = vals[kk[0]] || '', ltr = /_en$/.test(kk[0]) || kind === 'url' || kind === 'datetime';
      var lab = esc(label) + (kk[1] ? ' <sup class="oj-tag">' + kk[1] + '</sup>' : '');
      if (kind === 'textarea') {
        h += '<div class="' + col + '"><label class="form-label" for="' + id + '">' + lab + '</label><textarea class="form-control" rows="3" id="' + id + '" ' + data + ' data-k="' + kk[0] + '"' + (ltr ? ' dir="ltr"' : '') + '>' + esc(v) + '</textarea></div>';
      } else {
        var type = kind === 'datetime' ? 'datetime-local' : 'text';
        var ph = kind === 'url' ? ' placeholder="https://… أو #form" list="ojlAnchors"' : '';
        h += '<div class="' + (kind === 'url' || kind === 'datetime' ? 'col-md-6' : col) + '"><label class="form-label" for="' + id + '">' + lab + '</label><input type="' + type + '" class="form-control form-control-sm" id="' + id + '" ' + data + ' data-k="' + kk[0] + '" value="' + esc(v) + '"' + (ltr ? ' dir="ltr"' : '') + ph + '></div>';
      }
    });
    return h;
  }

  function summary(s) {
    var d = s.data || {};
    return d.title || d.title_en || d.eyebrow || (s.type === 'form' && d.form ? 'نموذج: ' + d.form : '') || (TYPES[s.type] || {}).label;
  }
  function itemSummary(s, it, n) {
    return it.title || it.title_en || it.name || it.q || it.value || it.quote || ('عنصر ' + (n + 1));
  }

  function render() {
    hidden.value = JSON.stringify(sections);
    empty.hidden = sections.length > 0;
    var anchors = sections.map(function (s) { return s.anchor; }).filter(Boolean);
    var dl = document.getElementById('ojlAnchors');
    if (!dl) { dl = document.createElement('datalist'); dl.id = 'ojlAnchors'; editor.appendChild(dl); }
    dl.innerHTML = anchors.map(function (a) { return '<option value="#' + esc(a) + '">'; }).join('');

    list.innerHTML = sections.map(function (s, si) {
      var t = TYPES[s.type] || { label: s.type, icon: 'mdi-square-outline', fields: [] };
      var isOpen = openSec === s.id;
      var body = '';
      if (isOpen) {
        body = '<div class="ojfb-body"><div class="row g-2">' + (t.fields || []).map(function (f) { return control(f, s.data || {}, si, null); }).join('') + '</div>';
        if (t.items) {
          body += '<div class="ojlb-items"><div class="ojlb-items-h">العناصر <span>(' + s.items.length + ')</span></div>';
          s.items.forEach(function (it, ii) {
            var io = openItem[s.id] === ii;
            body += '<div class="ojlb-item' + (io ? ' is-open' : '') + '"><div class="ojlb-item-h">' +
              '<button type="button" class="ojlb-item-t" data-act="item-toggle" data-s="' + si + '" data-i="' + ii + '" aria-expanded="' + io + '"><span>' + (ii + 1) + '</span>' + esc(itemSummary(s, it, ii)) + '</button>' +
              '<button type="button" class="btn btn-sm btn-icon" data-act="item-up" data-s="' + si + '" data-i="' + ii + '" title="أعلى"' + (ii === 0 ? ' disabled' : '') + '><i class="mdi mdi-arrow-up"></i></button>' +
              '<button type="button" class="btn btn-sm btn-icon" data-act="item-dup" data-s="' + si + '" data-i="' + ii + '" title="تكرار"><i class="mdi mdi-content-copy"></i></button>' +
              '<button type="button" class="btn btn-sm btn-icon text-danger" data-act="item-del" data-s="' + si + '" data-i="' + ii + '" title="حذف"><i class="mdi mdi-close"></i></button></div>' +
              (io ? '<div class="row g-2 ojlb-item-b">' + t.items.map(function (f) { return control(f, it, si, ii); }).join('') + '</div>' : '') + '</div>';
          });
          body += '<button type="button" class="btn btn-sm btn-outline-primary mt-2" data-act="item-add" data-s="' + si + '"><i class="mdi mdi-plus"></i> إضافة عنصر</button></div>';
        }
        body += '<div class="row g-2 ojlb-sec-opts"><div class="col-md-6"><label class="form-label">خلفية القسم</label><select class="form-select form-select-sm" data-s="' + si + '" data-sec="bg">' +
          Object.keys(BG).map(function (k) { return '<option value="' + k + '"' + (s.bg === k ? ' selected' : '') + '>' + BG[k] + '</option>'; }).join('') + '</select></div>' +
          '<div class="col-md-6"><label class="form-label">معرّف للربط <small class="text-muted">(للأزرار: #المعرّف)</small></label><input class="form-control form-control-sm" dir="ltr" data-s="' + si + '" data-sec="anchor" value="' + esc(s.anchor || '') + '" placeholder="form"></div></div></div>';
      }
      return '<div class="ojfb-field' + (isOpen ? ' is-open' : '') + (s.hidden ? ' is-hidden' : '') + '" draggable="true" data-si="' + si + '">' +
        '<div class="ojfb-head"><span class="ojfb-grip" aria-hidden="true"><i class="mdi mdi-drag-vertical"></i></span>' +
        '<button type="button" class="ojfb-toggle" data-act="toggle" data-s="' + si + '" aria-expanded="' + isOpen + '" title="' + esc(t.label) + '"><i class="mdi ' + esc(t.icon) + ' ojlb-ico" aria-hidden="true"></i>' +
        '<span class="ojlb-tt"><small>' + esc(t.label) + '</small><span class="ojfb-title">' + esc(summary(s)) + '</span></span>' + (s.hidden ? '<span class="badge bg-label-secondary">مخفي</span>' : '') + '</button>' +
        '<span class="ojfb-tools">' +
        '<button type="button" class="btn btn-sm btn-icon" data-act="up" data-s="' + si + '" title="أعلى"' + (si === 0 ? ' disabled' : '') + '><i class="mdi mdi-arrow-up"></i></button>' +
        '<button type="button" class="btn btn-sm btn-icon" data-act="down" data-s="' + si + '" title="أسفل"' + (si === sections.length - 1 ? ' disabled' : '') + '><i class="mdi mdi-arrow-down"></i></button>' +
        '<button type="button" class="btn btn-sm btn-icon" data-act="hide" data-s="' + si + '" title="' + (s.hidden ? 'إظهار' : 'إخفاء') + '"><i class="mdi ' + (s.hidden ? 'mdi-eye-off-outline' : 'mdi-eye-outline') + '"></i></button>' +
        '<button type="button" class="btn btn-sm btn-icon" data-act="dup" data-s="' + si + '" title="تكرار"><i class="mdi mdi-content-copy"></i></button>' +
        '<button type="button" class="btn btn-sm btn-icon text-danger" data-act="del" data-s="' + si + '" title="حذف"><i class="mdi mdi-delete-outline"></i></button>' +
        '</span></div>' + body + '</div>';
    }).join('');
    schedule();
  }

  /* أزرار إضافة الأقسام */
  document.getElementById('ojlTypes').innerHTML = Object.keys(TYPES).map(function (k) {
    return '<button type="button" class="ojlb-type" data-add="' + k + '" title="' + esc(TYPES[k].desc) + '"><i class="mdi ' + esc(TYPES[k].icon) + '"></i><span>' + esc(TYPES[k].label) + '</span></button>';
  }).join('');
  editor.addEventListener('click', function (e) {
    var b = e.target.closest('[data-add]');
    if (!b) return;
    var s = blank(b.getAttribute('data-add'));
    sections.push(s); openSec = s.id; render(); follow = s.id;
    var el = list.lastElementChild; if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });

  var preset = document.getElementById('ojlPreset');
  preset.addEventListener('change', function () {
    var p = PRESETS[preset.value];
    if (!p) return;
    var apply = function () { sections = p(); openSec = null; render(); preset.value = ''; };
    if (sections.length && window.Swal) {
      Swal.fire({ title: 'استبدال الأقسام الحالية؟', icon: 'question', showCancelButton: true, confirmButtonText: 'استبدال', cancelButtonText: 'إلغاء' })
        .then(function (r) { if (r.isConfirmed) apply(); else preset.value = ''; });
    } else apply();
  });

  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    var si = +b.getAttribute('data-s'), s = sections[si], act = b.getAttribute('data-act'), ii = +b.getAttribute('data-i');
    if (!s) return;
    if (act === 'toggle') { openSec = openSec === s.id ? null : s.id; if (openSec) follow = s.id; }
    else if (act === 'up' && si > 0) sections.splice(si - 1, 0, sections.splice(si, 1)[0]);
    else if (act === 'down' && si < sections.length - 1) sections.splice(si + 1, 0, sections.splice(si, 1)[0]);
    else if (act === 'hide') s.hidden = !s.hidden;
    else if (act === 'dup') { var c = JSON.parse(JSON.stringify(s)); c.id = rid(); c.anchor = ''; sections.splice(si + 1, 0, c); openSec = c.id; }
    else if (act === 'del') {
      Swal.fire({ title: 'حذف القسم؟', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
        .then(function (r) { if (r.isConfirmed) { sections.splice(si, 1); render(); } });
      return;
    }
    else if (act === 'item-toggle') openItem[s.id] = openItem[s.id] === ii ? -1 : ii;
    else if (act === 'item-up' && ii > 0) { s.items.splice(ii - 1, 0, s.items.splice(ii, 1)[0]); openItem[s.id] = ii - 1; }
    else if (act === 'item-dup') { s.items.splice(ii + 1, 0, JSON.parse(JSON.stringify(s.items[ii]))); openItem[s.id] = ii + 1; }
    else if (act === 'item-del') s.items.splice(ii, 1);
    else if (act === 'item-add') { s.items.push({}); openItem[s.id] = s.items.length - 1; }
    render();
  });

  function onEdit(e) {
    var el = e.target, si = el.getAttribute('data-s');
    if (si === null) return;
    var s = sections[+si];
    if (!s) return;
    var secProp = el.getAttribute('data-sec');
    if (secProp) {
      s[secProp] = secProp === 'anchor' ? el.value.toLowerCase().replace(/[^a-z0-9-]/g, '') : el.value;
      hidden.value = JSON.stringify(sections); schedule();
      return;
    }
    var k = el.getAttribute('data-k');
    if (!k) return;
    var ii = el.getAttribute('data-i');
    var target = ii === '' ? (s.data = s.data || {}) : (s.items[+ii] = s.items[+ii] || {});
    target[k] = el.type === 'checkbox' ? el.checked : el.value;
    hidden.value = JSON.stringify(sections);
    if (k === 'title' || k === 'title_en' || k === 'name' || k === 'q') {
      if (ii === '') { var tt = el.closest('.ojfb-field').querySelector('.ojfb-title'); if (tt) tt.textContent = summary(s); }
      else { var it = el.closest('.ojlb-item'); var bt = it && it.querySelector('.ojlb-item-t'); if (bt) bt.lastChild.textContent = itemSummary(s, s.items[+ii], +ii); }
    }
    if (el.tagName === 'SELECT' || el.type === 'checkbox') { if (e.type === 'change') render(); return; }
    if (e.type === 'change' && el.closest('.ojlb-img-row')) { render(); return; }
    schedule();
  }
  list.addEventListener('input', onEdit);
  list.addEventListener('change', onEdit);

  /* سحب لإعادة ترتيب الأقسام */
  var dragFrom = null;
  list.addEventListener('dragstart', function (e) {
    var c = e.target.closest && e.target.closest('.ojfb-field');
    if (!c || e.target.closest('input,textarea,select,.ojfb-body')) { e.preventDefault(); return; }
    dragFrom = +c.getAttribute('data-si'); c.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', String(dragFrom)); } catch (x) {}
  });
  list.addEventListener('dragover', function (e) {
    if (dragFrom === null) return;
    e.preventDefault();
    list.querySelectorAll('.is-over').forEach(function (x) { x.classList.remove('is-over'); });
    var c = e.target.closest('.ojfb-field'); if (c) c.classList.add('is-over');
  });
  list.addEventListener('drop', function (e) {
    e.preventDefault();
    var c = e.target.closest('.ojfb-field');
    if (c && dragFrom !== null) { var to = +c.getAttribute('data-si'); if (to !== dragFrom) sections.splice(to, 0, sections.splice(dragFrom, 1)[0]); }
    dragFrom = null; render();
  });
  list.addEventListener('dragend', function () { dragFrom = null; list.querySelectorAll('.is-drag,.is-over').forEach(function (x) { x.classList.remove('is-drag', 'is-over'); }); });

  /* رفع الصور + مكتبة الوسائط */
  editor.addEventListener('click', function (e) {
    var b = e.target.closest('[data-upload]');
    if (!b) return;
    var target = editor.querySelector(b.getAttribute('data-upload'));
    var fi = document.createElement('input');
    fi.type = 'file'; fi.accept = 'image/*';
    fi.onchange = function () {
      if (!fi.files[0]) return;
      var fd = new FormData(); fd.append('action', 'upload'); fd.append('file', fi.files[0]);
      b.disabled = true; b.classList.add('oj-busy');
      fetch('api/media?action=upload', { method: 'POST', body: fd, credentials: 'same-origin', headers: { '_csrf': csrf(), 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.status || !d.item) throw new Error((d && d.message) || 'فشل الرفع');
          target.value = d.item.url;
          target.dispatchEvent(new Event('input', { bubbles: true }));
          target.dispatchEvent(new Event('change', { bubbles: true }));
          toast('success', 'رُفعت الصورة');
        })
        .catch(function (err) { Swal.fire('تعذّر الرفع', err.message || '', 'error'); })
        .then(function () { b.disabled = false; b.classList.remove('oj-busy'); });
    };
    fi.click();
  });
  $(document).on('media-picker:selected', function (ev, file) {
    var btn = file && file.trigger;
    if (!btn || !editor.contains(btn)) return;
    var target = editor.querySelector(btn.getAttribute('data-target'));
    if (!target) return;
    target.value = file.url;
    target.dispatchEvent(new Event('input', { bubbles: true }));
    target.dispatchEvent(new Event('change', { bubbles: true }));
  });

  /* الرابط المختصر */
  var slug = document.getElementById('ojlSlug'), slugView = document.getElementById('ojlSlugView'), titleEn = editor.querySelector('[name="title_en"]');
  var paintSlug = function () { slugView.textContent = (slug.value || '').toLowerCase().replace(/[^a-z0-9-]+/g, '-') || (titleEn.value || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'slug'; };
  slug.addEventListener('input', paintSlug); titleEn.addEventListener('input', paintSlug);

  /* اللون */
  var color = document.getElementById('ojlColor'), pick = document.getElementById('ojlColorPick');
  pick.addEventListener('input', function () { color.value = pick.value; schedule(); });
  color.addEventListener('input', function () { if (/^#[0-9a-f]{6}$/i.test(color.value)) pick.value = color.value; });

  var standalone = document.getElementById('ojlStandalone');
  var paintMode = function () { editor.classList.toggle('is-embedded', !standalone.checked); };
  standalone.addEventListener('change', paintMode); paintMode();

  /* =====================================================================
     المعاينة المباشرة (HTML من الخادم داخل iframe)
     ===================================================================== */
  var frame = document.getElementById('ojlFrame'), box = document.getElementById('ojlBox'), stage = document.getElementById('ojlStage');
  var pvState = document.getElementById('ojlPvState'), card = document.getElementById('ojlPreviewCard');
  var pv = { lang: langMode === 'en' ? 'en' : 'ar', dev: 'desktop', timer: 0, seq: 0, scroll: 0 };
  var follow = null;
  var DESK = 1280, MOB = 390;

  function settings() {
    var o = {};
    editor.querySelectorAll('[name^="settings["]').forEach(function (el) {
      var k = el.name.slice(9, -1);
      if (el.type === 'checkbox') { if (el.checked) o[k] = 1; else if (!(k in o)) o[k] = 0; }
      else if (el.type === 'hidden') { if (!(k in o)) o[k] = el.value; }
      else o[k] = el.value;
    });
    return o;
  }
  function fit() {
    var doc = frame.contentDocument;
    if (!doc || !doc.documentElement) return;
    var w = pv.dev === 'mobile' ? MOB : DESK;
    var scale = Math.min(1, Math.max(200, stage.clientWidth - 24) / w);
    frame.style.width = w + 'px';
    var hgt = Math.max(300, doc.documentElement.scrollHeight);
    frame.style.height = hgt + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    box.style.width = (w * scale) + 'px';
    box.style.height = (hgt * scale) + 'px';
    box.classList.toggle('is-mobile', pv.dev === 'mobile');
    pv.scale = scale;
  }
  function load() {
    var seq = ++pv.seq;
    pvState.textContent = 'جارٍ التحديث…';
    pv.scroll = stage.scrollTop;
    api({ action: 'preview', lang: pv.lang, title: editor.querySelector('[name="title"]').value, title_en: titleEn.value, slug: slug.value, sections: sections, settings: settings() }, 'html')
      .done(function (html) {
        if (seq !== pv.seq) return;
        frame.srcdoc = html;
      })
      .fail(function () { pvState.textContent = 'تعذّر التحديث'; });
  }
  function schedule() { clearTimeout(pv.timer); pv.timer = setTimeout(load, 450); }

  frame.addEventListener('load', function () {
    var doc = frame.contentDocument;
    if (!doc) return;
    pvState.textContent = '';
    // لا تنقّل ولا إرسال داخل المعاينة
    doc.addEventListener('click', function (e) {
      var a = e.target.closest('a'); if (a) e.preventDefault();
      var sec = e.target.closest('[data-sec]');
      if (sec) {
        var id = sec.getAttribute('data-sec');
        openSec = id; render();
        var idx = sections.findIndex(function (x) { return x.id === id; });
        var el = list.children[idx]; if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }, true);
    doc.addEventListener('submit', function (e) { e.preventDefault(); e.stopImmediatePropagation(); toast('info', 'هذه معاينة — لا يُرسل النموذج'); }, true);
    var st = doc.createElement('style');
    st.textContent = '[data-sec]{cursor:pointer;transition:box-shadow .15s}[data-sec]:hover{box-shadow:inset 0 0 0 3px rgba(96,60,247,.35)}[data-sec].pv-cur{box-shadow:inset 0 0 0 3px #603cf7}';
    doc.head.appendChild(st);
    if (openSec) { var cur = doc.querySelector('[data-sec="' + openSec + '"]'); if (cur) cur.classList.add('pv-cur'); }
    fit();
    setTimeout(fit, 350); setTimeout(fit, 1200);
    if (follow) {
      var target = doc.querySelector('[data-sec="' + follow + '"]');
      if (target) stage.scrollTo({ top: Math.max(0, target.offsetTop * (pv.scale || 1) - 20), behavior: 'smooth' });
      follow = null;
    } else stage.scrollTop = pv.scroll;
  });
  card.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    var attr = b.hasAttribute('data-pv-lang') ? 'data-pv-lang' : (b.hasAttribute('data-pv-dev') ? 'data-pv-dev' : null);
    if (!attr) return;
    if (attr === 'data-pv-lang') pv.lang = b.getAttribute(attr); else pv.dev = b.getAttribute(attr);
    b.parentNode.querySelectorAll('[' + attr + ']').forEach(function (x) { x.classList.toggle('is-on', x === b); });
    if (attr === 'data-pv-dev') { fit(); stage.scrollTop = 0; } else load();
  });
  editor.addEventListener('input', function (e) { if (!e.target.closest('#ojlList')) schedule(); });
  editor.addEventListener('change', function (e) { if (!e.target.closest('#ojlList')) schedule(); });
  window.addEventListener('resize', fit);

  editor.addEventListener('submit', function () { hidden.value = JSON.stringify(sections); }, true);

  // صفحة جديدة: ابدأ بقالب «منتج أو خدمة» حتى لا تكون فارغة
  if (!sections.length && editor.getAttribute('data-new') === '1') sections = PRESETS.product();
  render();
})();
