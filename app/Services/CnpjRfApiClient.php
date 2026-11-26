<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Cliente HTTP da API CNPJ (base da Receita Federal hospedada na rede interna).
 *
 * Configuração via .env: CNPJ_API_URL e CNPJ_API_KEY.
 * Guia da API: GET {CNPJ_API_URL}/meta/guia
 */
final class CnpjRfApiClient
{
    public const BATCH_MAX = 500;
    public const LIST_MAX = 20;
    public const PAGE_MAX = 100;
    private const PARALLEL = 6;

    private string $baseUrl;
    private string $apiKey;

    public function __construct(?string $baseUrl = null, ?string $apiKey = null)
    {
        $this->baseUrl = rtrim((string) ($baseUrl ?? getenv('CNPJ_API_URL') ?: ''), '/');
        $this->apiKey = (string) ($apiKey ?? getenv('CNPJ_API_KEY') ?: '');
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function competencia(): array
    {
        return $this->request('GET', '/meta/competencia', [], null, 10);
    }

    /**
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     */
    public function estabelecimentos(array $query, int $timeout = 120): array
    {
        return $this->request('GET', '/estabelecimentos', $query, null, $timeout);
    }

    /**
     * Todas as páginas de uma listagem paginada (`/estabelecimentos` ou `/alteracoes`),
     * em blocos de requisições paralelas.
     *
     * @param array<string, scalar> $query sem page/page_size
     * @return list<array<string, mixed>>
     */
    public function allPages(string $path, array $query, int $maxItems): array
    {
        $first = $this->request('GET', $path, $query + ['page' => 1, 'page_size' => self::PAGE_MAX], null, 120);
        $total = (int) ($first['pagination']['total'] ?? 0);
        $pages = (int) ($first['pagination']['total_pages'] ?? 1);

        if ($total > $maxItems) {
            throw new RuntimeException('A busca retornou ' . number_format($total, 0, ',', '.') . ' empresas (limite ' . number_format($maxItems, 0, ',', '.') . '). Refine os filtros.');
        }

        $items = (array) ($first['data'] ?? []);
        for ($start = 2; $start <= $pages; $start += self::PARALLEL) {
            $batch = [];
            for ($page = $start; $page < $start + self::PARALLEL && $page <= $pages; $page++) {
                $batch[$page] = $query + ['page' => $page, 'page_size' => self::PAGE_MAX];
            }
            foreach ($this->parallelGet($path, $batch) as $payload) {
                array_push($items, ...(array) ($payload['data'] ?? []));
            }
        }

        return $items;
    }

    /**
     * Ficha (`/cnpj/{cnpj}`) e sócios de vários CNPJs, em blocos de requisições paralelas.
     *
     * @param list<string> $cnpjs só dígitos
     * @return array<string, array{empresa: array<string, mixed>, socios: list<array<string, mixed>>}>
     */
    public function fichas(array $cnpjs): array
    {
        $result = [];
        foreach (array_chunk($cnpjs, self::PARALLEL * 2) as $chunk) {
            $requests = [];
            foreach ($chunk as $cnpj) {
                $requests[$cnpj . '|e'] = ['/cnpj/' . rawurlencode($cnpj), []];
                $requests[$cnpj . '|s'] = ['/cnpj/' . rawurlencode($cnpj) . '/socios', ['page_size' => self::PAGE_MAX]];
            }
            $payloads = $this->parallelRequests($requests, true);
            foreach ($chunk as $cnpj) {
                $result[$cnpj] = [
                    'empresa' => (array) ($payloads[$cnpj . '|e']['data'] ?? []),
                    'socios' => array_values((array) ($payloads[$cnpj . '|s']['data'] ?? [])),
                ];
            }
        }

        return $result;
    }

    /**
     * @param array<int, array<string, scalar>> $queries
     * @return array<int, array<string, mixed>> mesmas chaves de $queries
     */
    private function parallelGet(string $path, array $queries): array
    {
        return $this->parallelRequests(array_map(static fn (array $query): array => [$path, $query], $queries));
    }

    /**
     * @param array<int|string, array{0: string, 1: array<string, scalar>}> $requests chave => [path, query]
     * @param bool $tolerant true: falha de um item (ex.: 404) vira [] em vez de interromper tudo
     * @return array<int|string, array<string, mixed>> mesmas chaves de $requests
     */
    private function parallelRequests(array $requests, bool $tolerant = false): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($requests as $key => [$path, $query]) {
            $handles[$key] = $this->handle('GET', $path, $query, null, 120);
            curl_multi_add_handle($multi, $handles[$key]);
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $results = [];
        try {
            foreach ($handles as $key => $curl) {
                try {
                    $results[$key] = $this->decode(
                        curl_multi_getcontent($curl),
                        (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
                        curl_errno($curl)
                    );
                } catch (RuntimeException $exception) {
                    if (!$tolerant) {
                        throw $exception;
                    }
                    $results[$key] = [];
                }
            }
        } finally {
            foreach ($handles as $curl) {
                curl_multi_remove_handle($multi, $curl);
                curl_close($curl);
            }
            curl_multi_close($multi);
        }

        return $results;
    }

    /**
     * Ficha completa de um CNPJ e seus sócios.
     *
     * @return array<string, mixed>
     */
    public function cnpj(string $cnpj): array
    {
        return $this->request('GET', '/cnpj/' . rawurlencode($cnpj), [], null, 20);
    }

    /**
     * @return array<string, mixed>
     */
    public function socios(string $cnpj): array
    {
        return $this->request('GET', '/cnpj/' . rawurlencode($cnpj) . '/socios', ['page_size' => self::PAGE_MAX], null, 20);
    }

    /**
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     */
    public function lookup(string $resource, array $query = []): array
    {
        return $this->request('GET', '/lookups/' . rawurlencode($resource), $query, null, 20);
    }

    /**
     * @param list<string> $cnpjs no máximo BATCH_MAX itens, só dígitos
     * @return array<string, mixed>
     */
    public function batch(array $cnpjs): array
    {
        if (count($cnpjs) > self::BATCH_MAX) {
            throw new RuntimeException('Lote acima do limite de ' . self::BATCH_MAX . ' CNPJs.');
        }

        // array_keys() converte "12345678000190" em int; a API exige texto.
        return $this->request('POST', '/cnpj/batch', [], ['cnpjs' => array_map('strval', array_values($cnpjs))], 60);
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $query, ?array $body, int $timeout): array
    {
        $curl = $this->handle($method, $path, $query, $body, $timeout);
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($curl);
        curl_close($curl);

        return $this->decode($raw, $status, $errno);
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $body
     * @return \CurlHandle
     */
    private function handle(string $method, string $path, array $query, ?array $body, int $timeout)
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('API CNPJ não configurada (CNPJ_API_URL).');
        }

        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'X-API-Key: ' . $this->apiKey;
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        return $curl;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string|false|null $raw, int $status, int $errno): array
    {
        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new RuntimeException('A base da Receita Federal demorou demais para responder. Tente com menos filtros ou mais tarde.');
        }

        if ($raw === false || $errno !== 0) {
            throw new RuntimeException('Não foi possível conectar à base da Receita Federal.');
        }

        $payload = json_decode((string) $raw, true);

        if (!is_array($payload)) {
            throw new RuntimeException('Resposta inválida da base da Receita Federal (HTTP ' . $status . ').');
        }

        if ($status >= 400) {
            $message = (string) ($payload['error']['message'] ?? ('Erro HTTP ' . $status));
            throw new RuntimeException('Base da Receita Federal: ' . $message);
        }

        return $payload;
    }
}
