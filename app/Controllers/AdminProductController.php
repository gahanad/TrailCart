<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\ProductRepository;
use TrailCart\Services\ProductService;

class AdminProductController extends Controller
{
    private ?ProductService $productService = null;

    public function index(): void
    {
        $products = $this->productService()->getAllForAdmin();

        $this->view('admin/products/index', [
            'title' => 'Manage Products — TrailCart Admin',
            'products' => $products,
        ]);
    }

    public function create(): void
    {
        $this->view('admin/products/create', [
            'title' => 'Add Product — TrailCart Admin',
            'errors' => [],
            'old' => [
                'name' => '',
                'slug' => '',
                'description' => '',
                'category' => '',
                'base_price' => '',
                'image' => '',
                'is_active' => '1',
            ],
        ]);
    }

    public function store(): void
    {
        $result = $this->productService()->createProduct($_POST);

        if (!$result['ok']) {
            $this->view('admin/products/create', [
                'title' => 'Add Product — TrailCart Admin',
                'errors' => $result['errors'] ?? ['general' => 'Unable to create product.'],
                'old' => [
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'slug' => trim((string) ($_POST['slug'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'category' => trim((string) ($_POST['category'] ?? '')),
                    'base_price' => trim((string) ($_POST['base_price'] ?? '')),
                    'image' => trim((string) ($_POST['image'] ?? '')),
                    'is_active' => isset($_POST['is_active']) ? '1' : '0',
                ],
            ], 422);
            return;
        }

        Session::flash('success', 'Product created successfully.');
        $this->redirect('/admin/products');
    }

    public function edit(string $id): void
    {
        $productId = $this->parseId($id);
        $product = $productId !== null ? $this->productService()->getForAdminById($productId) : null;

        if ($product === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $this->view('admin/products/edit', [
            'title' => 'Edit Product — TrailCart Admin',
            'product' => $product,
            'errors' => [],
            'old' => [
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'category' => $product->category,
                'base_price' => $product->basePrice,
                'image' => $product->image ?? '',
                'is_active' => $product->isActive ? '1' : '0',
            ],
        ]);
    }

    public function update(string $id): void
    {
        $productId = $this->parseId($id);
        $product = $productId !== null ? $this->productService()->getForAdminById($productId) : null;

        if ($product === null) {
            $this->text('404 Not Found', 404);
            return;
        }

        $result = $this->productService()->updateProduct($product->id, $_POST);

        if (!$result['ok']) {
            $this->view('admin/products/edit', [
                'title' => 'Edit Product — TrailCart Admin',
                'product' => $product,
                'errors' => $result['errors'] ?? ['general' => 'Unable to update product.'],
                'old' => [
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'slug' => trim((string) ($_POST['slug'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'category' => trim((string) ($_POST['category'] ?? '')),
                    'base_price' => trim((string) ($_POST['base_price'] ?? '')),
                    'image' => trim((string) ($_POST['image'] ?? '')),
                    'is_active' => isset($_POST['is_active']) ? '1' : '0',
                ],
            ], 422);
            return;
        }

        Session::flash('success', 'Product updated successfully.');
        $this->redirect('/admin/products');
    }

    /**
     * Deactivates a product instead of deleting it so historical orders remain intact.
     */
    public function delete(string $id): void
    {
        $productId = $this->parseId($id);

        if ($productId === null || !$this->productService()->deactivateProduct($productId)) {
            $this->text('404 Not Found', 404);
            return;
        }

        Session::flash('success', 'Product deactivated. Historical order records remain preserved.');
        $this->redirect('/admin/products');
    }

    private function parseId(string $id): ?int
    {
        if (!ctype_digit($id)) {
            return null;
        }

        $parsed = (int) $id;

        return $parsed > 0 ? $parsed : null;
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
