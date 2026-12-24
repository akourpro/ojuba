/* محرّر المحتوى (Summernote) — إعداد أُعجوبة
   - شريط أدوات مجمّع + ثابت أعلى المحرر أثناء التمرير
   - الصور المرفوعة/الملصقة/المسحوبة تُرفع لمكتبة الوسائط (api/media) بدل base64 داخل النص
   - زر "مكتبة الوسائط" لإدراج صورة أو رابط ملف موجود
   - زر اتجاه النص (RTL/LTR) للفقرة الحالية، وعدّاد كلمات/أحرف/وقت قراءة
   - آمن مع PJAX: يهيّئ فقط ما لم يُهيّأ بعد */
(function ($) {
    if (!$ || !$.fn || !$.fn.summernote) return;

    var MAX_MB = 15;

    function csrf() {
        var m = document.querySelector('meta[name="_csrf"]');
        return m ? m.content : '';
    }

    function toast(icon, title) {
        if (window.Swal) Swal.fire({ icon: icon, title: title, toast: true, position: 'top-start', showConfirmButton: false, timer: 3000 });
    }

    function uploadFile(file) {
        var fd = new FormData();
        fd.append('action', 'upload');
        fd.append('file', file);
        return fetch('api/media?action=upload', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { '_csrf': csrf(), 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (!d || !d.status || !d.item) throw new Error((d && d.message) || 'فشل الرفع');
            return d.item;
        });
    }

    function stats(html) {
        var text = $('<div>').html(String(html || '').replace(/</g, ' <')).text().replace(/\s+/g, ' ').trim();
        var words = text ? text.split(' ').length : 0;
        return { words: words, chars: text.length, mins: Math.max(1, Math.round(words / 200)) };
    }

    function fmt(n) { return Number(n).toLocaleString('ar-EG'); }

    /* ---------- أزرار مخصّصة ---------- */
    function mediaButton(context) {
        var ui = $.summernote.ui;
        return ui.button({
            contents: '<i class="mdi mdi-image-multiple-outline"></i>',
            tooltip: 'إدراج من مكتبة الوسائط',
            click: function () {
                var $note = context.layoutInfo.note;
                $note.summernote('saveRange');
                var btn = $('<button type="button" class="media-picker-btn d-none" data-mode="reference" data-title="إدراج من مكتبة الوسائط"></button>').appendTo('body');
                $(document).one('media-picker:selected.ojEditor', function (e, item) {
                    if (item.trigger !== btn[0]) return;
                    $note.summernote('restoreRange');
                    if ((item.mime || '').indexOf('image/') === 0) {
                        $note.summernote('insertImage', item.url, function ($img) {
                            $img.attr('alt', (item.original_name || '').replace(/\.[^.]+$/, '')).css('max-width', '100%');
                        });
                    } else {
                        $note.summernote('createLink', { text: item.original_name || item.filename, url: item.url, isNewWindow: true });
                    }
                });
                btn.trigger('click');
                setTimeout(function () { btn.remove(); }, 0);
            }
        }).render();
    }

    function dirButton(context) {
        var ui = $.summernote.ui;
        return ui.button({
            contents: '<i class="mdi mdi-format-textdirection-r-to-l"></i>',
            tooltip: 'تبديل اتجاه الفقرة (عربي/إنجليزي)',
            click: function () {
                var $editable = context.layoutInfo.editable;
                var sel = window.getSelection();
                if (!sel || !sel.rangeCount) return;
                var node = sel.getRangeAt(0).startContainer;
                if (node.nodeType === 3) node = node.parentNode;
                var block = $(node).closest('p,h1,h2,h3,h4,h5,h6,li,blockquote,pre,div,td', $editable[0]);
                if (!block.length || block[0] === $editable[0]) return;
                var ltr = (block.attr('dir') || $editable.attr('dir') || 'rtl') !== 'ltr';
                block.attr('dir', ltr ? 'ltr' : 'rtl').css('text-align', ltr ? 'left' : 'right');
                context.layoutInfo.note.val(context.invoke('code')).trigger('summernote.change');
            }
        }).render();
    }

    /* ---------- التهيئة ---------- */
    function init(el) {
        var $el = $(el);
        if ($el.data('ojEditor') || $el.next('.note-editor').length) return;
        $el.data('ojEditor', 1);

        var $status;
        function updateCount(html) {
            if (!$status) return;
            var s = stats(html);
            $status.find('[data-c=w]').text(fmt(s.words));
            $status.find('[data-c=c]').text(fmt(s.chars));
            $status.find('[data-c=m]').text(fmt(s.mins));
        }

        $el.summernote({
            lang: 'ar-AR',
            placeholder: $el.attr('placeholder') || 'اكتب المحتوى هنا…',
            minHeight: 260,
            maxHeight: null,
            dialogsInBody: true,
            disableDragAndDrop: false,
            tabsize: 2,
            styleTags: [
                'p',
                { title: 'عنوان رئيسي', tag: 'h2', className: '', value: 'h2' },
                { title: 'عنوان فرعي', tag: 'h3', className: '', value: 'h3' },
                { title: 'عنوان صغير', tag: 'h4', className: '', value: 'h4' },
                'blockquote', 'pre'
            ],
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'italic', 'underline', 'strikethrough', 'clear']],
                ['color', ['forecolor', 'backcolor']],
                ['para', ['ul', 'ol', 'paragraph', 'ojDir']],
                ['insert', ['link', 'ojMedia', 'picture', 'video', 'table', 'hr']],
                ['view', ['undo', 'redo', 'codeview', 'fullscreen']]
            ],
            buttons: { ojMedia: mediaButton, ojDir: dirButton },
            popover: {
                image: [
                    ['image', ['resizeFull', 'resizeHalf', 'resizeQuarter', 'resizeNone']],
                    ['float', ['floatLeft', 'floatRight', 'floatNone']],
                    ['remove', ['removeMedia']]
                ],
                link: [['link', ['linkDialogShow', 'unlink']]],
                table: [
                    ['add', ['addRowDown', 'addRowUp', 'addColLeft', 'addColRight']],
                    ['delete', ['deleteRow', 'deleteCol', 'deleteTable']]
                ]
            },
            callbacks: {
                onInit: function () {
                    var $editor = $el.next('.note-editor');
                    $editor.addClass('oj-editor');
                    $status = $('<div class="oj-ed-status">' +
                        '<span><i class="mdi mdi-text"></i> <b data-c="w">٠</b> كلمة</span>' +
                        '<span><b data-c="c">٠</b> حرف</span>' +
                        '<span><i class="mdi mdi-clock-outline"></i> <b data-c="m">١</b> د قراءة</span>' +
                        '<span class="oj-ed-up" hidden><i class="mdi mdi-loading mdi-spin"></i> جارٍ رفع الصور…</span>' +
                        '<span class="oj-ed-hint">اسحب الصور إلى المحرر أو الصقها مباشرة</span>' +
                        '</div>');
                    var $bar = $editor.find('.note-statusbar');
                    if ($bar.length) $bar.prepend($status); else $editor.append($status);
                    updateCount($el.summernote('code'));
                },
                onChange: function (contents) {
                    $el.val(contents);
                    updateCount(contents);
                },
                onChangeCodeview: function (code) {
                    $el.val(code);
                    updateCount(code);
                },
                onImageUpload: function (files) {
                    var list = Array.prototype.slice.call(files || []);
                    if (!list.length) return;
                    var $up = $status ? $status.find('.oj-ed-up') : $();
                    $up.prop('hidden', false);
                    var jobs = list.map(function (file) {
                        if (!/^image\//.test(file.type)) { toast('error', 'الملف ليس صورة: ' + file.name); return Promise.resolve(); }
                        if (file.size > MAX_MB * 1024 * 1024) { toast('error', 'الصورة أكبر من ' + MAX_MB + ' ميغابايت'); return Promise.resolve(); }
                        return uploadFile(file).then(function (item) {
                            $el.summernote('insertImage', item.url, function ($img) {
                                $img.attr('alt', (file.name || '').replace(/\.[^.]+$/, '')).css('max-width', '100%');
                            });
                        }).catch(function (err) { toast('error', err.message || 'تعذّر رفع الصورة'); });
                    });
                    Promise.all(jobs).then(function () { $up.prop('hidden', true); });
                }
            }
        });

        // عند الحفظ أثناء وضع الكود: أعِد المحرر للوضع العادي ليُحفظ آخر تعديل
        $el.closest('form').on('submit.ojEditor', function () {
            if ($el.summernote('codeview.isActivated')) $el.summernote('codeview.deactivate');
            $el.val($el.summernote('code'));
        });
    }

    $('.contents').each(function () { init(this); });
})(window.jQuery);
