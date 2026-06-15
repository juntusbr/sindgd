(function () {
    function cleanCode(value) {
        return String(value || '').replace(/\D+/g, '').slice(0, 3);
    }

    function spinner(input, loading) {
        if (!input) return;

        input.setAttribute('aria-busy', loading ? 'true' : 'false');
        input.classList.toggle('cnpj-lookup-loading', loading);

        const parent = input.parentElement;
        if (!parent) return;

        if (window.getComputedStyle(parent).position === 'static') {
            parent.style.position = 'relative';
        }

        let loader = parent.querySelector(':scope > .cnpj-lookup-spinner');

        if (loading && !loader) {
            loader = document.createElement('span');
            loader.className = 'cnpj-lookup-spinner spinner-border spinner-border-sm text-orange';
            loader.setAttribute('role', 'status');
            loader.setAttribute('aria-hidden', 'true');
            parent.appendChild(loader);
        }

        if (loader) loader.hidden = !loading;
    }

    function bind(options) {
        const input = document.querySelector(options.bankSelector || '#bankCodeFebraban');
        if (!input) return;

        let lastCode = '';
        let abortController = null;

        input.addEventListener('input', () => {
            const digits = cleanCode(input.value);
            input.value = digits;

            if (digits.length < 3 || digits === lastCode) return;

            lastCode = digits;

            if (abortController) abortController.abort();

            abortController = new AbortController();
            spinner(input, true);

            fetch(`https://brasilapi.com.br/api/banks/v1/${digits}`, {
                signal: abortController.signal,
            })
                .then((response) => {
                    if (!response.ok) {
                        throw Object.assign(new Error('not_found'), {type: 'not_found'});
                    }
                    return response.json();
                })
                .then((data) => {
                    const fullName = data?.fullName || data?.full_name || data?.name || '';

                    if (!fullName) {
                        throw Object.assign(new Error('not_found'), {type: 'not_found'});
                    }

                    if (typeof options.onFetched === 'function') {
                        options.onFetched({
                            code: digits,
                            name: data.name || '',
                            fullName,
                            ispb: data.ispb || '',
                            raw: data,
                        });
                    }
                })
                .catch((error) => {
                    if (error.name === 'AbortError') return;

                    if (typeof options.onNotFound === 'function') {
                        options.onNotFound(error.type === 'not_found');
                    } else if (typeof window.showToast === 'function') {
                        window.showToast(
                            error.type === 'not_found'
                                ? 'Banco não encontrado. Preencha o nome manualmente.'
                                : 'Não foi possível consultar a BrasilAPI. Preencha o nome manualmente.'
                        );
                    }
                })
                .finally(() => spinner(input, false));
        });
    }

    window.SindGBankLookup = {bind, cleanCode};
}());
