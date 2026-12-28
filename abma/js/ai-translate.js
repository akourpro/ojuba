(function () {
  if (window.ojAiTranslateInit) return;
  var b64e = function (s) { return btoa(unescape(encodeURIComponent(s))); };
  var b64d = function (s) { return decodeURIComponent(escape(atob(s))); };
  var SKIP = /(^|_)(slug|url|link|image|img|icon|email|phone|whatsapp|color|video|youtube|file|gallery)(_|$)/i;

  function isEditor(el) { return window.jQuery && jQuery(el).next('.note-editor').length > 0; }
  function getVal(el) { return isEditor(el) ? jQuery(el).summernote('code') : el.value; }
  function setVal(el, v) {
    if (isEditor(el)) jQuery(el).summernote('code', v);
    else { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); }
  }
  function empty(v) { return !v || !String(v).replace(/<[^>]*>|&nbsp;|\s/g, ''); }
  function holder(el) {
    if (isEditor(el)) return jQuery(el).next('.note-editor')[0];
    return el.closest('.form-floating, .input-group') || el;
  }

  function addButton(target, source, from) {
    if (target.dataset.ojAi) return;
    target.dataset.ojAi = '1';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'oj-ai-btn';
    btn.innerHTML = '<i class="mdi mdi-translate"></i> ' + (from === 'ar' ? 'ترجم من العربية' : 'ترجم من الإنجليزية');
    btn.title = 'ترجمة بالذكاء الاصطناعي';
    btn.addEventListener('click', function () {
      var text = getVal(source);
      if (empty(text)) { Swal.fire({ icon: 'info', title: from === 'ar' ? 'الحقل العربي فارغ' : 'الحقل الإنجليزي فارغ' }); return; }
      var go = function () {
        btn.disabled = true;
        var old = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> جارٍ الترجمة…';
        jQuery.ajax({
          type: 'POST', url: 'api/ai', dataType: 'json', contentType: 'application/json', timeout: 160000,
          headers: { '_csrf': jQuery('meta[name="_csrf"]').attr('content') },
          data: JSON.stringify({ action: 'translate', from: from, html: isEditor(source) || /<[a-z][^>]*>/i.test(text), text_b64: b64e(text) })
        }).done(function (r) {
          if (r.status && r.text_b64) setVal(target, b64d(r.text_b64));
          else Swal.fire({ icon: 'error', title: 'لم تنجح الترجمة', text: r.message || '' });
        }).fail(function () {
          Swal.fire({ icon: 'error', title: 'تعذّر الاتصال', text: 'حاول مرة أخرى.' });
        }).always(function () { btn.disabled = false; btn.innerHTML = old; });
      };
      if (!empty(getVal(target))) {
        Swal.fire({ icon: 'question', title: 'استبدال النص الحالي؟', text: 'الحقل يحتوي نصاً، ستحلّ الترجمة محله.', showCancelButton: true, confirmButtonText: 'ترجم واستبدل', cancelButtonText: 'إلغاء' })
          .then(function (res) { if (res.isConfirmed) go(); });
      } else go();
    });
    var h = holder(target);
    var bar = document.createElement('div');
    bar.className = 'oj-ai-bar';
    bar.appendChild(btn);
    h.parentNode.insertBefore(bar, h.nextSibling);
  }

  function scan(root) {
    (root || document).querySelectorAll('form input[type=text][name$="_en"], form textarea[name$="_en"]').forEach(function (en) {
      var base = en.name.slice(0, -3);
      if (!base || SKIP.test(base)) return;
      var form = en.form;
      if (!form) return;
      var ar = form.querySelector('[name="' + base + '"]');
      if (!ar || (ar.tagName !== 'TEXTAREA' && ar.type !== 'text')) return;
      addButton(en, ar, 'ar');
      addButton(ar, en, 'en');
    });
  }

  function run() { setTimeout(scan, 400); }
  window.ojAiTranslateInit = true;
  if (document.readyState !== 'loading') run(); else document.addEventListener('DOMContentLoaded', run);
  document.addEventListener('oj:page', run);
})();
