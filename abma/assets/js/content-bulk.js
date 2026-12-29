(function () {
  var $ = window.jQuery;
  var TYPES = { blogs: 'مقال', pages: 'صفحة', services: 'خدمة', portfolio: 'عمل' };

  function api(payload) {
    return $.ajax({ type: 'POST', url: 'api/content', headers: { '_csrf': $('meta[name="_csrf"]').attr('content') }, data: JSON.stringify(payload), dataType: 'json', contentType: 'application/json' });
  }
  function toast(icon, title) { if (window.Swal) Swal.fire({ icon: icon, title: title, timer: 1600, showConfirmButton: false }); }
  function reload() { if (window.OJ && OJ.go) OJ.go(location.href); else location.reload(); }

  function rowId(tr) {
    var d = tr.querySelector('[data-action="delete"][data-id]');
    return d ? parseInt(d.getAttribute('data-id'), 10) || 0 : 0;
  }

  function init(table) {
    if (!table || table.hasAttribute('data-oj-bulk-ready') || !$) return;
    table.setAttribute('data-oj-bulk-ready', '');
    var type = table.getAttribute('data-oj-bulk');
    if (!TYPES[type]) return;

    var headRow = table.querySelector('thead tr');
    if (headRow) {
      var th = document.createElement('th');
      th.className = 'oj-bk-cell';
      th.innerHTML = '<input type="checkbox" class="form-check-input" aria-label="تحديد الكل" data-bk-all>';
      headRow.insertBefore(th, headRow.firstChild);
    }
    table.querySelectorAll('tbody tr').forEach(function (tr) {
      var id = rowId(tr);
      var td = document.createElement('td');
      td.className = 'oj-bk-cell';
      td.innerHTML = id ? '<input type="checkbox" class="form-check-input" data-bk-id="' + id + '" aria-label="تحديد">' : '';
      tr.insertBefore(td, tr.firstChild);

      var menu = tr.querySelector('.dropdown-menu');
      if (menu && id && !menu.querySelector('[data-bk-dup]')) {
        var dup = document.createElement('span');
        dup.className = 'dropdown-item text-info';
        dup.setAttribute('data-bk-dup', id);
        dup.style.cursor = 'pointer';
        dup.innerHTML = '<i class="mdi mdi-content-copy"></i> تكرار';
        var edit = menu.querySelector('.edit');
        menu.insertBefore(dup, edit ? edit.nextSibling : menu.firstChild);
      }
    });

    var bar = document.createElement('div');
    bar.className = 'oj-bk-bar';
    bar.innerHTML = '<span class="oj-bk-count"></span>' +
      '<button type="button" class="btn btn-sm btn-outline-success" data-bk-op="publish"><i class="mdi mdi-eye-outline"></i> نشر</button>' +
      '<button type="button" class="btn btn-sm btn-outline-secondary" data-bk-op="hide"><i class="mdi mdi-eye-off-outline"></i> إخفاء</button>' +
      '<button type="button" class="btn btn-sm btn-outline-danger" data-bk-op="trash"><i class="mdi mdi-delete-outline"></i> نقل للسلة</button>' +
      '<a class="btn btn-sm btn-link ms-auto" href="trash"><i class="mdi mdi-delete-restore"></i> سلة المحذوفات</a>';
    var holder = table.closest('.card') || table.parentNode;
    holder.parentNode.insertBefore(bar, holder);

    function selected() { return [].map.call(table.querySelectorAll('[data-bk-id]:checked'), function (c) { return parseInt(c.getAttribute('data-bk-id'), 10); }); }
    function sync() {
      var n = selected().length;
      bar.classList.toggle('has-sel', n > 0);
      bar.querySelector('.oj-bk-count').textContent = n ? ('تم تحديد ' + n) : '';
      bar.querySelectorAll('[data-bk-op]').forEach(function (b) { b.disabled = !n; });
    }
    table.addEventListener('change', function (e) {
      if (e.target.matches('[data-bk-all]')) {
        table.querySelectorAll('tbody tr').forEach(function (tr) {
          var c = tr.querySelector('[data-bk-id]');
          if (c && tr.offsetParent !== null) c.checked = e.target.checked;
        });
      }
      sync();
    });
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('[data-bk-op]'); if (!b) return;
      var ids = selected(); if (!ids.length) return;
      var op = b.getAttribute('data-bk-op');
      var go = function () {
        b.disabled = true;
        api({ action: 'bulk', type: type, op: op, ids: ids }).done(function (r) {
          if (r && r.status) { toast('success', op === 'trash' ? ('نُقل ' + r.count + ' إلى سلة المحذوفات') : ('تم تحديث ' + r.count)); reload(); }
          else { b.disabled = false; window.Swal && Swal.fire({ icon: 'error', title: (r && r.message) || 'تعذّر التنفيذ' }); }
        }).fail(function () { b.disabled = false; });
      };
      if (op === 'trash' && window.Swal) {
        Swal.fire({ icon: 'warning', title: 'نقل ' + ids.length + ' إلى سلة المحذوفات؟', text: 'يمكن استعادتها خلال 30 يوماً.', showCancelButton: true, confirmButtonText: 'نقل', cancelButtonText: 'إلغاء' })
          .then(function (res) { if (res.isConfirmed) go(); });
      } else go();
    });
    table.addEventListener('click', function (e) {
      var d = e.target.closest('[data-bk-dup]'); if (!d) return;
      e.preventDefault();
      api({ action: 'duplicate', type: type, id: parseInt(d.getAttribute('data-bk-dup'), 10) }).done(function (r) {
        if (r && r.status) {
          toast('success', 'أُنشئت نسخة مخفية');
          setTimeout(function () { if (window.OJ && OJ.go) OJ.go(r.edit); else location.href = r.edit; }, 700);
        } else window.Swal && Swal.fire({ icon: 'error', title: (r && r.message) || 'تعذّر النسخ' });
      });
    });
    sync();
  }

  function run() { setTimeout(function () { document.querySelectorAll('table[data-oj-bulk]').forEach(init); }, 0); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
  document.addEventListener('oj:page', run);
})();
