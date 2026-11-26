'use strict';

const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const elements = new Map();
const context = {
    console,
    window: {},
    document: {
        querySelector: (selector) => elements.get(selector) || null,
        getElementById: () => null,
        head: {appendChild: () => {}},
        createElement: () => ({setAttribute: () => {}}),
    },
    Event: class Event { constructor(type) { this.type = type; } },
    Map,
    Set,
    Promise,
    Intl,
};
vm.createContext(context);
vm.runInContext(fs.readFileSync('public/assets/js/cnpj_lookup.js', 'utf8'), context);

const lookup = context.window.SindGCnpjLookup;
const validCnpj = '67112703000182';

function response(status, data, retryAfter = null) {
    return {
        ok: status >= 200 && status < 300,
        status,
        headers: {get: (name) => name.toLowerCase() === 'retry-after' ? retryAfter : null},
        json: async () => data,
    };
}

function brasil(overrides = {}) {
    return {
        cnpj: validCnpj,
        razao_social: 'EMPRESA TESTE LTDA',
        nome_fantasia: 'EMPRESA TESTE',
        situacao_cadastral: 2,
        descricao_situacao_cadastral: 'ATIVA',
        data_situacao_cadastral: '2026-06-02',
        cep: '14946180',
        logradouro: 'RUA TESTE',
        numero: '50',
        bairro: 'CENTRO',
        municipio: 'IBITINGA',
        uf: 'SP',
        cnae_fiscal: 4755503,
        cnae_fiscal_descricao: 'Comércio varejista',
        capital_social: 30000,
        porte: 'MICRO EMPRESA',
        descricao_porte: 'MICRO EMPRESA',
        ddd_telefone_1: '16999999999',
        email: 'brasil@example.com',
        qsa: [],
        cnaes_secundarios: [],
        ...overrides,
    };
}

function cnpja(overrides = {}) {
    return {
        updated: '2026-07-17T21:08:11.611Z',
        taxId: validCnpj,
        alias: 'Empresa Teste',
        founded: '2026-06-02',
        head: true,
        company: {
            name: 'EMPRESA TESTE LTDA', equity: 30000,
            nature: {id: 2062, text: 'Sociedade Empresária Limitada'},
            size: {id: 1, acronym: 'ME', text: 'Microempresa'},
            simples: {optant: true, since: '2026-06-02', history: []},
            simei: {optant: false, since: null, history: []},
            members: [],
        },
        statusDate: '2026-06-02', status: {id: 2, text: 'Ativa'},
        address: {municipality: 3519600, street: 'Rua Teste', number: '50', district: 'Centro', city: 'Ibitinga', state: 'SP', details: null, zip: '14946180', country: {id: 76, name: 'Brasil'}},
        phones: [{type: 'MOBILE', area: '16', number: '999999999'}],
        emails: [{ownership: 'PERSONAL', address: 'cnpja@example.com', domain: 'example.com'}],
        mainActivity: {id: 4755503, text: 'Comércio varejista'},
        sideActivities: [], suframa: [],
        ...overrides,
    };
}

async function scenario(name, fetchImpl, test) {
    lookup.clearCache();
    const calls = [];
    context.fetch = async (url) => {
        calls.push(url);
        return fetchImpl(url, calls.length);
    };
    await test(calls);
    console.log(`[PASS] ${name}`);
}

(async () => {
    await scenario('BrasilAPI completa não consome CNPJJá', () => response(200, brasil()), async (calls) => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(calls.length, 1);
        assert.strictEqual(result.providers.cnpja.attempted, false);
    });

    await scenario('CNPJJá completa e-mail ausente', (url) => url.includes('brasilapi')
        ? response(200, brasil({email: null})) : response(200, cnpja()), async (calls) => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(calls.length, 2);
        assert.strictEqual(result.data.email, 'cnpja@example.com');
        assert.strictEqual(result.providers.cnpja.complement, true);
    });

    await scenario('Qualquer campo essencial ausente aciona fallback', (url) => url.includes('brasilapi')
        ? response(200, brasil({logradouro: ''})) : response(200, cnpja()), async (calls) => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(calls.length, 2);
        assert.strictEqual(result.data.logradouro, 'Rua Teste');
    });

    await scenario('Motivo da situação da BrasilAPI tem precedência', (url) => url.includes('brasilapi')
        ? response(200, brasil({email: null, situacao_cadastral: 8, descricao_situacao_cadastral: 'BAIXADA', motivo_situacao_cadastral: 1, descricao_motivo_situacao_cadastral: 'EXTINÇÃO VOLUNTÁRIA'}))
        : response(200, cnpja()), async () => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(result.data.descricao_situacao_cadastral, 'BAIXADA');
        assert.strictEqual(result.data.descricao_motivo_situacao_cadastral, 'EXTINÇÃO VOLUNTÁRIA');
        assert.ok(result.warnings.some((warning) => warning.includes('situação cadastral')));
    });

    await scenario('429 da BrasilAPI usa CNPJJá', (url) => url.includes('brasilapi')
        ? response(429, {}, '30') : response(200, cnpja()), async () => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(result.data.email, 'cnpja@example.com');
        assert.strictEqual(result.providers.brasilapi.retry_after, 30);
        assert.ok(result.warnings[0].includes('30 segundo'));
    });

    await scenario('Timeout da BrasilAPI usa CNPJJá', (url) => url.includes('brasilapi')
        ? Promise.reject(Object.assign(new Error('abort'), {name: 'AbortError'})) : response(200, cnpja()), async () => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(result.data.email, 'cnpja@example.com');
        assert.ok(result.warnings.some((warning) => warning.includes('10 segundos')));
    });

    await scenario('429 do CNPJJá preserva BrasilAPI parcial', (url) => url.includes('brasilapi')
        ? response(200, brasil({email: null})) : response(429, {}, null), async () => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(result.data.razao_social, 'EMPRESA TESTE LTDA');
        assert.strictEqual(result.providers.cnpja.rate_limited, true);
        assert.ok(result.warnings.some((warning) => warning.includes('60 segundo')));
    });

    await scenario('Falha dos dois provedores é consolidada', (url) => url.includes('brasilapi')
        ? response(503, {}) : response(503, {}), async () => {
        await assert.rejects(() => lookup.lookupDetailed(validCnpj), (error) => {
            assert.strictEqual(error.type, 'providers_unavailable');
            assert.strictEqual(error.warnings.length, 2);
            return true;
        });
    });

    await scenario('Consultas repetidas reutilizam cache da página', () => response(200, brasil()), async (calls) => {
        await lookup.lookupDetailed(validCnpj);
        const cached = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(calls.length, 1);
        assert.strictEqual(cached.cache_hit, true);
    });

    lookup.clearCache();
    let releaseFetch;
    let concurrentCalls = 0;
    context.fetch = () => {
        concurrentCalls += 1;
        return new Promise((resolve) => { releaseFetch = () => resolve(response(200, brasil())); });
    };
    const firstLookup = lookup.lookupDetailed(validCnpj);
    const sharedLookup = lookup.lookupDetailed(validCnpj);
    assert.strictEqual(concurrentCalls, 1);
    releaseFetch();
    const [, sharedResult] = await Promise.all([firstLookup, sharedLookup]);
    assert.strictEqual(sharedResult.cache_hit, true);
    console.log('[PASS] Consultas simultâneas compartilham a mesma requisição');

    await scenario('Sócio incompleto duplicado é substituído pelo completo', (url) => url.includes('brasilapi')
        ? response(200, brasil({email: null}))
        : response(200, cnpja({company: {...cnpja().company, members: [
            {since: null, person: {name: 'Guilherme Schulz Soler', type: 'UNKNOWN'}, role: {id: 49, text: 'Sócio-Administrador'}},
            {since: '2026-06-16', person: {name: 'Guilherme Schulz Soler', type: 'NATURAL', taxId: '***965958**', age: '21-30', country: {id: 76, name: 'Brasil'}}, role: {id: 49, text: 'Sócio-Administrador'}},
        ]}})), async () => {
        const result = await lookup.lookupDetailed(validCnpj);
        assert.strictEqual(result.data.qsa.length, 1);
        assert.strictEqual(result.data.qsa[0].cnpj_cpf_do_socio, '***965958**');
    });

    const target = {value: 'digitado@empresa.com', dispatchEvent: () => { throw new Error('não deve alterar'); }};
    elements.set('#email', target);
    const changed = lookup.__test.setIfEmpty('#email', 'api@empresa.com', new Set(), false);
    assert.strictEqual(changed, false);
    assert.strictEqual(target.value, 'digitado@empresa.com');
    console.log('[PASS] Campo preenchido pelo usuário não é sobrescrito');

    if (process.argv.includes('--live-fixtures')) {
        const liveCases = [
            ['67112703000182', 'contabil.dcm@gmail.com'],
            ['67510215000123', 'guissoler@gmail.com'],
        ];
        for (const [cnpj, expectedEmail] of liveCases) {
            const brasilData = JSON.parse(fs.readFileSync(`/tmp/sindg_brasilapi_${cnpj}.json`, 'utf8'));
            const cnpjaData = JSON.parse(fs.readFileSync(`/tmp/sindg_cnpja_${cnpj}.json`, 'utf8'));
            lookup.clearCache();
            context.fetch = async (url) => response(200, url.includes('brasilapi') ? brasilData : cnpjaData);
            const result = await lookup.lookupDetailed(cnpj);
            assert.strictEqual(result.data.email.toLowerCase(), expectedEmail);
            assert.strictEqual(result.providers.cnpja.ok, true);
            assert.strictEqual(result.data.qsa.length, 1);
            console.log(`[PASS] Respostas reais compostas para ${cnpj}: ${expectedEmail}`);
        }
    }

    console.log('Composição BrasilAPI + CNPJJá validada.');
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
