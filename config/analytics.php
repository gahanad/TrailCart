<?php

declare(strict_types=1);

use TrailCart\Core\Env;

return (static function (): array {
    $rawId = Env::get('GA4_MEASUREMENT_ID', '') ?? '';
    $measurementId = strtoupper(trim($rawId));

    // Accept only well-formed GA4 Measurement IDs (e.g., G-ABC123DEF4)
    $isValid = $measurementId !== '' && preg_match('/^G-[A-Z0-9]{4,20}$/', $measurementId) === 1;

    return [
        'ga4_measurement_id' => $isValid ? $measurementId : '',
        'enabled' => $isValid,
    ];
})();
