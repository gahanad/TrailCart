<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\ProductRepository;
use TrailCart\Services\ProductService;

class ProductController extends Controller
{
    private ?ProductService $productService = null;

    public function index(): void
    {
        $pageRaw = $_GET['page'] ?? '1';
        $page = is_string($pageRaw) && ctype_digit($pageRaw) ? (int) $pageRaw : 1;

        $catalogue = $this->productService()->getCataloguePage($page);

        $this->view('products/index', [
            'title' => 'Shop Travel Gear — TrailCart',
            'catalogue' => $catalogue,
        ]);
    }

    public function show(string $slug): void
    {
        $product = $this->productService()->getProductDetailsBySlug($slug);

        if ($product === null) {
            http_response_code(404);
            $this->view('products/show', [
                'title' => 'Product Not Found — TrailCart',
                'product' => null,
            ], 404);
            return;
        }

        $this->view('products/show', [
            'title' => $product->name . ' — TrailCart',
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
