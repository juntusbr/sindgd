(function () {
    function cleanCnpj(value) {
        return String(value || '').toUpperCase().replace(/[^A-Z0-9]+/g, '').slice(0, 14);
    }

    function onlyDigits(value) {
        return String(value || '').replace(/\D+/g, '');
    }

    function formatCnpj(value) {
        const clean = cleanCnpj(value);

        if (clean.length <= 2) {
            return clean;
        }

        if (clean.length <= 5) {
            return `${clean.slice(0, 2)}.${clean.slice(2)}`;
        }

        if (clean.length <= 8) {
            return `${clean.slice(0, 2)}.${clean.slice(2, 5)}.${clean.slice(5)}`;
        }

        if (clean.length <= 12) {
            return `${clean.slice(0, 2)}.${clean.slice(2, 5)}.${clean.slice(5, 8)}/${clean.slice(8)}`;
        }

        return `${clean.slice(0, 2)}.${clean.slice(2, 5)}.${clean.slice(5, 8)}/${clean.slice(8, 12)}-${clean.slice(12)}`;
    }

    function isValidFormat(clean) {
        return /^[A-Z0-9]{12}\d{2}$/.test(clean) && new Set(clean.split('')).size > 1;
    }

    function isNumericCnpj(clean) {
        return /^\d{14}$/.test(clean);
    }

    function validateCheckDigits(clean) {
        const vals = clean.split('').map((c) => (c >= '0' && c <= '9' ? +c : c.charCodeAt(0) - 55));
        const calc = (weights) => {
            const sum = weights.reduce((acc, w, i) => acc + vals[i] * w, 0);
            const r = sum % 11;
            return r < 2 ? 0 : 11 - r;
        };
        const d1 = calc([5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        const d2 = calc([6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        return vals[12] === d1 && vals[13] === d2;
    }

    function formatZipCode(value) {
        const digits = onlyDigits(value).slice(0, 8);

        if (digits.length <= 5) {
            return digits;
        }

        return `${digits.slice(0, 5)}-${digits.slice(5)}`;
    }

    function formatCnae(value) {
        const digits = onlyDigits(value).slice(0, 7);

        if (digits.length !== 7) {
            return '';
        }

        return `${digits.slice(0, 2)}.${digits.slice(2, 4)}-${digits.slice(4, 5)}-${digits.slice(5)}`;
    }

    function formatMoneyBR(value) {
        const amount = Number(value || 0);

        if (!Number.isFinite(amount)) {
            return '';
        }

        return amount.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function toast(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
        }
    }

    function element(selector) {
        return selector ? document.querySelector(selector) : null;
    }

    function setIfEmpty(selector, value, autoFilledSelectors, dispatchInput) {
        const target = element(selector);
        const nextValue = String(value || '').trim();

        if (!target || nextValue === '' || String(target.value || '').trim() !== '') {
            return false;
        }

        target.value = nextValue;
        autoFilledSelectors.add(selector);
        target.dispatchEvent(new Event('change', {bubbles: true}));

        if (dispatchInput) {
            target.dispatchEvent(new Event('input', {bubbles: true}));
        }

        return true;
    }

    function clearAutoFilled(autoFilledSelectors) {
        const clearedSelectors = Array.from(autoFilledSelectors);

        autoFilledSelectors.forEach((selector) => {
            const target = element(selector);

            if (!target) {
                return;
            }

            target.value = '';
            target.dispatchEvent(new Event('change', {bubbles: true}));
            target.dispatchEvent(new Event('input', {bubbles: true}));
        });
        autoFilledSelectors.clear();

        return clearedSelectors;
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

    function resolveActivity(cnaeCode, options, description) {
        if (!options.resolveActivity || !cnaeCode) {
            return Promise.resolve(null);
        }

        return fetch('/api/master-data/activities/resolve/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({cnae_code: cnaeCode}),
        })
            .then((response) => response.json().then((payload) => ({response, payload})))
            .then(({response, payload}) => {
                if (response.ok && payload.success) {
                    if (typeof options.onResolvedActivity === 'function') {
                        options.onResolvedActivity(payload.data);
                    }

                    return payload.data;
                }

                const message = payload.message || 'CNAE fora da base econômica do sindicato';

                if (typeof options.onActivityNotFound === 'function') {
                    options.onActivityNotFound(message, {cnae_code: cnaeCode, description: description || ''});
                } else {
                    toast(message);
                }

                return null;
            });
    }

    function resolveCompanySize(data, options) {
        if (!options.resolveCompanySize) {
            return Promise.resolve(null);
        }

        const description = String(data.descricao_porte || data.porte || '').trim();
        const code = data.codigo_porte ?? null;

        if (description === '' && code === null) {
            return Promise.resolve(null);
        }

        return fetch('/api/master-data/company-sizes/resolve/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                codigo_porte: code,
                porte: data.porte || '',
                descricao_porte: description,
            }),
        })
            .then((response) => response.json().then((payload) => ({response, payload})))
            .then(({response, payload}) => {
                if (response.ok && payload.success) {
                    if (typeof options.onResolvedCompanySize === 'function') {
                        options.onResolvedCompanySize(payload.data);
                    }

                    return payload.data;
                }

                const message = payload.message || 'Porte fora da base do sindicato';
                const meta = {
                    codigo_porte: code,
                    porte: data.porte || '',
                    descricao_porte: description,
                    suggestion: payload.data && payload.data.suggestion ? payload.data.suggestion : null,
                };

                if (typeof options.onCompanySizeNotFound === 'function') {
                    options.onCompanySizeNotFound(message, meta);
                } else {
                    toast(message);
                }

                return null;
            });
    }

    function fillCompany(data, options, autoFilledSelectors) {
        const fields = options.fields || {};
        const phone = data.ddd_telefone_1 || data.ddd_telefone_2 || '';

        setIfEmpty(fields.razaoSocial, data.razao_social, autoFilledSelectors, false);
        setIfEmpty(fields.nomeFantasia, data.nome_fantasia, autoFilledSelectors, false);
        setIfEmpty(fields.capitalSocial, formatMoneyBR(data.capital_social), autoFilledSelectors, false);
        setIfEmpty(fields.zipCode, formatZipCode(data.cep || ''), autoFilledSelectors, true);
        setIfEmpty(fields.address, data.logradouro, autoFilledSelectors, false);
        setIfEmpty(fields.number, data.numero, autoFilledSelectors, false);
        setIfEmpty(fields.district, data.bairro, autoFilledSelectors, false);
        setIfEmpty(fields.complement, data.complemento, autoFilledSelectors, false);
        setIfEmpty(fields.phone, phone, autoFilledSelectors, true);
        setIfEmpty(fields.email, data.email, autoFilledSelectors, false);

        if (typeof options.onFetched === 'function') {
            options.onFetched(data);
        }

        return Promise.all([
            resolveActivity(formatCnae(data.cnae_fiscal || data.cnae_fiscal_principal || ''), options, data.cnae_fiscal_descricao || ''),
            resolveCompanySize(data, options),
        ]);
    }

    function bind(options) {
        ensureStyles();

        const input = element(options.cnpjSelector || '#cnpj');

        if (!input) {
            return;
        }

        const autoFilledSelectors = new Set();
        let lastCnpj = '';
        let abortController = null;

        input.addEventListener('input', () => {
            if (typeof options.enabled === 'function' && !options.enabled(input)) {
                return;
            }

            input.value = formatCnpj(input.value);
            const cnpj = cleanCnpj(input.value);

            if (cnpj !== lastCnpj && autoFilledSelectors.size > 0) {
                const clearedSelectors = clearAutoFilled(autoFilledSelectors);

                if (typeof options.onAutoFillCleared === 'function') {
                    options.onAutoFillCleared(clearedSelectors);
                }
            }

            if (cnpj.length < 14) {
                lastCnpj = '';

                if (abortController) {
                    abortController.abort();
                    abortController = null;
                }

                spinner(input, false);
                return;
            }

            if (cnpj === lastCnpj) {
                return;
            }

            lastCnpj = cnpj;

            if (!isValidFormat(cnpj)) {
                const clearedSelectors = clearAutoFilled(autoFilledSelectors);

                if (typeof options.onAutoFillCleared === 'function') {
                    options.onAutoFillCleared(clearedSelectors);
                }

                toast('CNPJ inválido. Use 14 posições, com os 2 últimos caracteres numéricos.');
                return;
            }

            if (!validateCheckDigits(cnpj)) {
                const clearedSelectors = clearAutoFilled(autoFilledSelectors);

                if (typeof options.onAutoFillCleared === 'function') {
                    options.onAutoFillCleared(clearedSelectors);
                }

                toast('CNPJ inválido — dígitos verificadores incorretos.');
                return;
            }

            if (!isNumericCnpj(cnpj)) {
                toast('CNPJ alfanumérico (novo formato 2026) — preenchimento automático não disponível. Preencha os dados manualmente.');
                return;
            }

            if (abortController) {
                abortController.abort();
            }

            abortController = new AbortController();
            spinner(input, true);

            fetch(`https://brasilapi.com.br/api/cnpj/v1/${cnpj}`, {signal: abortController.signal})
                .then((response) => {
                    if (response.status === 404) {
                        throw Object.assign(new Error('not_found'), {type: 'not_found'});
                    }

                    if (!response.ok) {
                        throw new Error(`BrasilAPI CNPJ returned ${response.status}`);
                    }

                    return response.json();
                })
                .then((data) => fillCompany(data, options, autoFilledSelectors))
                .catch((error) => {
                    if (error.name === 'AbortError') {
                        return;
                    }

                    const clearedSelectors = clearAutoFilled(autoFilledSelectors);

                    if (typeof options.onAutoFillCleared === 'function') {
                        options.onAutoFillCleared(clearedSelectors);
                    }

                    console.error('Erro na consulta de CNPJ', error);

                    if (error.type === 'not_found') {
                        toast('CNPJ não encontrado na Receita Federal. Preencha os dados manualmente.');
                    } else {
                        toast('Não foi possível consultar o CNPJ. Tente novamente ou preencha manualmente.');
                    }
                })
                .finally(() => spinner(input, false));
        });
    }

    window.SindGCnpjLookup = {bind, cleanCnpj, formatCnpj};
}());
