<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

use TrailCart\Core\Database;

$passed = 0;
$failed = 0;

function check(bool $ok, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * @return array{status: int, content_type: string, body: string, json: ?array<string, mixed>, headers: array<string, list<string>>}
 */
function httpReq(
    string $method,
    string $url,
    mixed $bodyData = null,
    array &$jar = [],
    array $extraHeaders = [],
    bool $sendJson = false
): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    $headers = $extraHeaders;
    if ($jar !== []) {
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    if ($bodyData !== null) {
        if ($sendJson) {
            $payload = is_string($bodyData) ? $bodyData : json_encode($bodyData);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $headers[] = 'Content-Type: application/json';
        } elseif (is_array($bodyData)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($bodyData));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $bodyData);
        }
    }

    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("cURL error: {$err}");
    }

    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    $parsedHeaders = [];
    foreach (preg_split('/\r\n|\n/', substr($raw, 0, $headerSize)) ?: [] as $line) {
        $pos = strpos($line, ':');
        if ($pos === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $pos)));
        $val = trim(substr($line, $pos + 1));
        $parsedHeaders[$name][] = $val;
        if ($name === 'set-cookie') {
            $kv = explode('=', trim(explode(';', $val)[0]), 2);
            if (count($kv) === 2) {
                if ($kv[1] === '' || stripos($val, 'max-age=0') !== false) {
                    unset($jar[$kv[0]]);
                } else {
                    $jar[$kv[0]] = $kv[1];
                }
            }
        }
    }

    $body = substr($raw, $headerSize);
    $decoded = json_decode($body, true);

    return [
        'status' => $status,
        'content_type' => $contentType,
        'body' => $body,
        'json' => is_array($decoded) ? $decoded : null,
        'headers' => $parsedHeaders,
    ];
}

function getMetaCsrf(string $html): ?string
{
    return preg_match('/meta name="csrf-token" content="([a-f0-9]+)"/', $html, $m) ? $m[1] : null;
}

$pdo = Database::connect(require $projectRoot . '/config/database.php');
$usersBefore = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$bpVariant = $pdo->query("SELECT id, sku, price, stock_quantity - reserved_quantity AS avail FROM product_variants WHERE sku = 'TC-BP-40L-OLV'")->fetch(PDO::FETCH_ASSOC);
$lanternVariant = $pdo->query("SELECT id, sku, price, stock_quantity - reserved_quantity AS avail FROM product_variants WHERE sku = 'TC-CL-600-WRM'")->fetch(PDO::FETCH_ASSOC);
$bpId = (int) $bpVariant['id'];
$lanternId = (int) $lanternVariant['id'];

$cleanup = static function () use ($pdo): void {
    $pdo->prepare("DELETE FROM product_variants WHERE sku IN ('TC-S4-ACT', 'TC-S4-INA', 'TC-S4-LOW')")->execute();
    $pdo->prepare("DELETE FROM products WHERE slug IN ('step4-temp-active', 'step4-temp-inactive')")->execute();
    $userIds = $pdo->query("SELECT id FROM users WHERE email = 'step4-cust@example.invalid'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($userIds as $uid) {
        $cartIds = $pdo->prepare('SELECT id FROM carts WHERE user_id = ?');
        $cartIds->execute([(int) $uid]);
        foreach ($cartIds->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([(int) $cid]);
            $pdo->prepare('DELETE FROM carts WHERE id = ?')->execute([(int) $cid]);
        }
    }
    $pdo->prepare("DELETE FROM login_attempts WHERE email = 'step4-cust@example.invalid'")->execute();
    $pdo->prepare("DELETE FROM users WHERE email = 'step4-cust@example.invalid'")->execute();
};
$cleanup();

$php = PHP_BINARY;
$prepend = __DIR__ . '/env_prepend.php';
$router = __DIR__ . '/ci_router.php';
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open(
    [$php, '-S', '127.0.0.1:8097', '-t', $projectRoot . '/public', $router],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $pipes
);

try {
    usleep(700000);
    $base = 'http://127.0.0.1:8097';

    echo "=== 1. STATIC ASSET & EMPTY CART ===\n";
    $cartJs = httpReq('GET', $base . '/assets/js/cart.js');
    check($cartJs['status'] === 200 && str_contains(strtolower($cartJs['content_type']), 'javascript'), 'GET /assets/js/cart.js served with JS MIME');

    $guestJar = [];
    $emptyPage = httpReq('GET', $base . '/cart', null, $guestJar);
    $csrf = getMetaCsrf($emptyPage['body']);
    check($emptyPage['status'] === 200 && str_contains($emptyPage['body'], 'Your cart is empty') && $csrf !== null, 'Empty cart page renders cleanly with CSRF meta tag');

    $emptyApi = httpReq('GET', $base . '/api/cart', null, $guestJar);
    check($emptyApi['status'] === 200 && ($emptyApi['json']['ok'] ?? false) === true && ($emptyApi['json']['cart']['item_count'] ?? -1) === 0, 'GET /api/cart returns empty cart JSON');

    $csrfHdr = ['X-CSRF-TOKEN: ' . $csrf, 'Accept: application/json'];

    echo "\n=== 2. GUEST CART OPERATIONS & PRICE TAMPERING ===\n";
    // Invalid CSRF rejected with JSON 419
    $badCsrfAdd = httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 1], $guestJar, ['X-CSRF-TOKEN: invalid', 'Accept: application/json'], true);
    check($badCsrfAdd['status'] === 419 && ($badCsrfAdd['json']['ok'] ?? true) === false, 'POST /api/cart/items invalid CSRF returns JSON 419');

    // Malformed JSON rejected with 400
    $badJson = httpReq('POST', $base . '/api/cart/items', '{bad json', $guestJar, $csrfHdr, true);
    check($badJson['status'] === 400 && ($badJson['json']['ok'] ?? true) === false, 'Malformed JSON body rejected (400)');

    // Guest adds backpack with manipulated price/name/total
    $add1 = httpReq('POST', $base . '/api/cart/items', [
        'variant_id' => $bpId,
        'quantity' => 2,
        'price' => 1.00,
        'unit_price' => 0.01,
        'subtotal' => 2.00,
        'total' => 2.00,
        'product_name' => 'Hacked Item',
    ], $guestJar, $csrfHdr, true);
    check($add1['status'] === 200 && ($add1['json']['ok'] ?? false) === true, 'Guest adds item via POST /api/cart/items');
    check(($add1['json']['cart']['items'][0]['sku'] ?? '') === 'TC-BP-40L-OLV', 'Correct variant SKU stored in cart');
    check(($add1['json']['cart']['items'][0]['product_name'] ?? '') === 'Trekking Backpack', 'Manipulated product_name ignored');
    check(($add1['json']['cart']['items'][0]['unit_price'] ?? '') === '3499.00' && ($add1['json']['cart']['total'] ?? '') === '6998.00', 'Manipulated price ignored; server calculated 2 x 3499.00 = 6998.00');

    // Duplicate add increases quantity
    $addDup = httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 1], $guestJar, $csrfHdr, true);
    check($addDup['status'] === 200 && ($addDup['json']['cart']['items'][0]['quantity'] ?? 0) === 3 && ($addDup['json']['cart']['total'] ?? '') === '10497.00', 'Duplicate variant add increments quantity (3 x 3499.00 = 10497.00)');

    // Add second product variant
    $add2 = httpReq('POST', $base . '/api/cart/items', ['variant_id' => $lanternId, 'quantity' => 1], $guestJar, $csrfHdr, true);
    check($add2['status'] === 200 && ($add2['json']['cart']['item_count'] ?? 0) === 4 && ($add2['json']['cart']['total'] ?? '') === '12396.00', 'Multiple variants total calculated exactly (10497.00 + 1899.00 = 12396.00)');

    // Badge count reflected on SSR navigation
    $homePage = httpReq('GET', $base . '/', null, $guestJar);
    check(preg_match('/data-cart-badge[^>]*>4</', $homePage['body']) === 1, 'Navigation cart badge displays updated count (4)');

    echo "\n=== 3. VALIDATION & STOCK CHECKS ===\n";
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => 'abc', 'quantity' => 1], $guestJar, $csrfHdr, true)['status'] === 422, 'Non-numeric variant_id rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => 999999, 'quantity' => 1], $guestJar, $csrfHdr, true)['status'] === 404, 'Unknown variant_id rejected (404)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 0], $guestJar, $csrfHdr, true)['status'] === 422, 'Quantity 0 rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => -2], $guestJar, $csrfHdr, true)['status'] === 422, 'Negative quantity rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 1.5], $guestJar, $csrfHdr, true)['status'] === 422, 'Float quantity rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 500], $guestJar, $csrfHdr, true)['status'] === 422, 'Excessive quantity (>99) rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 30], $guestJar, $csrfHdr, true)['status'] === 409, 'Insufficient stock rejected (409)');

    echo "\n=== 4. QUANTITY UPDATE, REMOVAL & CLEAR (GUEST) ===\n";
    check(httpReq('PATCH', $base . "/api/cart/items/{$bpId}", ['quantity' => 2], $guestJar, ['X-CSRF-TOKEN: bad', 'Accept: application/json'], true)['status'] === 419, 'PATCH invalid CSRF rejected (419)');
    $patch = httpReq('PATCH', $base . "/api/cart/items/{$bpId}", ['quantity' => 2], $guestJar, $csrfHdr, true);
    check($patch['status'] === 200 && ($patch['json']['cart']['item_count'] ?? 0) === 3 && ($patch['json']['cart']['total'] ?? '') === '8897.00', 'PATCH updates quantity and recalculates total (2x3499 + 1899 = 8897.00)');

    check(httpReq('DELETE', $base . "/api/cart/items/{$bpId}", null, $guestJar, ['X-CSRF-TOKEN: bad', 'Accept: application/json'])['status'] === 419, 'DELETE item invalid CSRF rejected (419)');
    $delItem = httpReq('DELETE', $base . "/api/cart/items/{$bpId}", null, $guestJar, $csrfHdr);
    check($delItem['status'] === 200 && ($delItem['json']['cart']['distinct_count'] ?? 0) === 1 && ($delItem['json']['cart']['total'] ?? '') === '1899.00', 'DELETE item removes only requested variant');

    check(httpReq('DELETE', $base . '/api/cart', null, $guestJar, ['X-CSRF-TOKEN: bad', 'Accept: application/json'])['status'] === 419, 'DELETE /api/cart invalid CSRF rejected (419)');
    $cleared = httpReq('DELETE', $base . '/api/cart', null, $guestJar, $csrfHdr);
    check($cleared['status'] === 200 && ($cleared['json']['cart']['item_count'] ?? -1) === 0, 'DELETE /api/cart clears cart');

    echo "\n=== 5. AUTHENTICATED DB CART & GUEST MERGE ===\n";
    $custPwd = 'Step4!'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['Step4 Hiker', 'step4-cust@example.invalid', password_hash($custPwd, PASSWORD_DEFAULT), 'customer']);
    $custUserId = (int) $pdo->lastInsertId();

    // Guest adds 1 lantern BEFORE logging in
    httpReq('POST', $base . '/api/cart/items', ['variant_id' => $lanternId, 'quantity' => 1], $guestJar, $csrfHdr, true);
    $loginPage = httpReq('GET', $base . '/login', null, $guestJar);
    $loginCsrf = getMetaCsrf($loginPage['body']);
    $loginResp = httpReq('POST', $base . '/login', [
        '_csrf_token' => $loginCsrf,
        'email' => 'step4-cust@example.invalid',
        'password' => $custPwd,
    ], $guestJar);
    check($loginResp['status'] === 302, 'Customer login succeeds (302)');

    // Refresh CSRF after post-login rotation
    $authCartPage = httpReq('GET', $base . '/cart', null, $guestJar);
    $authCsrf = getMetaCsrf($authCartPage['body']);
    $authHdr = ['X-CSRF-TOKEN: ' . $authCsrf, 'Accept: application/json'];

    $dbQtyAfterMerge = (int) $pdo->query("SELECT COALESCE(SUM(ci.quantity), 0) FROM carts c INNER JOIN cart_items ci ON ci.cart_id = c.id WHERE c.user_id = {$custUserId}")->fetchColumn();
    check($dbQtyAfterMerge === 1, 'Guest cart merged into authenticated DB cart on login', "db_qty={$dbQtyAfterMerge}");

    $authAdd = httpReq('POST', $base . '/api/cart/items', ['variant_id' => $bpId, 'quantity' => 2], $guestJar, $authHdr, true);
    check($authAdd['status'] === 200 && ($authAdd['json']['cart']['item_count'] ?? 0) === 3, 'Authenticated user adds item to DB cart');

    $dbRowCount = (int) $pdo->query("SELECT COUNT(*) FROM carts c INNER JOIN cart_items ci ON ci.cart_id = c.id WHERE c.user_id = {$custUserId}")->fetchColumn();
    check($dbRowCount === 2, 'Two distinct variants persisted in MySQL cart_items');

    // Clear authenticated DB cart
    httpReq('DELETE', $base . '/api/cart', null, $guestJar, $authHdr);
    $dbAfterClear = (int) $pdo->query("SELECT COUNT(*) FROM carts c INNER JOIN cart_items ci ON ci.cart_id = c.id WHERE c.user_id = {$custUserId}")->fetchColumn();
    check($dbAfterClear === 0, 'Authenticated DELETE /api/cart clears DB cart_items');

    echo "\n=== 6. INACTIVE PRODUCT, INACTIVE VARIANT & POST-ADD STOCK DROP ===\n";
    $pdo->prepare("INSERT INTO products (name, slug, category, base_price, is_active) VALUES ('Temp Active', 'step4-temp-active', 'Test', '500.00', 1)")->execute();
    $tempProdId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO products (name, slug, category, base_price, is_active) VALUES ('Temp Inactive', 'step4-temp-inactive', 'Test', '500.00', 0)")->execute();
    $tempInactiveProdId = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO product_variants (product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active) VALUES (?, 'TC-S4-INA', 'Inactive Var', '{}', '500.00', 10, 0, 0)")->execute([$tempProdId]);
    $inaVarId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO product_variants (product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active) VALUES (?, 'TC-S4-ACT', 'Active Var', '{}', '500.00', 10, 0, 1)")->execute([$tempInactiveProdId]);
    $inaProdVarId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO product_variants (product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active) VALUES (?, 'TC-S4-LOW', 'Low Stock Var', '{}', '500.00', 5, 0, 1)")->execute([$tempProdId]);
    $lowVarId = (int) $pdo->lastInsertId();

    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $inaProdVarId, 'quantity' => 1], $guestJar, $authHdr, true)['status'] === 422, 'Adding inactive product rejected (422)');
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $inaVarId, 'quantity' => 1], $guestJar, $authHdr, true)['status'] === 422, 'Adding inactive variant rejected (422)');

    // Add valid low-stock variant (qty=4 of 5), then drop stock to 2 -> cart warns!
    check(httpReq('POST', $base . '/api/cart/items', ['variant_id' => $lowVarId, 'quantity' => 4], $guestJar, $authHdr, true)['status'] === 200, 'Added valid variant before stock drop');
    $pdo->prepare('UPDATE product_variants SET stock_quantity = 2 WHERE id = ?')->execute([$lowVarId]);
    $warnStock = httpReq('GET', $base . '/api/cart', null, $guestJar);
    check(($warnStock['json']['cart']['has_issues'] ?? false) === true && ($warnStock['json']['cart']['items'][0]['stock_issue'] ?? '') === 'insufficient_stock', 'Stock drop after add flagged as insufficient_stock');

    // Deactivate variant after add
    $pdo->prepare('UPDATE product_variants SET is_active = 0 WHERE id = ?')->execute([$lowVarId]);
    $warnVar = httpReq('GET', $base . '/api/cart', null, $guestJar);
    check(($warnVar['json']['cart']['items'][0]['stock_issue'] ?? '') === 'inactive_variant', 'Variant deactivation after add flagged as inactive_variant');

    // Deactivate parent product after add
    $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = ?')->execute([$tempProdId]);
    $warnProd = httpReq('GET', $base . '/api/cart', null, $guestJar);
    check(($warnProd['json']['cart']['items'][0]['stock_issue'] ?? '') === 'inactive_product', 'Product deactivation after add flagged as inactive_product');

    // Product detail page Add to Cart button wired cleanly
    $showPage = httpReq('GET', $base . '/products/trekking-backpack', null, $guestJar);
    check($showPage['status'] === 200 && str_contains($showPage['body'], 'data-add-to-cart') && str_contains($showPage['body'], 'product-quantity') && !str_contains($showPage['body'], 'Coming in Step 4'), 'Product detail page has active Add to Cart & quantity controls');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $cleanup();
}

echo "\n=== 7. CLEANUP VERIFICATION ===\n";
$usersAfter = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$productsAfter = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$variantsAfter = (int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn();
check($usersAfter === $usersBefore && $productsAfter === 3 && $variantsAfter === 6, 'Test data cleaned up; existing accounts & seeded products preserved', "users={$usersAfter}, products={$productsAfter}, variants={$variantsAfter}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
