<?php

declare(strict_types=1);

return (static function (): array {
    $keyId = trim((string) ($_ENV['RAZORPAY_KEY_ID'] ?? $_SERVER['RAZORPAY_KEY_ID'] ?? ''));
    $keySecret = trim((string) ($_ENV['RAZORPAY_KEY_SECRET'] ?? $_SERVER['RAZORPAY_KEY_SECRET'] ?? ''));
    $webhookSecret = trim((string) ($_ENV['RAZORPAY_WEBHOOK_SECRET'] ?? $_SERVER['RAZORPAY_WEBHOOK_SECRET'] ?? ''));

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
