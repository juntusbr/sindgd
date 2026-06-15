(function () {
    function onlyDigits(value) {
        return String(value || '').replace(/\D+/g, '');
    }

    function formatZipCode(value) {
        const digits = onlyDigits(value).slice(0, 8);

        if (digits.length <= 5) {
            return digits;
        }

        return `${digits.slice(0, 5)}-${digits.slice(5)}`;
    }

    function setValue(selector, value) {
        if (!selector) {
            return;
        }

        const element = document.querySelector(selector);

        if (!element) {
            return;
        }

        element.value = value || '';
        element.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function toast(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
        }
    }

    function spinner(input, loading) {
        if (!input) {
            return;
        }

        input.setAttribute('aria-busy', loading ? 'true' : 'false');
        input.classList.toggle('cep-lookup-loading', loading);

        const parent = input.parentElement;

        if (!parent) {
            return;
        }

        if (window.getComputedStyle(parent).position === 'static') {
            parent.style.position = 'relative';
        }

        let element = parent.querySelector(':scope > .cep-lookup-spinner');

        if (loading && !element) {
            element = document.createElement('span');
            element.className = 'cep-lookup-spinner spinner-border spinner-border-sm text-orange';
            element.setAttribute('role', 'status');
            element.setAttribute('aria-hidden', 'true');
            parent.appendChild(element);
        }

        if (element) {
            element.hidden = !loading;
        }
    }

    function ensureStyles() {
        if (document.getElementById('cepLookupStyles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'cepLookupStyles';
        style.textContent = '.cep-lookup-loading{padding-right:2.25rem}.cep-lookup-spinner{position:absolute;right:.75rem;bottom:.65rem;width:1rem;height:1rem;color:#F97316}';
        document.head.appendChild(style);
    }

    function resolveInternalCity(localidade, uf, options, sourceData) {
        if (!options.resolveCity || !localidade || !uf) {
            return Promise.resolve(null);
        }

        return fetch('/api/master-data/cities/resolve/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({name: localidade, uf}),
        })
            .then((response) => response.json().then((payload) => ({response, payload})))
            .then(({response, payload}) => {
                if (response.ok && payload.success) {
                    if (typeof options.onResolvedCity === 'function') {
                        options.onResolvedCity(payload.data);
                    }

                    return payload.data;
                }

                const message = payload.message || 'Cidade fora da base territorial do sindicato';

                if (typeof options.onCityNotFound === 'function') {
                    options.onCityNotFound(message, {
                        name: localidade,
                        uf,
                        code_ibge: sourceData && sourceData.ibge ? sourceData.ibge : '',
                        reference_zip_code: sourceData && sourceData.cep ? formatZipCode(sourceData.cep) : '',
                    });
                } else {
                    toast(message);
                }

                if (!options.preserveCityOnNotFound) {
                    setValue(options.fields.city, '');
                    setValue(options.fields.uf, '');
                }

                return null;
            });
    }

    function fillAddress(data, options) {
        const fields = options.fields || {};

        setValue(fields.zipCode, formatZipCode(data.cep || ''));
        setValue(fields.address, data.logradouro || '');
        setValue(fields.district, data.bairro || '');
        setValue(fields.city, data.localidade || '');
        setValue(fields.uf, data.uf || '');
        setValue(fields.codeIbge, data.ibge || '');
    }

    function bind(options) {
        ensureStyles();

        const input = document.querySelector(options.zipSelector);

        if (!input) {
            return;
        }

        let lastZip = '';
        let abortController = null;

        input.addEventListener('input', () => {
            input.value = formatZipCode(input.value);
            const zip = onlyDigits(input.value);

            if (zip.length !== 8 || zip === lastZip) {
                return;
            }

            lastZip = zip;

            if (abortController) {
                abortController.abort();
            }

            abortController = new AbortController();
            spinner(input, true);

            fetch(`https://viacep.com.br/ws/${zip}/json/`, {signal: abortController.signal})
                .then((response) => response.json())
                .then((data) => {
                    if (data.erro) {
                        toast('CEP não encontrado.');
                        return null;
                    }

                    fillAddress(data, options);
                    return resolveInternalCity(data.localidade, data.uf, options, data);
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') {
                        toast('Não foi possível consultar o CEP.');
                    }
                })
                .finally(() => spinner(input, false));
        });
    }

    window.SindGCepLookup = {bind};
}());
