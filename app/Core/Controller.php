<?php

declare(strict_types=1);

namespace TrailCart\Core;

use RuntimeException;

abstract class Controller
{
    /**
     * @param array<string, mixed> $data
     */
    protected function view(
        string $viewPath,
        array $data = [],
        int $status = 200,
        ?string $layout = 'layouts/main'
    ): void {
        if (!defined('TRAILCART_VIEW')) {
            define('TRAILCART_VIEW', true);
        }

        $viewsRoot = realpath(dirname(__DIR__, 2) . '/public/views');

        if ($viewsRoot === false) {
            throw new RuntimeException('Views directory not found.');
        }

        $resolvedView = $this->resolveViewFile($viewsRoot, $viewPath);

        extract($data, EXTR_SKIP);

        ob_start();
        require $resolvedView;
        $content = (string) ob_get_clean();

        if ($layout !== null) {
            $resolvedLayout = $this->resolveViewFile($viewsRoot, $layout);
            ob_start();
            require $resolvedLayout;
            $output = (string) ob_get_clean();
        } else {
            $output = $content;
        }

        $this->html($output, $status);
    }

    protected function redirect(string $location, int $status = 302): void
    {
        http_response_code($status);
        header('Location: ' . $location);
    }

    protected function html(string $content, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
    }

    protected function text(string $content, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $content;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function resolveViewFile(string $viewsRoot, string $relativePath): string
    {
        $sanitized = str_replace('\\', '/', trim($relativePath, '/'));

        if ($sanitized === '' || str_contains($sanitized, '..')) {
            throw new RuntimeException('Invalid view path.');
        }

        $candidate = realpath($viewsRoot . '/' . $sanitized . '.php');

        if ($candidate === false || !str_starts_with($candidate, $viewsRoot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("View not found: {$relativePath}");
        }

        return $candidate;
    }
}
