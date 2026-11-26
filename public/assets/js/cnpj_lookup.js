(function () {
    const BRASIL_API_URL = 'https://brasilapi.com.br/api/cnpj/v1/';
    const CNPJA_URL = 'https://open.cnpja.com/office/';
    const PROVIDER_TIMEOUT_MS = 10000;
    const lookupCache = new Map();
    const lookupInflight = new Map();
    const limitations = {
        brasilapi: 'BrasilAPI: serviço comunitário sem cota fixa publicada, sujeito a bloqueio temporário (HTTP 429).',
        cnpja: 'CNPJJá público: até 5 consultas por minuto por IP; dados de estabelecimentos ativos podem ter até 45 dias de defasagem.',
    };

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
        const vals = clean.split('').map((c) => c.charCodeAt(0) - 48);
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

    function hasValue(value) {
        if (value === null || value === undefined) {
            return false;
        }

        if (typeof value === 'string') {
            return value.trim() !== '';
        }

        return !Array.isArray(value) || value.length > 0;
    }

    function normalizedComparison(value) {
        return String(value ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ')
            .trim();
    }

    function uniqueBy(items, keyFactory) {
        const result = new Map();

        (items || []).forEach((item) => {
            const key = keyFactory(item);

            if (!key) {
                return;
            }

            const current = result.get(key);
            const score = Object.values(item || {}).filter(hasValue).length;
            const currentScore = current ? Object.values(current).filter(hasValue).length : -1;

            if (!current || score > currentScore) {
                result.set(key, item);
            }
        });

        return Array.from(result.values());
    }

    function brasilEmails(data) {
        return uniqueBy([
            ...(Array.isArray(data.emails) ? data.emails : []),
            ...(hasValue(data.email) ? [{address: String(data.email).trim(), ownership: '', domain: String(data.email).split('@')[1] || '', source: 'BrasilAPI'}] : []),
        ], (item) => normalizedComparison(item.address));
    }

    function brasilPhones(data) {
        const raw = [data.ddd_telefone_1, data.ddd_telefone_2].filter(hasValue);
        return uniqueBy([
            ...(Array.isArray(data.phones) ? data.phones : []),
            ...raw.map((number) => ({number: onlyDigits(number), type: '', source: 'BrasilAPI'})),
        ], (item) => onlyDigits(item.number));
    }

    function normalizeBrasilApi(data) {
        const normalized = {...(data || {})};
        normalized.emails = brasilEmails(normalized);
        normalized.phones = brasilPhones(normalized);
        normalized.qsa = Array.isArray(normalized.qsa) ? normalized.qsa.map((member) => ({...member, source: member.source || 'BrasilAPI'})) : [];
        normalized.cnaes_secundarios = Array.isArray(normalized.cnaes_secundarios) ? normalized.cnaes_secundarios : [];
        return normalized;
    }

    function normalizeCnpja(data) {
        const company = data && data.company ? data.company : {};
        const address = data && data.address ? data.address : {};
        const status = data && data.status ? data.status : {};
        const mainActivity = data && data.mainActivity ? data.mainActivity : {};
        const size = company.size || {};
        const nature = company.nature || {};
        const emails = (Array.isArray(data && data.emails) ? data.emails : []).map((email) => ({
            address: String(email.address || '').trim(),
            ownership: email.ownership || '',
            domain: email.domain || '',
            source: 'CNPJJá',
        })).filter((email) => email.address !== '');
        const phones = (Array.isArray(data && data.phones) ? data.phones : []).map((phone) => ({
            number: `${phone.area || ''}${phone.number || ''}`,
            area: phone.area || '',
            local_number: phone.number || '',
            type: phone.type || '',
            source: 'CNPJJá',
        })).filter((phone) => onlyDigits(phone.number) !== '');
        const members = Array.isArray(company.members) ? company.members : [];

        return {
            cnpj: data.taxId || '',
            razao_social: company.name || '',
            nome_fantasia: data.alias || '',
            capital_social: company.equity ?? null,
            cep: address.zip || '',
            logradouro: address.street || '',
            numero: address.number || '',
            bairro: address.district || '',
            municipio: address.city || '',
            uf: address.state || '',
            complemento: address.details || '',
            codigo_municipio_ibge: address.municipality ?? null,
            pais: address.country ? address.country.name : '',
            codigo_pais: address.country ? address.country.id : null,
            ddd_telefone_1: phones[0] ? phones[0].number : '',
            ddd_telefone_2: phones[1] ? phones[1].number : '',
            email: emails[0] ? emails[0].address : '',
            emails,
            phones,
            cnae_fiscal: mainActivity.id ?? null,
            cnae_fiscal_descricao: mainActivity.text || '',
            cnaes_secundarios: (Array.isArray(data.sideActivities) ? data.sideActivities : []).map((activity) => ({
                codigo: activity.id,
                descricao: activity.text || '',
            })),
            codigo_porte: size.id ?? null,
            porte: size.acronym || size.text || '',
            descricao_porte: size.text || '',
            natureza_juridica: nature.text || '',
            codigo_natureza_juridica: nature.id ?? null,
            opcao_pelo_simples: company.simples ? company.simples.optant : null,
            data_opcao_pelo_simples: company.simples ? company.simples.since : null,
            historico_simples: company.simples && Array.isArray(company.simples.history) ? company.simples.history : [],
            opcao_pelo_mei: company.simei ? company.simei.optant : null,
            data_opcao_pelo_mei: company.simei ? company.simei.since : null,
            historico_mei: company.simei && Array.isArray(company.simei.history) ? company.simei.history : [],
            situacao_cadastral: status.id ?? null,
            descricao_situacao_cadastral: status.text || '',
            data_situacao_cadastral: data.statusDate || null,
            data_inicio_atividade: data.founded || null,
            identificador_matriz_filial: data.head === true ? 1 : (data.head === false ? 2 : null),
            descricao_identificador_matriz_filial: data.head === true ? 'MATRIZ' : (data.head === false ? 'FILIAL' : ''),
            qsa: members.map((member) => {
                const person = member.person || {};
                const role = member.role || {};
                return {
                    nome_socio: person.name || '',
                    cnpj_cpf_do_socio: person.taxId || '',
                    faixa_etaria: person.age || '',
                    qualificacao_socio: role.text || '',
                    codigo_qualificacao_socio: role.id ?? null,
                    data_entrada_sociedade: member.since || null,
                    identificador_de_socio: person.id || '',
                    pais: person.country ? person.country.name : '',
                    codigo_pais: person.country ? person.country.id : null,
                    tipo_socio: person.type || '',
                    source: 'CNPJJá',
                };
            }),
            suframa: Array.isArray(data.suframa) ? data.suframa : [],
            cnpja_updated_at: data.updated || null,
        };
    }

    const mergeScalarFields = [
        'cnpj', 'razao_social', 'nome_fantasia', 'capital_social', 'cep', 'logradouro', 'numero', 'bairro',
        'municipio', 'uf', 'complemento', 'codigo_municipio_ibge', 'pais', 'codigo_pais', 'ddd_telefone_1',
        'ddd_telefone_2', 'email', 'cnae_fiscal', 'cnae_fiscal_descricao', 'codigo_porte', 'porte',
        'descricao_porte', 'natureza_juridica', 'codigo_natureza_juridica', 'opcao_pelo_simples',
        'data_opcao_pelo_simples', 'opcao_pelo_mei', 'data_opcao_pelo_mei', 'situacao_cadastral',
        'descricao_situacao_cadastral', 'data_situacao_cadastral', 'data_inicio_atividade',
        'identificador_matriz_filial', 'descricao_identificador_matriz_filial',
    ];

    const divergenceFields = {
        razao_social: 'razão social', nome_fantasia: 'nome fantasia', capital_social: 'capital social',
        cep: 'CEP', logradouro: 'logradouro', numero: 'número', municipio: 'município', uf: 'UF',
        email: 'e-mail', ddd_telefone_1: 'telefone', cnae_fiscal: 'CNAE principal',
        descricao_porte: 'porte', descricao_situacao_cadastral: 'situação cadastral',
    };

    function composeData(brasilData, cnpjaData) {
        const brasil = brasilData ? normalizeBrasilApi(brasilData) : {};
        const cnpja = cnpjaData ? normalizeCnpja(cnpjaData) : {};
        const data = {...brasil};
        const warnings = [];

        mergeScalarFields.forEach((field) => {
            if (!hasValue(data[field]) && hasValue(cnpja[field])) {
                data[field] = cnpja[field];
            }
        });

        data.emails = uniqueBy([...(brasil.emails || []), ...(cnpja.emails || [])], (item) => normalizedComparison(item.address));
        data.phones = uniqueBy([...(brasil.phones || []), ...(cnpja.phones || [])], (item) => onlyDigits(item.number));
        data.cnaes_secundarios = uniqueBy([...(brasil.cnaes_secundarios || []), ...(cnpja.cnaes_secundarios || [])], (item) => String(item.codigo || item.id || ''));
        data.qsa = uniqueBy([...(brasil.qsa || []), ...(cnpja.qsa || [])], (item) => [
            normalizedComparison(item.nome_socio),
            normalizedComparison(item.qualificacao_socio),
        ].join('|'));
        data.historico_simples = cnpja.historico_simples || [];
        data.historico_mei = cnpja.historico_mei || [];
        data.suframa = cnpja.suframa || [];
        data.cnpja_updated_at = cnpja.cnpja_updated_at || null;

        Object.entries(divergenceFields).forEach(([field, label]) => {
            if (hasValue(brasil[field]) && hasValue(cnpja[field]) && normalizedComparison(brasil[field]) !== normalizedComparison(cnpja[field])) {
                warnings.push(`Divergência em ${label}: BrasilAPI informou “${brasil[field]}” e CNPJJá informou “${cnpja[field]}”.`);
            }
        });

        return {data, warnings};
    }

    function missingEssentialFields(data) {
        const fields = [];
        const required = {
            razao_social: 'razão social', cep: 'CEP', logradouro: 'logradouro', municipio: 'município',
            uf: 'UF', cnae_fiscal: 'CNAE principal', capital_social: 'capital social',
        };

        Object.entries(required).forEach(([field, label]) => {
            if (!hasValue(data[field])) fields.push(label);
        });
        if (!hasValue(data.descricao_situacao_cadastral) && !hasValue(data.situacao_cadastral)) fields.push('situação cadastral');
        if (!hasValue(data.descricao_porte) && !hasValue(data.porte)) fields.push('porte');
        if (!hasValue(data.email)) fields.push('e-mail');
        if (!hasValue(data.ddd_telefone_1) && !hasValue(data.ddd_telefone_2)) fields.push('telefone');

        return fields;
    }

    function providerState(name) {
        return {name, attempted: false, ok: false, status: null, rate_limited: false, retry_after: null, message: ''};
    }

    function providerErrorMessage(label, error) {
        if (error && error.type === 'rate_limit') {
            const wait = Number(error.retryAfter || 60);
            return `${label} atingiu o limite de consultas. Aguarde ${wait} segundo(s) e tente novamente.`;
        }
        if (error && error.type === 'not_found') return `${label} não encontrou este CNPJ.`;
        if (error && error.type === 'timeout') return `${label} demorou mais de 10 segundos para responder.`;
        return `${label} está indisponível no momento.`;
    }

    function fetchProvider(url, label) {
        const canAbort = typeof AbortController !== 'undefined' && typeof setTimeout !== 'undefined';
        const controller = canAbort ? new AbortController() : null;
        const timeout = controller ? setTimeout(() => controller.abort(), PROVIDER_TIMEOUT_MS) : null;

        return fetch(url, controller ? {signal: controller.signal} : undefined).then((response) => {
            if (!response.ok) {
                const type = response.status === 404 ? 'not_found' : (response.status === 429 ? 'rate_limit' : 'http_error');
                const retryAfter = Number(response.headers && response.headers.get ? response.headers.get('Retry-After') : 0) || 60;
                throw Object.assign(new Error(`${label} retornou ${response.status}.`), {type, status: response.status, retryAfter});
            }
            return response.json().then((data) => ({data, status: response.status}));
        }).catch((error) => {
            if (error && error.name === 'AbortError') {
                throw Object.assign(new Error(`${label} excedeu o tempo de resposta.`), {type: 'timeout'});
            }
            throw error;
        }).finally(() => {
            if (timeout !== null) clearTimeout(timeout);
        });
    }

    function lookupDetailed(cnpjRaw) {
        const cnpj = cleanCnpj(cnpjRaw);

        if (!isNumericCnpj(cnpj)) {
            return Promise.reject(Object.assign(new Error('CNPJ alfanumérico (novo formato 2026) — consulta automática não disponível.'), {type: 'not_numeric'}));
        }
        if (!isValidFormat(cnpj) || !validateCheckDigits(cnpj)) {
            return Promise.reject(Object.assign(new Error('CNPJ inválido — dígitos verificadores incorretos.'), {type: 'invalid'}));
        }
        if (lookupCache.has(cnpj)) {
            return Promise.resolve({...lookupCache.get(cnpj), cache_hit: true});
        }
        if (lookupInflight.has(cnpj)) {
            return lookupInflight.get(cnpj).then((result) => ({...result, cache_hit: true}));
        }

        const providers = {brasilapi: providerState('BrasilAPI'), cnpja: providerState('CNPJJá')};
        const warnings = [];
        let brasilData = null;
        let cnpjaData = null;

        const promise = (async () => {
            providers.brasilapi.attempted = true;
            try {
                const response = await fetchProvider(`${BRASIL_API_URL}${cnpj}`, 'BrasilAPI');
                brasilData = response.data;
                providers.brasilapi.ok = true;
                providers.brasilapi.status = response.status;
            } catch (error) {
                providers.brasilapi.status = error.status || null;
                providers.brasilapi.rate_limited = error.type === 'rate_limit';
                providers.brasilapi.retry_after = error.retryAfter || null;
                providers.brasilapi.message = providerErrorMessage('BrasilAPI', error);
                warnings.push(providers.brasilapi.message);
            }

            const missing = brasilData ? missingEssentialFields(normalizeBrasilApi(brasilData)) : ['consulta da BrasilAPI'];
            if (missing.length > 0) {
                providers.cnpja.attempted = true;
                providers.cnpja.complement = brasilData !== null;
                providers.cnpja.trigger = missing;
                try {
                    const response = await fetchProvider(`${CNPJA_URL}${cnpj}`, 'CNPJJá');
                    cnpjaData = response.data;
                    providers.cnpja.ok = true;
                    providers.cnpja.status = response.status;
                    providers.cnpja.updated_at = response.data.updated || null;
                } catch (error) {
                    providers.cnpja.status = error.status || null;
                    providers.cnpja.rate_limited = error.type === 'rate_limit';
                    providers.cnpja.retry_after = error.retryAfter || null;
                    providers.cnpja.message = providerErrorMessage('CNPJJá', error);
                    warnings.push(providers.cnpja.message);
                }
            }

            if (!brasilData && !cnpjaData) {
                const error = Object.assign(new Error(warnings.join(' ') || 'Não foi possível consultar este CNPJ.'), {type: 'providers_unavailable', providers, warnings});
                throw error;
            }

            const composed = composeData(brasilData, cnpjaData);
            const result = {data: composed.data, providers, warnings: [...warnings, ...composed.warnings], cache_hit: false};
            lookupCache.set(cnpj, result);
            return result;
        })().finally(() => lookupInflight.delete(cnpj));

        lookupInflight.set(cnpj, promise);
        return promise;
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
                opcao_pelo_mei: data.opcao_pelo_mei ?? null,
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

    function fillCompany(data, options, autoFilledSelectors, metadata = null) {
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
            options.onFetched(data, metadata);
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
        let requestVersion = 0;

        input.addEventListener('input', () => {
            if (typeof options.enabled === 'function' && !options.enabled(input)) {
                return;
            }

            input.value = formatCnpj(input.value);
            const cnpj = cleanCnpj(input.value);

            if (cnpj !== lastCnpj) {
                requestVersion += 1;

                const clearedSelectors = autoFilledSelectors.size > 0 ? clearAutoFilled(autoFilledSelectors) : [];

                if (clearedSelectors.length > 0 && typeof options.onAutoFillCleared === 'function') {
                    options.onAutoFillCleared(clearedSelectors);
                }
            }

            if (cnpj.length < 14) {
                lastCnpj = '';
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

            const currentRequest = requestVersion;
            spinner(input, true);

            lookupDetailed(cnpj)
                .then((result) => {
                    if (currentRequest !== requestVersion || cleanCnpj(input.value) !== cnpj) return null;
                    return fillCompany(result.data, options, autoFilledSelectors, result);
                })
                .catch((error) => {
                    if (currentRequest !== requestVersion) return;

                    const clearedSelectors = clearAutoFilled(autoFilledSelectors);

                    if (typeof options.onAutoFillCleared === 'function') {
                        options.onAutoFillCleared(clearedSelectors);
                    }

                    console.error('Erro na consulta de CNPJ', error);

                    toast(`${error.message || 'Não foi possível consultar o CNPJ.'} Preencha os dados manualmente.`);
                })
                .finally(() => {
                    if (currentRequest === requestVersion) spinner(input, false);
                });
        });
    }

    // Consulta avulsa (somente leitura) à BrasilAPI, sem vincular a nenhum formulário —
    // usada por telas que só precisam exibir os dados oficiais de um CNPJ pra comparação/decisão.
    function lookup(cnpjRaw) {
        return lookupDetailed(cnpjRaw).then((result) => result.data);
    }

    function clearCache() {
        lookupCache.clear();
        lookupInflight.clear();
    }

    window.SindGCnpjLookup = {
        bind, cleanCnpj, formatCnpj, lookup, lookupDetailed, clearCache, limitations,
        __test: {composeData, missingEssentialFields, normalizeBrasilApi, normalizeCnpja, setIfEmpty},
    };
}());
