<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];
    private $notFoundHandler = null;

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, callable $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function delete(string $path, callable $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function patch(string $path, callable $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    public function notFound(callable $handler): void
    {
        $this->notFoundHandler = $handler;
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = $this->normalizePath($uri);
        $method = strtoupper($method);

        $exactHandler = $this->routes[$method]['exact'][$path] ?? null;

        if ($exactHandler !== null) {
            $exactHandler();
            return;
        }

        foreach ($this->routes[$method]['dynamic'] ?? [] as $dynamicRoute) {
            if (!preg_match($dynamicRoute['regex'], $path, $matches)) {
                continue;
            }

            $params = [];
            foreach ($dynamicRoute['param_names'] as $paramName) {
                $params[$paramName] = $matches[$paramName] ?? null;
            }

            $dynamicRoute['handler']($params);
            return;
        }

        if (is_callable($this->notFoundHandler)) {
            ($this->notFoundHandler)([
                'method' => $method,
                'path' => $path,
            ]);
            return;
        }

        self::json([
            'success' => false,
            'data' => [],
            'message' => 'Rota não encontrada.',
        ], 404);
    }

    public static function json(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $method = strtoupper($method);
        $normalizedPath = $this->normalizePath($path);
        $paramNames = [];

        if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $normalizedPath, $paramMatches) > 0) {
            $paramNames = $paramMatches[1];
            $pattern = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalizedPath) ?: $normalizedPath;
            $this->routes[$method]['dynamic'][] = [
                'regex' => '#^' . $pattern . '$#',
                'param_names' => $paramNames,
                'handler' => $handler,
            ];
            return;
        }

        $this->routes[$method]['exact'][$normalizedPath] = $handler;
    }

    private function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '//' ? '/' : $path;
    }
}
