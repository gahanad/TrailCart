<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

use TrailCart\Core\Database;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Services\AnalyticsService;
use TrailCart\Services\MediaService;
use TrailCart\Services\SeoService;

$dbConfig = require $projectRoot . '/config/database.php';
$pdo = Database::connection($dbConfig);
$phpBin = PHP_BINARY;
$prependFile = __DIR__ . '/env_prepend.php';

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
 * Starts a temporary PHP built-in server on an ephemeral port with optional GA4_MEASUREMENT_ID.
 *
 * @return array{proc: resource, baseUrl: string, pipes: array<int, resource>}
 */
function startServer(string $phpBin, string $projectRoot, string $prependFile, int $port, string $ga4Id = ''): array
{
    $env = getenv();
    $env['GA4_MEASUREMENT_ID'] = $ga4Id;

    $cmd = [
        $phpBin,
        '-S',
        "127.0.0.1:{$port}",
        '-t',
        $projectRoot . '/public',
        __DIR__ . '/ci_router.php',
    ];

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($cmd, $descriptors, $pipes, $projectRoot, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to start test PHP server.');
    }

    // Wait briefly for server readiness
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($fp !== false) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }

    if (!$ready) {
        proc_terminate($proc);
        throw new RuntimeException("Test server on port {$port} did not become ready.");
    }

    return ['proc' => $proc, 'baseUrl' => "http://127.0.0.1:{$port}", 'pipes' => $pipes];
}

function stopServer(array $server): void
{
    foreach ($server['pipes'] as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    if (is_resource($server['proc'])) {
        proc_terminate($server['proc']);
        proc_close($server['proc']);
    }
}

/**
 * @param array<string, string> $headers
 * @return array{status: int, headers: array<string, string>, raw_headers: string, body: string}
 */
function httpReq(string $method, string $url, array $headers = [], ?string $body = null, ?string $cookieFile = null): array
{
    $ch = curl_init($url);
    $hdrs = [];
    foreach ($headers as $k => $v) {
        $hdrs[] = "{$k}: {$v}";
    }

    $rawHeaders = '';
    $parsedHeaders = [];

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$rawHeaders, &$parsedHeaders): int {
            $rawHeaders .= $line;
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $name = strtolower(trim(substr($line, 0, $pos)));
                $val = trim(substr($line, $pos + 1));
                $parsedHeaders[$name] = isset($parsedHeaders[$name]) ? $parsedHeaders[$name] . '; ' . $val : $val;
            }
            return strlen($line);
        },
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    $respBody = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'raw_headers' => $rawHeaders,
        'body' => $respBody,
    ];
}

function extractCsrf(string $html): string
{
    if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $m) === 1) {
        return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    return '';
}

/**
 * @return list<array<string, mixed>>
 */
function extractGa4Events(string $html): array
{
    $events = [];
    if (preg_match_all('/<script\s+type="application\/json"\s+data-ga4-event>(.*?)<\/script>/is', $html, $matches) > 0) {
        foreach ($matches[1] as $raw) {
            $decoded = json_decode(trim($raw), true);
            if (is_array($decoded)) {
                $events[] = $decoded;
            }
        }
    }
    return $events;
}

/**
 * @return array<string, mixed>|null
 */
function extractJsonLd(string $html): ?array
{
    if (preg_match('/<script\s+type="application\/ld\+json">(.*?)<\/script>/is', $html, $m) === 1) {
        $decoded = json_decode(trim($m[1]), true);
        return is_array($decoded) ? $decoded : null;
    }
    return null;
}

$serverNoGa = null;
$serverWithGa = null;
$cookieCust = tempnam(sys_get_temp_dir(), 'tc8_cust_');
$cookieAdmin = tempnam(sys_get_temp_dir(), 'tc8_adm_');
$cookieGuest = tempnam(sys_get_temp_dir(), 'tc8_gst_');
$createdUserIds = [];
$createdProductIds = [];
$createdOrderIds = [];
$tempRasterFiles = [];

try {
    // 1. Unit checks for AnalyticsService config validation
    $disabledSvc = new AnalyticsService(['ga4_measurement_id' => '', 'enabled' => false]);
    check(!$disabledSvc->isEnabled() && $disabledSvc->measurementId() === '', 'GA4 disabled when Measurement ID empty');

    $invalidSvc = new AnalyticsService(['ga4_measurement_id' => 'INVALID-123']);
    check(!$invalidSvc->isEnabled(), 'GA4 rejects malformed Measurement ID');

    $validSvc = new AnalyticsService(['ga4_measurement_id' => 'g-test123456']);
    check($validSvc->isEnabled() && $validSvc->measurementId() === 'G-TEST123456', 'GA4 normalizes and accepts valid Measurement ID');

    // 2. Create isolated test users (customer + admin)
    $suffix = bin2hex(random_bytes(4));
    $custEmail = "step8_cust_{$suffix}@example.com";
    $adminEmail = "step8_adm_{$suffix}@example.com";
    $plainPw = 'Step8Pass!123';
    $pwHash = password_hash($plainPw, PASSWORD_DEFAULT);

    $stmtUser = $pdo->prepare('INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)');
    $stmtUser->execute(['Step8 Customer', $custEmail, $pwHash, 'customer']);
    $custId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $custId;

    $stmtUser->execute(['Step8 Admin', $adminEmail, $pwHash, 'admin']);
    $adminId = (int) $pdo->lastInsertId();
    $createdUserIds[] = $adminId;

    // 3. Create isolated temporary products (active, inactive, zero-variant XSS test)
    $activeSlug = "step8-active-gear-{$suffix}";
    $inactiveSlug = "step8-inactive-gear-{$suffix}";
    $xssSlug = "step8-xss-gear-{$suffix}";

    $stmtProd = $pdo->prepare(
        'INSERT INTO products (name, slug, description, category, base_price, image, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtProd->execute([
        'Step8 Active Trail Mug',
        $activeSlug,
        'Lightweight titanium trail mug for backcountry boiling.',
        'Drinkware',
        '1499.00',
        '/assets/images/insulated-travel-bottle.svg',
        1,
    ]);
    $createdProductIds[] = (int) $pdo->lastInsertId();

    $stmtProd->execute([
        'Step8 Hidden Prototype',
        $inactiveSlug,
        'Inactive product that must never appear in sitemap.',
        'Gear',
        '999.00',
        '/assets/images/product-placeholder.svg',
        0,
    ]);
    $createdProductIds[] = (int) $pdo->lastInsertId();

    $stmtProd->execute([
        'Trail Kit </script><script>alert(1)</script>',
        $xssSlug,
        '',
        'Packs',
        '2499.50',
        '/assets/images/trekking-backpack.svg',
        1,
    ]);
    $createdProductIds[] = (int) $pdo->lastInsertId();

    // 4. Create isolated test orders (1 pending, 1 paid for single/refresh test, 1 paid for concurrency test)
    $pendingOrderNum = 'TC-S8-PEND-' . strtoupper($suffix);
    $paidOrderNum = 'TC-S8-PAID-' . strtoupper($suffix);
    $concOrderNum = 'TC-S8-CONC-' . strtoupper($suffix);

    $stmtOrder = $pdo->prepare(
        "INSERT INTO orders (
            user_id, order_number, subtotal, total_amount, currency,
            shipping_name, shipping_phone, shipping_address_line,
            shipping_city, shipping_state, shipping_postal_code,
            payment_status, order_status
         ) VALUES (?, ?, ?, ?, 'INR', 'Step8 Buyer', '9999999999', '1 Trail Rd', 'Pune', 'MH', '411001', ?, ?)"
    );
    $stmtOrder->execute([$custId, $pendingOrderNum, '1299.00', '1299.00', 'pending', 'pending']);
    $pendingOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $pendingOrderId;

    $stmtOrder->execute([$custId, $paidOrderNum, '3499.00', '3499.00', 'paid', 'confirmed']);
    $paidOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $paidOrderId;

    $stmtOrder->execute([$custId, $concOrderNum, '2499.00', '2499.00', 'paid', 'confirmed']);
    $concOrderId = (int) $pdo->lastInsertId();
    $createdOrderIds[] = $concOrderId;

    // Grab an existing variant_id purely for FK integrity (stock is untouched)
    $anyVariant = $pdo->query("SELECT id, sku, price, variant_name FROM product_variants WHERE sku = 'TC-BP-40L-OLV' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $variantId = (int) $anyVariant['id'];

    $stmtOi = $pdo->prepare(
        'INSERT INTO order_items (order_id, variant_id, product_name, variant_name, sku, unit_price, quantity, line_total)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtOi->execute([$paidOrderId, $variantId, 'Trekking Backpack', '40L Olive Green', 'TC-BP-40L-OLV', '3499.00', 1, '3499.00']);

    // 5. Start server WITHOUT GA4 configured
    $serverNoGa = startServer($phpBin, $projectRoot, $prependFile, 18081, '');
    $baseNoGa = $serverNoGa['baseUrl'];

    $homeNoGa = httpReq('GET', $baseNoGa . '/');
    check($homeNoGa['status'] === 200, 'Home renders HTTP 200 without GA4');
    check(!str_contains($homeNoGa['body'], 'googletagmanager.com'), 'No GA4 gtag.js loaded when Measurement ID missing');
    check(!str_contains($homeNoGa['body'], '/assets/js/analytics.js'), 'No analytics.js loaded when Measurement ID missing');
    check(!str_contains($homeNoGa['headers']['content-security-policy'] ?? '', 'googletagmanager.com'), 'CSP excludes GA4 origins when disabled');
    check(str_contains($homeNoGa['body'], '<meta name="description"'), 'Home has meta description');
    check(str_contains($homeNoGa['body'], '<link rel="canonical"'), 'Home has canonical URL');
    check(str_contains($homeNoGa['body'], '<meta name="robots" content="index, follow">'), 'Home robots meta is index, follow');
    check(
        !str_contains($homeNoGa['body'], '/assets/js/auth.js')
        && !str_contains($homeNoGa['body'], '/assets/js/products.js')
        && !str_contains($homeNoGa['body'], '/assets/js/cart.js')
        && !str_contains($homeNoGa['body'], '/assets/js/checkout.js'),
        'Home does not load unused feature JS bundles'
    );

    // Check /products SEO, images & script loading
    $prodList = httpReq('GET', $baseNoGa . '/products');
    check($prodList['status'] === 200, 'Products listing renders HTTP 200');
    check(str_contains($prodList['body'], 'width="600"') && str_contains($prodList['body'], 'height="450"'), 'Product listing images specify width and height');
    check(str_contains($prodList['body'], 'loading="eager"') && str_contains($prodList['body'], 'fetchpriority="high"'), 'First above-the-fold product card uses eager loading and fetchpriority');
    check(
        str_contains($prodList['body'], 'loading="lazy"'),
        'Below-the-fold product cards use lazy loading'
    );
    check(
        !str_contains($prodList['body'], '/assets/js/auth.js')
        && !str_contains($prodList['body'], '/assets/js/cart.js')
        && !str_contains($prodList['body'], '/assets/js/checkout.js'),
        'Products listing skips unnecessary JS scripts'
    );

    // Check /products/{slug} SEO, JSON-LD, images, per-page scripts
    $pdp = httpReq('GET', $baseNoGa . '/products/trekking-backpack');
    check($pdp['status'] === 200, 'Product detail page renders HTTP 200');
    check(str_contains($pdp['body'], '<title>Trekking Backpack — TrailCart</title>'), 'PDP has product-specific title');
    check(str_contains($pdp['body'], '/products/trekking-backpack"'), 'PDP has canonical URL');
    check(str_contains($pdp['body'], 'loading="eager"') && str_contains($pdp['body'], 'fetchpriority="high"'), 'PDP primary image uses eager loading + fetchpriority');
    check(
        str_contains($pdp['body'], '/assets/js/products.js')
        && !str_contains($pdp['body'], '/assets/js/auth.js')
        && !str_contains($pdp['body'], '/assets/js/cart.js')
        && !str_contains($pdp['body'], '/assets/js/checkout.js'),
        'PDP loads only products.js'
    );

    $jsonLd = extractJsonLd($pdp['body']);
    check($jsonLd !== null && ($jsonLd['@context'] ?? '') === 'https://schema.org' && ($jsonLd['@type'] ?? '') === 'Product', 'PDP JSON-LD is valid Product schema');
    $offers = $jsonLd['offers'] ?? [];
    $offerList = isset($offers['@type']) ? [$offers] : (is_array($offers) ? $offers : []);
    check(
        count($offerList) === 2
        && ($offerList[0]['priceCurrency'] ?? '') === 'INR'
        && ($offerList[0]['availability'] ?? '') === 'https://schema.org/InStock',
        'PDP JSON-LD offers match real INR variants and InStock availability'
    );
    check(
        !array_key_exists('brand', $jsonLd)
        && !array_key_exists('aggregateRating', $jsonLd)
        && !array_key_exists('review', $jsonLd),
        'PDP JSON-LD never fabricates brand, aggregateRating, or review'
    );

    // Zero-variant + XSS escaping test
    $xssPdp = httpReq('GET', $baseNoGa . '/products/' . $xssSlug);
    $xssLd = extractJsonLd($xssPdp['body']);
    check(
        $xssPdp['status'] === 200
        && $xssLd !== null
        && !array_key_exists('description', $xssLd)
        && !array_key_exists('sku', $xssLd)
        && ($xssLd['offers']['availability'] ?? '') === 'https://schema.org/OutOfStock'
        && !str_contains($xssPdp['body'], '</script><script>alert(1)</script>'),
        'JSON-LD omits missing optional fields, reports OutOfStock for 0 variants, and blocks </script> XSS'
    );

    // Check 404 product robots meta
    $pdp404 = httpReq('GET', $baseNoGa . '/products/does-not-exist-step8');
    check($pdp404['status'] === 404 && str_contains($pdp404['body'], 'content="noindex, nofollow"'), 'Unknown product returns 404 with noindex, nofollow');

    // Check sitemap.xml
    $sitemap = httpReq('GET', $baseNoGa . '/sitemap.xml');
    $xmlValid = @simplexml_load_string($sitemap['body']) !== false;
    check($sitemap['status'] === 200 && $xmlValid && str_contains($sitemap['headers']['content-type'] ?? '', 'xml'), 'sitemap.xml returns valid XML HTTP 200');
    check(
        str_contains($sitemap['body'], '/products/trekking-backpack')
        && str_contains($sitemap['body'], "/products/{$activeSlug}")
        && !str_contains($sitemap['body'], "/products/{$inactiveSlug}")
        && !str_contains($sitemap['body'], '/admin')
        && !str_contains($sitemap['body'], '/login')
        && !str_contains($sitemap['body'], '/cart')
        && !str_contains($sitemap['body'], '/checkout'),
        'sitemap.xml includes active products and excludes inactive/admin/auth/cart/checkout routes'
    );

    // Check robots.txt
    $robots = httpReq('GET', $baseNoGa . '/robots.txt');
    check(
        $robots['status'] === 200
        && str_contains($robots['body'], 'Disallow: /admin')
        && str_contains($robots['body'], 'Allow: /products')
        && str_contains($robots['body'], 'Sitemap: /sitemap.xml'),
        'robots.txt serves valid directives'
    );

    // Check GA4-disabled login + paid order view does NOT consume ga4_purchase_sent_at
    $loginPage = httpReq('GET', $baseNoGa . '/login', [], null, $cookieCust);
    check(str_contains($loginPage['body'], 'content="noindex, nofollow"'), 'Login page is noindex, nofollow');
    check(str_contains($loginPage['body'], '/assets/js/auth.js') && !str_contains($loginPage['body'], '/assets/js/products.js'), 'Login page loads only auth.js');
    $csrfCust = extractCsrf($loginPage['body']);
    httpReq('POST', $baseNoGa . '/login', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
        '_csrf_token' => $csrfCust,
        'email' => $custEmail,
        'password' => $plainPw,
    ]), $cookieCust);

    $paidNoGa = httpReq('GET', $baseNoGa . '/orders/' . $paidOrderNum, [], null, $cookieCust);
    $sentWhenDisabled = $pdo->query("SELECT ga4_purchase_sent_at FROM orders WHERE id = {$paidOrderId}")->fetchColumn();
    check(
        $paidNoGa['status'] === 200
        && extractGa4Events($paidNoGa['body']) === []
        && $sentWhenDisabled === null,
        'GA4 disabled does not emit or suppress future purchase tracking'
    );

    stopServer($serverNoGa);
    $serverNoGa = null;

    // 6. Start server WITH GA4 configured (G-TEST123456)
    $serverWithGa = startServer($phpBin, $projectRoot, $prependFile, 18082, 'G-TEST123456');
    $baseGa = $serverWithGa['baseUrl'];

    // Confirm GA4 initializes & CSP updated
    $homeGa = httpReq('GET', $baseGa . '/');
    check(
        str_contains($homeGa['body'], 'https://www.googletagmanager.com/gtag/js?id=G-TEST123456')
        && str_contains($homeGa['body'], '/assets/js/analytics.js')
        && str_contains($homeGa['body'], '<meta name="ga4-measurement-id" content="G-TEST123456">')
        && str_contains($homeGa['headers']['content-security-policy'] ?? '', 'https://www.googletagmanager.com')
        && str_contains($homeGa['headers']['content-security-policy'] ?? '', 'https://www.google-analytics.com'),
        'GA4 script, meta tag, analytics.js, and CSP enabled when GA4_MEASUREMENT_ID configured'
    );

    // view_item on PDP
    $pdpGa = httpReq('GET', $baseGa . '/products/trekking-backpack', [], null, $cookieGuest);
    $pdpEvents = extractGa4Events($pdpGa['body']);
    check(
        count($pdpEvents) === 1
        && ($pdpEvents[0]['event'] ?? '') === 'view_item'
        && ($pdpEvents[0]['params']['currency'] ?? '') === 'INR'
        && ($pdpEvents[0]['params']['items'][0]['item_id'] ?? '') === 'TC-BP-40L-OLV',
        'view_item event emitted with authoritative DB SKU and INR currency'
    );

    // add_to_cart API payload (failed vs successful with manipulated client price)
    $csrfGuest = extractCsrf($pdpGa['body']);
    $badAdd = httpReq('POST', $baseGa . '/api/cart/items', [
        'Content-Type' => 'application/json',
        'X-CSRF-TOKEN' => $csrfGuest,
    ], json_encode(['variant_id' => $variantId, 'quantity' => 0]), $cookieGuest);
    $badJson = json_decode($badAdd['body'], true);
    check($badAdd['status'] === 422 && !isset($badJson['added_item']), 'Failed add_to_cart returns no added_item telemetry payload');

    $goodAdd = httpReq('POST', $baseGa . '/api/cart/items', [
        'Content-Type' => 'application/json',
        'X-CSRF-TOKEN' => $csrfGuest,
    ], json_encode(['variant_id' => $variantId, 'quantity' => 1, 'price' => 0.01]), $cookieGuest);
    $goodJson = json_decode($goodAdd['body'], true);
    $expectedPrice = round(((float) $anyVariant['price']), 2);
    check(
        $goodAdd['status'] === 200
        && ($goodJson['ok'] ?? false) === true
        && ($goodJson['added_item']['item_id'] ?? '') === 'TC-BP-40L-OLV'
        && (float) ($goodJson['added_item']['price'] ?? 0) === $expectedPrice,
        'Successful add_to_cart returns authoritative MySQL price and ignores client-manipulated price'
    );

    // Verify products.js only calls trailcartTrack after ok guard
    $productsJs = (string) file_get_contents($projectRoot . '/public/assets/js/products.js');
    $okGuardPos = strpos($productsJs, 'if (!response.ok || !data || data.ok !== true)');
    $trackPos = strpos($productsJs, "trailcartTrack('add_to_cart'");
    check($okGuardPos !== false && $trackPos !== false && $trackPos > $okGuardPos, 'products.js fires add_to_cart strictly after server success check');

    // Login customer & admin on GA4 server
    $loginGa = httpReq('GET', $baseGa . '/login', [], null, $cookieCust);
    httpReq('POST', $baseGa . '/login', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
        '_csrf_token' => extractCsrf($loginGa['body']),
        'email' => $custEmail,
        'password' => $plainPw,
    ]), $cookieCust);

    // Add item to customer cart & verify begin_checkout
    $cartPage = httpReq('GET', $baseGa . '/cart', [], null, $cookieCust);
    check(str_contains($cartPage['body'], 'content="noindex, nofollow"'), 'Cart page is noindex, nofollow');
    check(str_contains($cartPage['body'], '/assets/js/cart.js') && !str_contains($cartPage['body'], '/assets/js/products.js'), 'Cart page loads only cart.js');
    $csrfCustGa = extractCsrf($cartPage['body']);
    httpReq('POST', $baseGa . '/api/cart/items', [
        'Content-Type' => 'application/json',
        'X-CSRF-TOKEN' => $csrfCustGa,
    ], json_encode(['variant_id' => $variantId, 'quantity' => 1]), $cookieCust);

    $checkoutGa = httpReq('GET', $baseGa . '/checkout', [], null, $cookieCust);
    $checkoutEvents = extractGa4Events($checkoutGa['body']);
    check(
        $checkoutGa['status'] === 200
        && str_contains($checkoutGa['body'], 'content="noindex, nofollow"')
        && str_contains($checkoutGa['body'], '/assets/js/checkout.js')
        && count($checkoutEvents) === 1
        && ($checkoutEvents[0]['event'] ?? '') === 'begin_checkout'
        && ($checkoutEvents[0]['params']['currency'] ?? '') === 'INR'
        && (float) ($checkoutEvents[0]['params']['value'] ?? 0) === $expectedPrice,
        'begin_checkout event fires with authoritative cart total and INR currency'
    );

    // Unverified (pending) order cannot emit purchase event
    $pendView = httpReq('GET', $baseGa . '/orders/' . $pendingOrderNum, [], null, $cookieCust);
    check(
        $pendView['status'] === 200 && extractGa4Events($pendView['body']) === [],
        'Unverified pending order cannot generate purchase event'
    );

    // Admin viewing customer's paid order must NOT consume purchase event
    $loginAdm = httpReq('GET', $baseGa . '/login', [], null, $cookieAdmin);
    httpReq('POST', $baseGa . '/login', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query([
        '_csrf_token' => extractCsrf($loginAdm['body']),
        'email' => $adminEmail,
        'password' => $plainPw,
    ]), $cookieAdmin);
    $adminDash = httpReq('GET', $baseGa . '/admin', [], null, $cookieAdmin);
    check($adminDash['status'] === 200 && str_contains($adminDash['body'], 'content="noindex, nofollow"'), 'Admin dashboard is noindex, nofollow');

    $adminOrderView = httpReq('GET', $baseGa . '/orders/' . $paidOrderNum, [], null, $cookieAdmin);
    $sentAfterAdmin = $pdo->query("SELECT ga4_purchase_sent_at FROM orders WHERE id = {$paidOrderId}")->fetchColumn();
    check(
        $adminOrderView['status'] === 200
        && extractGa4Events($adminOrderView['body']) === []
        && $sentAfterAdmin === null,
        'Admin viewing customer order does not emit or consume purchase event'
    );

    // Customer's FIRST view of verified paid order emits purchase event exactly once
    $paidFirst = httpReq('GET', $baseGa . '/orders/' . $paidOrderNum, [], null, $cookieCust);
    $paidEventsFirst = extractGa4Events($paidFirst['body']);
    check(
        $paidFirst['status'] === 200
        && count($paidEventsFirst) === 1
        && ($paidEventsFirst[0]['event'] ?? '') === 'purchase'
        && ($paidEventsFirst[0]['params']['transaction_id'] ?? '') === $paidOrderNum
        && ($paidEventsFirst[0]['params']['currency'] ?? '') === 'INR'
        && (float) ($paidEventsFirst[0]['params']['value'] ?? 0) === 3499.0,
        'Verified paid order emits GA4 purchase event on first owner view'
    );

    // Refreshing confirmation page does NOT duplicate purchase event
    $paidSecond = httpReq('GET', $baseGa . '/orders/' . $paidOrderNum, [], null, $cookieCust);
    check(
        $paidSecond['status'] === 200 && extractGa4Events($paidSecond['body']) === [],
        'Refreshing order confirmation page does not duplicate purchase event'
    );

    // 7. Concurrent 2-process atomic purchase event claim test
    $workerScript = __DIR__ . '/workers/claim_purchase_worker.php';
    $cmdWorker = [$phpBin, $workerScript, (string) $concOrderId, (string) $custId];
    $p1 = proc_open($cmdWorker, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
    $p2 = proc_open($cmdWorker, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);
    $out1 = trim((string) stream_get_contents($pipes1[1]));
    $out2 = trim((string) stream_get_contents($pipes2[1]));
    fclose($pipes1[1]); fclose($pipes1[2]); proc_close($p1);
    fclose($pipes2[1]); fclose($pipes2[2]); proc_close($p2);

    $claimedCount = ($out1 === 'CLAIMED=1' ? 1 : 0) + ($out2 === 'CLAIMED=1' ? 1 : 0);
    check($claimedCount === 1, 'Concurrent purchase-event claims allow strictly 1 winner', "{$out1}, {$out2}");

    // 8. Image assets HTTP 200 & MIME + MediaService WebP fallback
    foreach ([
        '/assets/images/trekking-backpack.svg' => 'svg',
        '/assets/images/portable-camping-lantern.svg' => 'svg',
        '/assets/images/insulated-travel-bottle.svg' => 'svg',
        '/assets/images/product-placeholder.svg' => 'svg',
    ] as $assetPath => $expected) {
        $resp = httpReq('GET', $baseGa . $assetPath);
        check($resp['status'] === 200 && str_contains(strtolower($resp['headers']['content-type'] ?? ''), $expected), "Image asset returns HTTP 200 ({$assetPath})");
    }

    check(MediaService::webpAlternative('/assets/images/trekking-backpack.svg') === null, 'MediaService skips SVGs');
    check(MediaService::webpAlternative('/assets/images/../secrets.png') === null, 'MediaService blocks path traversal');

    $tmpPng = $projectRoot . '/public/assets/images/__step8_tmp.png';
    $tmpWebp = $projectRoot . '/public/assets/images/__step8_tmp.webp';
    file_put_contents($tmpPng, 'png');
    file_put_contents($tmpWebp, 'webp');
    $tempRasterFiles = [$tmpPng, $tmpWebp];
    check(MediaService::webpAlternative('/assets/images/__step8_tmp.png') === '/assets/images/__step8_tmp.webp', 'MediaService resolves existing WebP sibling');
    unlink($tmpWebp);
    check(MediaService::webpAlternative('/assets/images/__step8_tmp.png') === null, 'MediaService falls back cleanly when WebP missing');

    // Clean up customer's cart before deleting test user
    httpReq('DELETE', $baseGa . '/api/cart', ['X-CSRF-TOKEN' => $csrfCustGa], null, $cookieCust);

    stopServer($serverWithGa);
    $serverWithGa = null;
} finally {
    if ($serverNoGa !== null) {
        stopServer($serverNoGa);
    }
    if ($serverWithGa !== null) {
        stopServer($serverWithGa);
    }
    foreach ($tempRasterFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    foreach ([$cookieCust, $cookieAdmin, $cookieGuest] as $c) {
        if (is_string($c) && is_file($c)) {
            @unlink($c);
        }
    }

    if ($createdOrderIds !== []) {
        $in = implode(',', array_map('intval', $createdOrderIds));
        $pdo->exec("DELETE FROM order_items WHERE order_id IN ({$in})");
        $pdo->exec("DELETE FROM orders WHERE id IN ({$in})");
    }
    if ($createdUserIds !== []) {
        $in = implode(',', array_map('intval', $createdUserIds));
        $pdo->exec("DELETE FROM login_attempts WHERE email LIKE 'step8_%@example.com'");
        $pdo->exec("DELETE FROM cart_items WHERE cart_id IN (SELECT id FROM carts WHERE user_id IN ({$in}))");
        $pdo->exec("DELETE FROM carts WHERE user_id IN ({$in})");
        $pdo->exec("DELETE FROM users WHERE id IN ({$in})");
    }
    if ($createdProductIds !== []) {
        $in = implode(',', array_map('intval', $createdProductIds));
        $pdo->exec("DELETE FROM products WHERE id IN ({$in})");
    }
}

echo "\nSTEP8_SUMMARY passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
