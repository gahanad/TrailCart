<?php

declare(strict_types=1);

namespace TrailCart\Core;

use Throwable;

/**
 * Global uncaught exception handler with private sanitized logging and
 * safe generic HTTP 500 responses when APP_DEBUG=false.
 */
final class ErrorHandler
{
    private static bool $debug = false;
    private static string $logFile = '';
    private static string $errorViewPath = '';

    public static function register(bool $debug, ?string $logFile = null, ?string $errorViewPath = null): void
    {
        self::$debug = $debug;
        $basePath = dirname(__DIR__, 2);
        self::$logFile = $logFile ?? ($basePath . '/storage/logs/app.log');
        self::$errorViewPath = $errorViewPath ?? ($basePath . '/public/views/errors/500.php');

        set_exception_handler([self::class, 'handleException']);
    }

    public static function handleException(Throwable $exception): void
    {
        self::logSafely($exception);

        if (PHP_SAPI === 'cli') {
            $msg = self::redact($exception->getMessage());
            fwrite(
                STDERR,
                self::$debug
                    ? sprintf("Uncaught %s: %s (%s:%d)\n", $exception::class, $msg, $exception->getFile(), $exception->getLine())
                    : "Error: An unexpected internal error occurred.\n"
            );
            exit(1);
        }

        // Discard any partial HTML/output buffers before emitting the error response.
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code(500);
        }

        if (self::expectsJson()) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            $payload = [
                'ok' => false,
                'error' => 'An internal server error occurred. Please try again later.',
            ];
            if (self::$debug) {
                $payload['debug'] = [
                    'exception' => $exception::class,
                    'message' => self::redact($exception->getMessage()),
                    'file' => basename($exception->getFile()),
                    'line' => $exception->getLine(),
                ];
            }
            echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }

        if (self::$debug) {
            $excClass = htmlspecialchars($exception::class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $excMsg = htmlspecialchars(self::redact($exception->getMessage()), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $excLoc = htmlspecialchars($exception->getFile() . ':' . $exception->getLine(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\"><title>500 Error — TrailCart</title>"
                . "<link rel=\"stylesheet\" href=\"/assets/css/app.css\"></head>"
                . "<body class=\"min-h-screen bg-[#f5f3ee] text-[#1c1f1d] p-8 font-sans\">"
                . "<h1 class=\"text-2xl font-bold text-[#1f3a2e]\">500 Internal Server Error (Debug Mode)</h1>"
                . "<p class=\"mt-3\"><strong>{$excClass}:</strong> {$excMsg}</p>"
                . "<p class=\"mt-2 text-sm text-[#4a524d]\"><small>{$excLoc}</small></p>"
                . "</body></html>";
            return;
        }

        if (is_file(self::$errorViewPath)) {
            if (!defined('TRAILCART_ERROR_VIEW')) {
                define('TRAILCART_ERROR_VIEW', true);
            }
            require self::$errorViewPath;
            return;
        }

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
            . '<title>500 Server Error — TrailCart</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head>'
            . '<body class="min-h-screen bg-[#f5f3ee] text-[#1c1f1d] font-sans flex items-center justify-center p-6 text-center">'
            . '<main class="max-w-md w-full bg-white border border-[#ddd7cb] rounded-2xl p-8 shadow-sm">'
            . '<h1 class="text-2xl font-semibold text-[#1f3a2e]">Something went wrong</h1>'
            . '<p class="mt-3 text-sm text-[#4a524d]">We hit an unexpected error while processing your request. Please try again shortly.</p>'
            . '<a href="/" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Return Home</a>'
            . '</main></body></html>';
    }

    /**
     * Writes sanitized diagnostics privately without ever throwing or exposing secrets.
     */
    public static function logSafely(Throwable $exception): void
    {
        try {
            $logDir = dirname(self::$logFile);
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0750, true);
            }

            if (!is_dir($logDir) || !is_writable($logDir)) {
                return;
            }

            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI'));
            $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
            $path = $rawUri !== '' ? (string) (parse_url($rawUri, PHP_URL_PATH) ?: '/') : 'cli';
            $message = self::redact(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');
            $trace = self::redact(preg_replace('/\s+/', ' ', substr($exception->getTraceAsString(), 0, 1200)) ?? '');

            $line = sprintf(
                "[%s] UNCAUGHT_EXCEPTION %s %s | %s: %s (%s:%d) | trace=%s\n",
                date('Y-m-d H:i:s'),
                $method,
                $path,
                $exception::class,
                $message,
                $exception->getFile(),
                $exception->getLine(),
                $trace
            );

            @file_put_contents(self::$logFile, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // Never allow logging failures to surface or leak internal details.
        }
    }

    private static function redact(string $text): string
    {
        $sanitized = $text;
        foreach (Env::configuredSecrets() as $secret) {
            $sanitized = str_replace($secret, '[REDACTED]', $sanitized);
        }

        return $sanitized;
    }

    private static function expectsJson(): bool
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (is_string($path) && str_starts_with($path, '/api/')) {
            return true;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

        return str_contains($accept, 'application/json');
    }
}
