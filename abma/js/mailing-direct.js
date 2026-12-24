// إرسال بريدي مباشر — تحليل قائمة الإيميلات، معاينة الرسالة (نص/HTML)، وإرسالها
// عبر api/mailing (action=send_direct) بدون إنشاء حملة أو جهات اتصال.

function directParseEmails() {
  var raw = $("#directEmails").val() || "";
  var parts = raw.split(/[\s,;]+/).map(function (s) { return s.trim(); }).filter(function (s) { return s !== ""; });
  var seen = {};
  var unique = [];
  parts.forEach(function (e) {
    var key = e.toLowerCase();
    if (!seen[key]) {
      seen[key] = true;
      unique.push(e);
    }
  });
  return unique;
}

function directEmailLooksValid(email) {
  // فحص أساسي بجهة العميل فقط للتوجيه السريع — الفحص الحقيقي (filter_var) يتم بالخادم دائماً
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

function directEscapeHtml(str) {
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

// يطابق تماماً التحويل الفعلي بجهة الخادم (abma/api/mailing.php، action=send_direct)
// حتى تكون المعاينة مطابقة 100% لما سيصل فعلاً للمستلم
function directBuildBody() {
  var isHtml = $("#contentTypeHtml").is(":checked");
  var raw = $("#directBody").val() || "";
  if (isHtml) {
    return raw;
  }
  return directEscapeHtml(raw).replace(/\r\n|\r|\n/g, "<br />\n");
}

$(document).on("change", "#directEmails", function () {
  var emails = directParseEmails();
  $("#emailsCount").text(emails.length ? ("تم رصد " + emails.length + " بريد إلكتروني") : "");
});
$(document).on("keyup", "#directEmails", function () {
  var emails = directParseEmails();
  $("#emailsCount").text(emails.length ? ("تم رصد " + emails.length + " بريد إلكتروني") : "");
});

$(document).on("click", "#previewDirectBtn", function () {
  var subject = $("#directSubject").val() || "(بدون عنوان)";
  var body = directBuildBody();
  var doc = '<!DOCTYPE html><html dir="rtl" lang="ar"><head><meta charset="utf-8">' +
    '<style>body{font-family:Tahoma,Arial,sans-serif;padding:16px;color:#222;}</style>' +
    '</head><body>' + body + '</body></html>';

  $("#previewSubjectLabel").text(subject);
  var frame = document.getElementById("previewDirectFrame");
  frame.srcdoc = doc;

  var modalEl = document.getElementById("previewDirectModal");
  var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
  modal.show();
});

$(document).on("click", "#sendDirectBtn", function () {
  var emails = directParseEmails();
  var subject = ($("#directSubject").val() || "").trim();
  var body = ($("#directBody").val() || "").trim();
  var contentType = $("#contentTypeHtml").is(":checked") ? "html" : "text";

  if (emails.length === 0) {
    Swal.fire({ icon: "error", title: "أدخل بريداً إلكترونياً واحداً على الأقل" });
    return;
  }
  var invalidLooking = emails.filter(function (e) { return !directEmailLooksValid(e); });
  if (invalidLooking.length > 0) {
    Swal.fire({
      icon: "warning",
      title: "بعض العناوين لا تبدو بريداً إلكترونياً صحيحاً",
      html: "سيتم تجاهلها تلقائياً عند الإرسال:<br><code>" + invalidLooking.map(directEscapeHtml).join("</code>, <code>") + "</code>",
    });
  }
  if (subject === "") {
    Swal.fire({ icon: "error", title: "عنوان الرسالة مطلوب" });
    return;
  }
  if (body === "") {
    Swal.fire({ icon: "error", title: "محتوى الرسالة مطلوب" });
    return;
  }

  Swal.fire({
    title: "إرسال إلى " + emails.length + " بريد إلكتروني؟",
    text: "لا يمكن التراجع عن هذا الإجراء بعد الإرسال.",
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "نعم، أرسل",
    cancelButtonText: "تراجع",
  }).then(function (result) {
    if (!result.isConfirmed) return;

    Swal.fire({
      title: "جاري الإرسال ...",
      allowOutsideClick: false,
      didOpen: function () { Swal.showLoading(); },
    });

    $.ajax({
      type: "POST",
      url: "api/mailing",
      headers: { _csrf: $('meta[name="_csrf"]').attr("content") },
      data: JSON.stringify({
        action: "send_direct",
        emails: emails,
        subject: subject,
        content_type: contentType,
        body: body,
      }),
      dataType: "json",
    }).done(function (data) {
      if (data.status) {
        var extra = "";
        if (data.invalid_emails && data.invalid_emails.length > 0) {
          extra = "<br><small class=\"text-muted\">تم تجاهل: " + data.invalid_emails.map(directEscapeHtml).join(", ") + "</small>";
        }
        Swal.fire({ icon: "success", title: data.message, html: extra || undefined });
        $("#directEmails").val("");
        $("#emailsCount").text("");
      } else {
        Swal.fire({ icon: "error", title: data.message || "تعذّر الإرسال" });
      }
    }).fail(function () {
      Swal.fire({ icon: "error", title: "تعذّر الاتصال بالخادم" });
    });
  });
});
