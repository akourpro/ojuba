// language file
languCookies = Cookies.get("lang");
if (!languCookies) {
  Cookies.set("lang", "ar", { secure: true, sameSite: "strict" });
  languCookies = "ar";
}
if (languCookies == "en") {
  languFile = "enjs.php";
} else {
  languFile = "arjs.php";
}
var langu;
// مسار ملفات اللغة يُشتق من مكان هذا الملف نفسه (js/functions.js) — يعمل بأي مجلد تثبيت بلا تعديل
var ojLangBase = (function () {
  var sc = document.currentScript || [].slice.call(document.getElementsByTagName("script")).filter(function (x) { return /js\/functions\.js/.test(x.src); })[0];
  return sc && sc.src ? sc.src.replace(/js\/functions\.js.*$/, "includes/lang/") : "includes/lang/";
})();
$.ajax({
  url: ojLangBase + languFile,
  dataType: "json",
  async: false,
  dataType: "json",
  success: function (languSrc) {
    langu = languSrc;
  },
});

// csrf
const csrf_token = $('meta[name="_csrf"]').attr("content");

// sweet alert
function sweet(type, title, text, link, close = false) {
  switch (type) {
    case "error":
      colorbtn = "#dc3545";
      break;
    case "success":
      colorbtn = "#218838";
      break;
    case "warning":
      colorbtn = "#ffc107";
      break;
    case "info":
      colorbtn = "#17a2b8";
      break;
    case "question":
      colorbtn = "#17a2b8";
      break;
    default:
      colorbtn = "#218838";
  }
  Swal.fire({
    icon: type,
    title: title,
    html: `` + text + ``,
    confirmButtonText: langu.ok,
    confirmButtonColor: colorbtn,
    showCloseButton: true,
  }).then((result) => {
    if (result.isConfirmed) {
      if (close) {
        window.close();
      } else {
        if (link == "here") {
          window.location = window.location.href;
        } else if (link == "undefined" || link == null) {
          // do nothing
        }else{
          window.location = link;
        }
      }
    } else {
      if (close) {
        window.close();
      } else {
        if (link == "here") {
          window.location = window.location.href;
        } else if (link == "undefined" || link == null) {
          // do nothing
        }else{
          window.location = link;
        }
      }
    }
  });
}