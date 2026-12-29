(function () {
  var box = document.getElementById('ojTrash');
  if (!box || box.hasAttribute('data-ready') || !window.jQuery) return;
  box.setAttribute('data-ready', '');
  var $ = window.jQuery, owner = box.getAttribute('data-owner') === '1';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function api(p) { return $.ajax({ type: 'POST', url: 'api/content', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(p), dataType: 'json', contentType: 'application/json' }); }
  function load() {
    api({ action: 'trash_list' }).done(function (r) {
      var items = (r && r.items) || [];
      if (!items.length) { box.innerHTML = '<div class="oj-empty text-center py-5"><i class="mdi mdi-delete-empty-outline" style="font-size:2.6rem;opacity:.5"></i><div class="mt-2">السلة فارغة</div></div>'; return; }
      box.innerHTML = '<div class="table-responsive"><table class="table" data-oj-raw><thead><tr><th>النوع</th><th>العنوان</th><th>حُذف</th><th>يُحذف نهائياً</th><th></th></tr></thead><tbody>' +
        items.map(function (x) {
          return '<tr><td><span class="badge bg-label-secondary">' + esc(x.type_label) + '</span></td><td>' + esc(x.name) + '</td>' +
            '<td><span title="' + esc(x.deleted_at) + '">' + esc(x.ago) + '</span>' + (x.by ? '<div class="small text-muted">' + esc(x.by) + '</div>' : '') + '</td>' +
            '<td>' + (x.days_left > 0 ? 'بعد ' + x.days_left + ' يوماً' : 'قريباً') + '</td>' +
            '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary" data-op="restore" data-type="' + x.type + '" data-id="' + x.id + '"><i class="mdi mdi-restore"></i> استعادة</button> ' +
            (owner ? '<button type="button" class="btn btn-sm btn-outline-danger" data-op="purge" data-type="' + x.type + '" data-id="' + x.id + '"><i class="mdi mdi-delete-forever-outline"></i> حذف نهائي</button>' : '') + '</td></tr>';
        }).join('') + '</tbody></table></div>';
    }).fail(function () { box.innerHTML = '<div class="text-danger">تعذّر تحميل السلة.</div>'; });
  }
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-op]'); if (!b) return;
    var op = b.getAttribute('data-op');
    var go = function () {
      b.disabled = true;
      api({ action: 'bulk', type: b.getAttribute('data-type'), op: op, ids: [parseInt(b.getAttribute('data-id'), 10)] }).done(function (r) {
        if (r && r.status && r.count) { window.Swal && Swal.fire({ icon: 'success', title: op === 'restore' ? 'استُعيد بحالته السابقة' : 'حُذف نهائياً', timer: 1400, showConfirmButton: false }); load(); }
        else { b.disabled = false; window.Swal && Swal.fire({ icon: 'error', title: (r && r.message) || 'تعذّر التنفيذ' }); }
      }).fail(function () { b.disabled = false; });
    };
    if (op === 'purge' && window.Swal) {
      Swal.fire({ icon: 'warning', title: 'حذف نهائي؟', text: 'سيُحذف العنصر وصوره ومراجعاته ولا يمكن استعادته.', showCancelButton: true, confirmButtonText: 'حذف نهائي', cancelButtonText: 'إلغاء', confirmButtonColor: '#d64545' })
        .then(function (res) { if (res.isConfirmed) go(); });
    } else go();
  });
  load();
})();
