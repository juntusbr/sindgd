(function () {
    'use strict';

    function getToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function isSameOrigin(url) {
        try {
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    var originalFetch = window.fetch;
    if (typeof originalFetch !== 'function') {
        return;
    }

    window.fetch = function (input, init) {
        var url = (typeof input === 'string') ? input : (input && input.url) || '';
        var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();

        if (method === 'GET' || method === 'HEAD' || !isSameOrigin(url)) {
            return originalFetch(input, init);
        }

        var token = getToken();
        if (!token) {
            return originalFetch(input, init);
        }

        if (input instanceof Request) {
            var headers = new Headers(input.headers);
            headers.set('X-CSRF-Token', token);
            input = new Request(input, { headers: headers });
            return originalFetch(input, init);
        }

        init = init || {};
        var mergedHeaders = new Headers(init.headers || {});
        mergedHeaders.set('X-CSRF-Token', token);
        init.headers = mergedHeaders;

        return originalFetch(input, init);
    };
})();
