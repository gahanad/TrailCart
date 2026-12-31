<?php

declare(strict_types=1);

// Portable router wrapper for PHP's built-in server during integration tests.
// PHP's `php -S` ignores `-d auto_prepend_file` on a router script itself, so
// loading env_prepend.php here guarantees OS env overrides (DB_DATABASE=trailcart_test,
// GA4_MEASUREMENT_ID, etc.) take precedence over any local `.env` WITHOUT modifying
// public/index.php or any production configuration.
require __DIR__ . '/env_prepend.php';

return require dirname(__DIR__, 2) . '/public/index.php';
