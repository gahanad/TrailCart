<?php

declare(strict_types=1);

return (static function (): array {
    $rawId = $_ENV['GA4_MEASUREMENT_ID']
        ?? $_SERVER['GA4_MEASUREMENT_ID']
        ?? getenv('GA4_MEASUREMENT_ID');
    $measurementId = is_string($rawId) ? strtoupper(trim($rawId)) : '';

    // Accept only well-formed GA4 Measurement IDs (e.g., G-ABC123DEF4)
    $isValid = $measurementId !== '' && preg_match('/^G-[A-Z0-9]{4,20}$/', $measurementId) === 1;

    return [
        'ga4_measurement_id' => $isValid ? $measurementId : '',
        'enabled' => $isValid,
    ];
})();
