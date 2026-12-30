<?php

declare(strict_types=1);

namespace TrailCart\Core;

use InvalidArgumentException;
use RuntimeException;

class Router
{
    /**
     * @var array<string, array<string, array{handler: callable|array{0: class-string, 1: string}, middleware: list<class-string|callable>}>>
     */
    private array $routes = [
        'GET' => [],
        'POST' => [],
        'PATCH' => [],
        'DELETE' => [],
    ];

    /**
     * @var array<string, list<array{pattern: string, handler: callable|array{0: class-string, 1: string}, middleware: list<class-string|callable>}>>
     */
    private array $dynamicRoutes = [
        'GET' => [],
        'POST' => [],
        'PATCH' => [],
        'DELETE' => [],
    ];

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string|callable> $middleware
     */
    public function get(string $uri, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $uri, $handler, $middleware);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string|callable> $middleware
     */
    public function post(string $uri, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $uri, $handler, $middleware);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string|callable> $middleware
     */
    public function patch(string $uri, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('PATCH', $uri, $handler, $middleware);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string|callable> $middleware
     */
    public function delete(string $uri, callable|array $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $uri, $handler, $middleware);
    }

    public function dispatch(string $method, string $uri): void
    {
        $normalizedMethod = strtoupper($method);
        $normalizedPath = $this->normalizePath($uri);

        $route = $this->routes[$normalizedMethod][$normalizedPath] ?? null;
        $params = [];

        if ($route === null) {
            foreach ($this->dynamicRoutes[$normalizedMethod] ?? [] as $candidate) {
                if (preg_match($candidate['pattern'], $normalizedPath, $matches) === 1) {
                    $route = $candidate;
                    $params = array_slice($matches, 1);
                    break;
                }
            }
        }

        if ($route === null) {
            $this->sendNotFound();
            return;
        }

        foreach ($route['middleware'] as $middlewareEntry) {
            if (!$this->runMiddleware($middlewareEntry)) {
                return;
            }
        }

        $handler = $route['handler'];

        if (is_array($handler)) {
            [$controllerClass, $action] = $handler;

            if (!class_exists($controllerClass)) {
                throw new RuntimeException("Controller class not found: {$controllerClass}");
            }

            $controller = new $controllerClass();

            if (!method_exists($controller, $action)) {
                throw new RuntimeException("Controller action not found: {$controllerClass}::{$action}");
            }

            $controller->$action(...$params);
            return;
        }

        $handler(...$params);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param list<class-string|callable> $middleware
     */
    private function addRoute(string $method, string $uri, callable|array $handler, array $middleware): void
    {
        if (is_array($handler) && (count($handler) !== 2 || !is_string($handler[0]) || !is_string($handler[1]))) {
            throw new InvalidArgumentException('Array route handlers must be [ControllerClass, methodName].');
        }

        $normalized = $this->normalizePath($uri);

        if (str_contains($normalized, '{')) {
            $quoted = str_replace(['\{', '\}'], ['{', '}'], preg_quote($normalized, '#'));
            $pattern = '#^' . preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '([^/]+)', $quoted) . '$#';

            $this->dynamicRoutes[$method][] = [
                'pattern' => $pattern,
                'handler' => $handler,
                'middleware' => $middleware,
            ];
            return;
        }

        $this->routes[$method][$normalized] = [
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @param class-string|callable $middleware
     */
    private function runMiddleware(string|callable $middleware): bool
    {
        if (is_callable($middleware)) {
            return $middleware() !== false;
        }

        if (!class_exists($middleware)) {
            throw new RuntimeException("Middleware class not found: {$middleware}");
        }

        $instance = new $middleware();

        if (!method_exists($instance, 'handle')) {
            throw new RuntimeException("Middleware missing handle() method: {$middleware}");
        }

        return $instance->handle() !== false;
    }

    private function normalizePath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            return '/';
        }

        $trimmed = '/' . trim($path, '/');

        return $trimmed === '/' ? '/' : rtrim($trimmed, '/');
    }

    private function sendNotFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo '404 Not Found';
    }
}
