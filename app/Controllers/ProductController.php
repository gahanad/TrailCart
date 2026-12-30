<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\ProductRepository;
use TrailCart\Services\AnalyticsService;
use TrailCart\Services\ProductService;
use TrailCart\Services\SeoService;

class ProductController extends Controller
{
    private ?ProductService $productService = null;

    public function index(): void
    {
        $pageRaw = $_GET['page'] ?? '1';
        $page = is_string($pageRaw) && ctype_digit($pageRaw) ? max(1, (int) $pageRaw) : 1;

        $catalogue = $this->productService()->getCataloguePage($page);
        $seo = new SeoService();
        $resolvedPage = (int) ($catalogue['page'] ?? $page);

        $this->view('products/index', [
            'title' => $resolvedPage > 1
                ? "Shop Travel Gear (Page {$resolvedPage}) — TrailCart"
                : 'Shop Travel Gear — TrailCart',
            'metaDescription' => 'Browse active TrailCart travel gear including trekking backpacks, camping lanterns, and insulated bottles with INR pricing.',
            'canonicalUrl' => $seo->canonicalUrl('/products', $resolvedPage),
            'robotsMeta' => 'index, follow',
            'pageScripts' => [],
            'catalogue' => $catalogue,
        ]);
    }

    public function show(string $slug): void
    {
        $product = $this->productService()->getProductDetailsBySlug($slug);

        if ($product === null) {
            $this->view('products/show', [
                'title' => 'Product Not Found — TrailCart',
                'metaDescription' => 'The requested product could not be found on TrailCart.',
                'robotsMeta' => 'noindex, nofollow',
                'pageScripts' => [],
                'product' => null,
            ], 404);
            return;
        }

        $seo = new SeoService();
        $canonicalUrl = $seo->canonicalUrl('/products/' . rawurlencode($product->slug));
        $analytics = AnalyticsService::fromConfig();

        $ga4Events = [];
        if ($analytics->isEnabled()) {
            $ga4Events[] = $analytics->buildViewItemEvent($product);
        }

        $this->view('products/show', [
            'title' => $product->name . ' — TrailCart',
            'metaDescription' => $seo->metaDescription($product->description),
            'canonicalUrl' => $canonicalUrl,
            'robotsMeta' => 'index, follow',
            'jsonLd' => $seo->buildProductJsonLd($product, $canonicalUrl),
            'ga4Events' => $ga4Events,
            'pageScripts' => ['/assets/js/products.js'],
            'product' => $product,
        ]);
    }

    private function productService(): ProductService
    {
        if ($this->productService === null) {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $this->productService = new ProductService(new ProductRepository($pdo));
        }

        return $this->productService;
    }
}
