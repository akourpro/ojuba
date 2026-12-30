$(document).ready(function () {
  $(".orders_table").each(function () {
    var $t = $(this);
    if ($.fn.dataTable.isDataTable(this)) return;

    var cols = $t.find("thead tr:first th").length;
    $t.find("tbody tr").each(function () {
      var $c = $(this).children("td,th");
      if ($c.length === 1 && cols > 1) $(this).remove();
    });
    $t.DataTable({
      language: document.documentElement.lang === "en" ? {} : {
        url: "../js/ar.json",
      },
    });
  });
});
