<?php

declare(strict_types=1);

namespace TrailCart\Core;

use InvalidArgumentException;
use RuntimeException;

class Router
{
    /**
     * @var array<string, array<string, callable|array{0: class-string, 1: string}>>
     */
    private array $routes = [
        'GET' => [],
        'POST' => [],
    ];

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function get(string $uri, callable|array $handler): void
    {
        $this->addRoute('GET', $uri, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function post(string $uri, callable|array $handler): void
    {
        $this->addRoute('POST', $uri, $handler);
    }

    public function dispatch(string $method, string $uri): void
    {
        $normalizedMethod = strtoupper($method);
        $normalizedPath = $this->normalizePath($uri);

        $handler = $this->routes[$normalizedMethod][$normalizedPath] ?? null;

        if ($handler === null) {
            $this->sendNotFound();
            return;
        }

        if (is_array($handler)) {
            [$controllerClass, $action] = $handler;

            if (!class_exists($controllerClass)) {
                throw new RuntimeException("Controller class not found: {$controllerClass}");
            }

            $controller = new $controllerClass();

            if (!method_exists($controller, $action)) {
                throw new RuntimeException("Controller action not found: {$controllerClass}::{$action}");
            }

            $controller->$action();
            return;
        }

        $handler();
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    private function addRoute(string $method, string $uri, callable|array $handler): void
    {
        if (is_array($handler) && (count($handler) !== 2 || !is_string($handler[0]) || !is_string($handler[1]))) {
            throw new InvalidArgumentException('Array route handlers must be [ControllerClass, methodName].');
        }

        $this->routes[$method][$this->normalizePath($uri)] = $handler;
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
