(function () {
    function cleanCnae(value) {
        return String(value || '').replace(/\D+/g, '').slice(0, 7);
    }

    function formatCnae(digits) {
        if (digits.length < 7) {
            return digits;
        }

        return `${digits.slice(0, 2)}.${digits.slice(2, 4)}-${digits.slice(4, 5)}-${digits.slice(5, 7)}`;
    }

    function spinner(input, loading) {
        if (!input) {
            return;
        }

        input.setAttribute('aria-busy', loading ? 'true' : 'false');
        input.classList.toggle('cnpj-lookup-loading', loading);

        const parent = input.parentElement;

        if (!parent) {
            return;
        }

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

        if (loader) {
            loader.hidden = !loading;
        }
    }

    function ensureStyles() {
        if (document.getElementById('cnpjLookupStyles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'cnpjLookupStyles';
        style.textContent = '.cnpj-lookup-loading{padding-right:2.25rem}.cnpj-lookup-spinner{position:absolute;right:.75rem;bottom:.65rem;width:1rem;height:1rem;color:#F97316}';
        document.head.appendChild(style);
    }

    function bind(options) {
        ensureStyles();

        const input = document.querySelector(options.cnaeSelector || '#cnae_code');

        if (!input) {
            return;
        }

        let lastCode = '';
        let abortController = null;

        input.addEventListener('input', () => {
            const digits = cleanCnae(input.value);
            input.value = digits.length >= 7 ? formatCnae(digits) : digits;

            if (digits.length < 7 || digits === lastCode) {
                return;
            }

            lastCode = digits;

            if (abortController) {
                abortController.abort();
            }

            abortController = new AbortController();
            spinner(input, true);

            fetch(`https://servicodados.ibge.gov.br/api/v2/cnae/subclasses/${digits}`, {
                signal: abortController.signal,
            })
                .then((response) => {
                    if (!response.ok) {
                        throw Object.assign(new Error('not_found'), {type: 'not_found'});
                    }

                    return response.json();
                })
                .then((data) => {
                    const raw = Array.isArray(data) ? data[0] : data;

                    if (!raw || !raw.descricao) {
                        throw Object.assign(new Error('not_found'), {type: 'not_found'});
                    }

                    const descricao = raw.descricao.trim();
                    const result = {
                        codigo: formatCnae(digits),
                        descricao: descricao.charAt(0).toUpperCase() + descricao.slice(1).toLowerCase(),
                        raw,
                    };

                    if (typeof options.onFetched === 'function') {
                        options.onFetched(result);
                    }
                })
                .catch((error) => {
                    if (error.name === 'AbortError') {
                        return;
                    }

                    if (typeof options.onNotFound === 'function') {
                        options.onNotFound(error.type === 'not_found');
                    } else if (typeof window.showToast === 'function') {
                        window.showToast(
                            error.type === 'not_found'
                                ? 'CNAE não encontrado na base do IBGE. Preencha a descrição manualmente.'
                                : 'Não foi possível consultar o IBGE. Preencha a descrição manualmente.'
                        );
                    }
                })
                .finally(() => spinner(input, false));
        });
    }

    window.SindGCnaeLookup = {bind, cleanCnae, formatCnae};
}());
