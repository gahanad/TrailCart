<?php

declare(strict_types=1);

// Hydrate $_ENV from OS environment variables in CLI test scripts too.
foreach ([
    'APP_ENV',
    'APP_DEBUG',
    'APP_URL',
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD',
    'RAZORPAY_KEY_ID',
    'RAZORPAY_KEY_SECRET',
    'RAZORPAY_WEBHOOK_SECRET',
    'GA4_MEASUREMENT_ID',
] as $envKey) {
    $osVal = getenv($envKey);
    if ($osVal !== false && !array_key_exists($envKey, $_ENV)) {
        $_ENV[$envKey] = $osVal;
    }
}
