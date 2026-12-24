/* The admin pages send the CSRF token in a "_csrf" header. nginx drops header names with an
   underscore, so every request that carries it also carries the same value as "X-CSRF-Token". */
(function () {
    var set = XMLHttpRequest.prototype.setRequestHeader;
    XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
        set.call(this, name, value);
        if (String(name).toLowerCase() === '_csrf') set.call(this, 'X-CSRF-Token', value);
    };
    if (!window.fetch) return;
    var fetch0 = window.fetch;
    window.fetch = function (input, init) {
        if (init && init.headers) {
            var h = new Headers(init.headers);
            if (h.has('_csrf') && !h.has('X-CSRF-Token')) {
                h.set('X-CSRF-Token', h.get('_csrf'));
                init = Object.assign({}, init, { headers: h });
            }
        }
        return fetch0.call(this, input, init);
    };
})();
