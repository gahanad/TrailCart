<?php

declare(strict_types=1);

use TrailCart\Core\Env;

return (static function (): array {
    $keyId = trim((string) (Env::get('RAZORPAY_KEY_ID', '') ?? ''));
    $keySecret = trim((string) (Env::get('RAZORPAY_KEY_SECRET', '') ?? ''));
    $webhookSecret = trim((string) (Env::get('RAZORPAY_WEBHOOK_SECRET', '') ?? ''));

    return [
        'key_id' => $keyId,
        'key_secret' => $keySecret,
        'webhook_secret' => $webhookSecret,
        'api_base' => 'https://api.razorpay.com/v1',
        'currency' => 'INR',
        'timeout_seconds' => 15,
        'connect_timeout_seconds' => 10,
    ];
})();
