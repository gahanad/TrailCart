<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

use TrailCart\Core\Database;
use TrailCart\Repositories\ProductRepository;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/**
 * @return array{status: int, headers: array<string, list<string>>, body: string}
 */
function httpReq(string $method, string $url, array $data = [], array &$jar = []): array
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

    $headers = [];
    if ($jar !== []) {
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    if ($headers !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("HTTP error: {$err}");
    }

    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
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
                $jar[$kv[0]] = $kv[1];
            }
        }
    }

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'body' => substr($raw, $headerSize),
    ];
}

function getCsrf(string $html): ?string
{
    return preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/', $html, $m) ? $m[1] : null;
}

$dbConfig = require $projectRoot . '/config/database.php';
$pdo = Database::connect($dbConfig);
$repo = new ProductRepository($pdo);

// Pre-cleanup
$cleanup = static function () use ($pdo): void {
    $pdo->prepare("DELETE FROM products WHERE slug IN ('step3-test-tent', 'step3-test-tent-updated')")->execute();
    $pdo->prepare("DELETE FROM login_attempts WHERE email IN ('step3-admin@example.invalid', 'step3-cust@example.invalid')")->execute();
    $pdo->prepare("DELETE FROM users WHERE email IN ('step3-admin@example.invalid', 'step3-cust@example.invalid')")->execute();
};
$cleanup();

echo "=== 1. REPOSITORY & EXPLAIN CHECKS ===\n";
$withVariants = $repo->getActiveProductsWithVariants(12, 0);
check(count($withVariants) === 3, 'getActiveProductsWithVariants returns 3 seeded products', 'count=' . count($withVariants));
$allHaveTwo = true;
foreach ($withVariants as $p) {
    if (count($p->variants) < 2) {
        $allHaveTwo = false;
    }
}
check($allHaveTwo, 'Every seeded product includes >= 2 active variants');

$explains = [
    'Active product listing' => "EXPLAIN SELECT p.id, p.name, p.slug, p.base_price, COALESCE(MIN(v.price), p.base_price) AS starting_price, COALESCE(SUM(v.stock_quantity - v.reserved_quantity), 0) AS total_available_stock, COUNT(v.id) AS variant_count FROM products p LEFT JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1 WHERE p.is_active = 1 GROUP BY p.id ORDER BY p.id DESC LIMIT 9 OFFSET 0",
    'Product lookup by slug' => "EXPLAIN SELECT id, name, slug, description, category, base_price, image, is_active FROM products WHERE slug = 'trekking-backpack' AND is_active = 1 LIMIT 1",
    'Variant lookup by product_id' => "EXPLAIN SELECT id, product_id, sku, variant_name, attributes, price, stock_quantity, reserved_quantity, is_active FROM product_variants WHERE product_id = 1 AND is_active = 1 ORDER BY price ASC, id ASC",
];
foreach ($explains as $label => $sql) {
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    echo "  [EXPLAIN {$label}]\n";
    foreach ($rows as $r) {
        echo "    table={$r['table']} | type={$r['type']} | possible_keys=" . ($r['possible_keys'] ?? 'NULL') . ' | key=' . ($r['key'] ?? 'NULL') . " | rows={$r['rows']} | Extra={$r['Extra']}\n";
    }
}
$slugPlan = $pdo->query($explains['Product lookup by slug'])->fetch(PDO::FETCH_ASSOC);
check(($slugPlan['key'] ?? '') === 'uq_products_slug', 'EXPLAIN product lookup by slug uses uq_products_slug');
$varPlan = $pdo->query($explains['Variant lookup by product_id'])->fetch(PDO::FETCH_ASSOC);
check(($varPlan['key'] ?? '') === 'idx_product_variants_product_active', 'EXPLAIN variant lookup uses idx_product_variants_product_active');

// Start test HTTP server
$php = PHP_BINARY;
$prepend = __DIR__ . '/env_prepend.php';
$router = __DIR__ . '/ci_router.php';
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open(
    [$php, '-S', '127.0.0.1:8094', '-t', $projectRoot . '/public', $router],
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $pipes
);

try {
    usleep(700000);
    $base = 'http://127.0.0.1:8094';

    echo "\n=== 2. STOREFRONT & ASSETS (GUEST ACCESS) ===\n";
    $gJar = [];
    $home = httpReq('GET', $base . '/', [], $gJar);
    check($home['status'] === 200 && str_contains($home['body'], 'Welcome to TrailCart') && str_contains($home['body'], 'Shop Now') && str_contains($home['body'], '/products'), 'Homepage renders hero, Shop Now CTA, and Products link');
    check(str_contains($home['body'], 'Trekking Backpack') && str_contains($home['body'], 'Portable Camping Lantern') && str_contains($home['body'], 'Insulated Travel Bottle'), 'Homepage displays featured travel gear');

    $list = httpReq('GET', $base . '/products', [], $gJar);
    check($list['status'] === 200 && str_contains($list['body'], 'Trekking Backpack') && str_contains($list['body'], '3,499.00') && str_contains($list['body'], 'In Stock (39)'), 'GET /products lists active products with starting price and aggregated stock');

    $bp = httpReq('GET', $base . '/products/trekking-backpack', [], $gJar);
    check($bp['status'] === 200 && str_contains($bp['body'], 'TC-BP-40L-OLV') && str_contains($bp['body'], 'TC-BP-55L-NVY') && str_contains($bp['body'], '4,299.00'), 'GET /products/trekking-backpack renders both variants and prices');
    check(str_contains($bp['body'], '25 left') && str_contains($bp['body'], '14 left'), 'Variant available stock accurately displayed');
    // Updated in Step 9A to reflect Step 4 activating the Add to Cart button (no longer a disabled placeholder).
    check(str_contains($bp['body'], 'data-add-to-cart') && str_contains($bp['body'], 'id="add-to-cart-button"') && str_contains($bp['body'], 'Add to Cart'), 'Add to Cart button is rendered on product detail page');

    $lantern = httpReq('GET', $base . '/products/portable-camping-lantern', [], $gJar);
    check($lantern['status'] === 200 && str_contains($lantern['body'], 'TC-CL-300-WHT') && str_contains($lantern['body'], 'TC-CL-600-WRM'), 'Camping lantern detail page renders variants');

    $bottle = httpReq('GET', $base . '/products/insulated-travel-bottle', [], $gJar);
    check($bottle['status'] === 200 && str_contains($bottle['body'], 'TC-TB-750-BLK') && str_contains($bottle['body'], 'TC-TB-1000-STL'), 'Travel bottle detail page renders variants');

    $missing = httpReq('GET', $base . '/products/does-not-exist', [], $gJar);
    check($missing['status'] === 404, 'Unknown product slug returns HTTP 404', "status={$missing['status']}");

    $svgResp = httpReq('GET', $base . '/assets/images/trekking-backpack.svg', [], $gJar);
    check($svgResp['status'] === 200 && str_contains(strtolower($svgResp['headers']['content-type'][0] ?? ''), 'svg'), 'Local SVG product asset served cleanly');

    $jsResp = httpReq('GET', $base . '/assets/js/products.js', [], $gJar);
    check($jsResp['status'] === 200 && str_contains($jsResp['body'], 'data-variant-option'), 'products.js ES6 asset served cleanly');

    echo "\n=== 3. ADMIN AUTHORIZATION GUARDS ===\n";
    $guestAdm = httpReq('GET', $base . '/admin/products', [], $gJar);
    check($guestAdm['status'] === 302 && ($guestAdm['headers']['location'][0] ?? '') === '/login', 'Guest GET /admin/products redirects to /login');

    $custPwd = 'Cust!'.bin2hex(random_bytes(4));
    $adminPwd = 'Admin!'.bin2hex(random_bytes(4));
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['Step3 Cust', 'step3-cust@example.invalid', password_hash($custPwd, PASSWORD_DEFAULT), 'customer']);
    $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)')->execute(['Step3 Admin', 'step3-admin@example.invalid', password_hash($adminPwd, PASSWORD_DEFAULT), 'admin']);

    // Customer login
    $cJar = [];
    $cLoginPage = httpReq('GET', $base . '/login', [], $cJar);
    httpReq('POST', $base . '/login', ['_csrf_token' => getCsrf($cLoginPage['body']), 'email' => 'step3-cust@example.invalid', 'password' => $custPwd], $cJar);
    check(httpReq('GET', $base . '/admin/products', [], $cJar)['status'] === 403, 'Customer GET /admin/products returns 403');
    check(httpReq('GET', $base . '/admin/products/create', [], $cJar)['status'] === 403, 'Customer GET /admin/products/create returns 403');
    check(httpReq('POST', $base . '/admin/products', ['_csrf_token' => 'x', 'name' => 'Hack'], $cJar)['status'] === 403, 'Customer POST /admin/products returns 403');
    check(httpReq('POST', $base . '/admin/products/1/delete', ['_csrf_token' => 'x'], $cJar)['status'] === 403, 'Customer POST /admin/products/1/delete returns 403');

    echo "\n=== 4. ADMIN PRODUCT CRUD, VALIDATION, CSRF & DEACTIVATION ===\n";
    $aJar = [];
    $aLoginPage = httpReq('GET', $base . '/login', [], $aJar);
    httpReq('POST', $base . '/login', ['_csrf_token' => getCsrf($aLoginPage['body']), 'email' => 'step3-admin@example.invalid', 'password' => $adminPwd], $aJar);

    $admList = httpReq('GET', $base . '/admin/products', [], $aJar);
    check($admList['status'] === 200 && str_contains($admList['body'], 'Trekking Backpack'), 'Admin GET /admin/products returns 200 with product list');

    $createPage = httpReq('GET', $base . '/admin/products/create', [], $aJar);
    $csrf = getCsrf($createPage['body']);
    check($createPage['status'] === 200 && $csrf !== null, 'Admin GET /admin/products/create renders form with CSRF');

    check(httpReq('POST', $base . '/admin/products', ['_csrf_token' => 'bad', 'name' => 'X'], $aJar)['status'] === 419, 'POST /admin/products with invalid CSRF rejected (419)');

    $dupSlug = httpReq('POST', $base . '/admin/products', [
        '_csrf_token' => $csrf,
        'name' => 'Dup Backpack',
        'slug' => 'trekking-backpack',
        'category' => 'Backpacks',
        'base_price' => '1999.00',
        'is_active' => '1',
    ], $aJar);
    check($dupSlug['status'] === 422 && str_contains($dupSlug['body'], 'already exists'), 'Duplicate slug rejected (422)');

    $negPrice = httpReq('POST', $base . '/admin/products', [
        '_csrf_token' => $csrf,
        'name' => 'Bad Price',
        'slug' => 'step3-bad-price',
        'category' => 'Tents',
        'base_price' => '-50.00',
    ], $aJar);
    check($negPrice['status'] === 422 && str_contains($negPrice['body'], 'non-negative price'), 'Negative price rejected (422)');

    $badSlug = httpReq('POST', $base . '/admin/products', [
        '_csrf_token' => $csrf,
        'name' => 'Bad Slug',
        'slug' => 'Bad Slug!!',
        'category' => 'Tents',
        'base_price' => '1000.00',
    ], $aJar);
    check($badSlug['status'] === 422 && str_contains($badSlug['body'], 'lowercase letters'), 'Invalid slug format rejected (422)');

    $badImg = httpReq('POST', $base . '/admin/products', [
        '_csrf_token' => $csrf,
        'name' => 'Bad Img',
        'slug' => 'step3-bad-img',
        'category' => 'Tents',
        'base_price' => '1000.00',
        'image' => 'javascript:alert(1)',
    ], $aJar);
    check($badImg['status'] === 422 && str_contains($badImg['body'], 'valid http(s) URL'), 'javascript: image URL rejected (422)');

    // Valid create
    $created = httpReq('POST', $base . '/admin/products', [
        '_csrf_token' => $csrf,
        'name' => 'Alpine Dome Tent',
        'slug' => 'step3-test-tent',
        'category' => 'Shelters',
        'base_price' => '7499.50',
        'description' => 'Lightweight 2-person storm tent.',
        'is_active' => '1',
    ], $aJar);
    check($created['status'] === 302 && ($created['headers']['location'][0] ?? '') === '/admin/products', 'Valid POST /admin/products redirects to /admin/products');

    $newId = (int) $pdo->query("SELECT id FROM products WHERE slug = 'step3-test-tent'")->fetchColumn();
    check($newId > 0, 'Created product persisted in MySQL', "id={$newId}");

    $showNew = httpReq('GET', $base . '/products/step3-test-tent', [], $gJar);
    check($showNew['status'] === 200 && str_contains($showNew['body'], 'Alpine Dome Tent') && str_contains($showNew['body'], '7,499.50'), 'Newly created active product visible on storefront');

    // Edit & update with XSS payload in description
    $editPage = httpReq('GET', $base . "/admin/products/{$newId}/edit", [], $aJar);
    check($editPage['status'] === 200 && str_contains($editPage['body'], 'Alpine Dome Tent'), 'Admin edit page loads existing product');

    $updated = httpReq('POST', $base . "/admin/products/{$newId}/update", [
        '_csrf_token' => $csrf,
        'name' => 'Alpine Dome Tent Pro',
        'slug' => 'step3-test-tent-updated',
        'category' => 'Shelters',
        'base_price' => '7999.00',
        'description' => 'Updated <script>alert("xss")</script> description.',
        'is_active' => '1',
    ], $aJar);
    check($updated['status'] === 302 && ($updated['headers']['location'][0] ?? '') === '/admin/products', 'Valid POST update redirects to /admin/products');

    $showUpdated = httpReq('GET', $base . '/products/step3-test-tent-updated', [], $gJar);
    check($showUpdated['status'] === 200 && str_contains($showUpdated['body'], 'Alpine Dome Tent Pro') && !str_contains($showUpdated['body'], '<script>alert') && str_contains($showUpdated['body'], '&lt;script&gt;'), 'Updated product renders HTML-escaped description (XSS blocked)');

    // Deactivate with bad CSRF -> 419
    check(httpReq('POST', $base . "/admin/products/{$newId}/delete", ['_csrf_token' => 'wrong'], $aJar)['status'] === 419, 'POST deactivate with invalid CSRF rejected (419)');

    // Deactivate with valid CSRF -> row preserved, storefront returns 404
    $deact = httpReq('POST', $base . "/admin/products/{$newId}/delete", ['_csrf_token' => $csrf], $aJar);
    check($deact['status'] === 302 && ($deact['headers']['location'][0] ?? '') === '/admin/products', 'POST deactivate redirects to /admin/products');

    $isActiveDb = (int) $pdo->query("SELECT is_active FROM products WHERE id = {$newId}")->fetchColumn();
    check($isActiveDb === 0, 'Deactivated product preserved in DB with is_active=0');

    $inactive404 = httpReq('GET', $base . '/products/step3-test-tent-updated', [], $gJar);
    check($inactive404['status'] === 404, 'Inactive product returns HTTP 404 on storefront', "status={$inactive404['status']}");

    $listAfterDeact = httpReq('GET', $base . '/products', [], $gJar);
    check(!str_contains($listAfterDeact['body'], 'Alpine Dome Tent Pro'), 'Inactive product hidden from GET /products');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $cleanup();
}

echo "\n=== 5. CLEANUP CHECK ===\n";
$pCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$vCount = (int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn();
$uCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
check($pCount === 3 && $vCount === 6 && $uCount === 0, 'Database restored to clean seeded state', "products={$pCount}, variants={$vCount}, users={$uCount}");

echo "\nSUMMARY: PASSED={$passed}, FAILED={$failed}\n";
exit($failed === 0 ? 0 : 1);
