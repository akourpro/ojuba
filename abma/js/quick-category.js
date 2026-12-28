(function () {
    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }

    $(document).on('click', '[data-oj-newcat]', function () {
        var btn = this;
        var mode = btn.getAttribute('data-lang-mode') || 'both';
        var both = mode === 'both';
        var select = $(btn).closest('.col-md-6, .col-12, .mb-3').find('select[name="category"]');
        if (!select.length) select = $('select[name="category"]').first();

        var html = '<div style="text-align:start">'
            + '<label class="form-label" for="ojNewCatAr">' + (both ? 'اسم التصنيف (عربي)' : 'اسم التصنيف') + '</label>'
            + '<input id="ojNewCatAr" class="form-control mb-3" autocomplete="off">'
            + (both ? '<label class="form-label" for="ojNewCatEn">اسم التصنيف (إنجليزي)</label><input id="ojNewCatEn" class="form-control" dir="ltr" autocomplete="off">' : '')
            + '</div>';

        Swal.fire({
            title: 'تصنيف جديد',
            html: html,
            showCancelButton: true,
            confirmButtonText: 'إضافة',
            cancelButtonText: 'إلغاء',
            focusConfirm: false,
            didOpen: function () { var i = document.getElementById('ojNewCatAr'); if (i) i.focus(); },
            preConfirm: function () {
                var ar = (document.getElementById('ojNewCatAr').value || '').trim();
                var enEl = document.getElementById('ojNewCatEn');
                var en = enEl ? (enEl.value || '').trim() : '';
                if (both ? (!ar || !en) : !ar) {
                    Swal.showValidationMessage(both ? 'اكتب اسم التصنيف بالعربي والإنجليزي' : 'اكتب اسم التصنيف');
                    return false;
                }
                return $.ajax({
                    type: 'POST',
                    url: 'api/blog_categories',
                    headers: { '_csrf': $('meta[name="_csrf"]').attr('content') },
                    data: JSON.stringify({ action: 'add', name: ar, name_en: en }),
                    dataType: 'json',
                    contentType: 'application/json'
                }).then(function (res) {
                    if (!res || !res.status || !res.id) {
                        Swal.showValidationMessage((res && res.message) || 'تعذّرت إضافة التصنيف');
                        return false;
                    }
                    return res;
                }, function () {
                    Swal.showValidationMessage('تعذّر الاتصال بالخادم');
                    return false;
                });
            }
        }).then(function (r) {
            if (!r.isConfirmed || !r.value) return;
            var c = r.value;
            var label = c.name + (both && c.name_en ? ' - ' + c.name_en : '');
            var opt = $('<option>').val(c.id).html(esc(label));
            var first = select.find('option[value=""]');
            if (first.length) opt.insertAfter(first); else select.prepend(opt);
            select.val(String(c.id)).trigger('change');
            Swal.fire({ icon: 'success', title: 'تمت إضافة التصنيف واختياره', timer: 1600, showConfirmButton: false });
        });
    });
})();
