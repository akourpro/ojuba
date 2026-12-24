/* سجل القوالب (جهة المتجر) — حذف القوالب + نسخ الروابط/المفتاح. آمن مع PJAX. */
(function () {
  var $ = window.jQuery;
  var toast = function (icon, title) { if (window.Swal) Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2200 }); };
  var go = function (url) { url = new URL(url, location.href).href; if (window.OJ && OJ.go) OJ.go(url); else location.href = url; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  $(document).on('click', '.oj-copy[data-copy]', function () {
    var t = this.getAttribute('data-copy');
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { toast('success', 'تم النسخ'); }, function () { window.prompt('انسخ:', t); });
  });
  $(document).on('change', '#tsHome', function () {
    var on = this.checked;
    $.ajax({ type: 'POST', url: 'api/themestore', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ action: 'set_home', on: on ? 1 : 0 }) })
      .done(function (res) { toast(res.status ? 'success' : 'error', res.message || ''); });
  });
  $(document).on('click', '.oj-ts-del', function () {
    var id = this.getAttribute('data-id'), name = this.getAttribute('data-name');
    Swal.fire({ title: 'حذف القالب من السجل؟', html: 'سيختفي «' + esc(name) + '» من الفهرس ويُحذف ملفه. المواقع التي ثبّتته تحتفظ بنسختها.', icon: 'warning', showCancelButton: true, confirmButtonText: 'حذف', cancelButtonText: 'إلغاء', confirmButtonColor: '#dc3545' })
      .then(function (r) {
        if (!r.isConfirmed) return;
        $.ajax({ type: 'POST', url: 'api/themestore', dataType: 'json', contentType: 'application/json', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify({ action: 'delete', id: id }) })
          .done(function (res) { if (res.status) { toast('success', res.message); go('themestore'); } else Swal.fire('خطأ', res.message || '', 'error'); })
          .fail(function () { Swal.fire('خطأ', 'تعذّر تنفيذ الطلب', 'error'); });
      });
  });
})();
