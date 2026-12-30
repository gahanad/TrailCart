<?php

declare(strict_types=1);

namespace TrailCart\Services;

use PDOException;
use TrailCart\Models\Product;
use TrailCart\Repositories\ProductRepository;

class ProductService
{
    public const DEFAULT_PER_PAGE = 9;

    private const MAX_NAME_LENGTH = 180;
    private const MAX_SLUG_LENGTH = 200;
    private const MAX_CATEGORY_LENGTH = 100;
    private const MAX_IMAGE_LENGTH = 255;

    public function __construct(private readonly ProductRepository $repository)
    {
    }

    /**
     * @return array{products: list<Product>, page: int, per_page: int, total: int, total_pages: int}
     */
    public function getCataloguePage(int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $safePerPage = max(1, min(48, $perPage));
        $total = $this->repository->countActiveProducts();
        $totalPages = max(1, (int) ceil($total / $safePerPage));
        $safePage = max(1, min($page, $totalPages));
        $offset = ($safePage - 1) * $safePerPage;

        $products = $this->repository->getAllActiveProducts($safePerPage, $offset);

        return [
            'products' => $products,
            'page' => $safePage,
            'per_page' => $safePerPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @return list<Product>
     */
    public function getFeaturedProducts(int $limit = 3): array
    {
        return $this->repository->getActiveProductsWithVariants($limit, 0);
    }

    public function getProductDetailsBySlug(string $slug): ?Product
    {
        $normalized = strtolower(trim($slug));

        if (!$this->isValidSlug($normalized)) {
            return null;
        }

        $product = $this->repository->getProductBySlug($normalized);

        if ($product === null) {
            return null;
        }

        $variants = $this->repository->getVariantsByProductId($product->id);
        $totalStock = 0;
        $minPrice = null;

        foreach ($variants as $variant) {
            $totalStock += $variant->availableStock();
            if ($minPrice === null || (float) $variant->price < (float) $minPrice) {
                $minPrice = $variant->price;
            }
        }

        return new Product(
            id: $product->id,
            name: $product->name,
            slug: $product->slug,
            description: $product->description,
            category: $product->category,
            basePrice: $product->basePrice,
            image: $product->image,
            isActive: $product->isActive,
            createdAt: $product->createdAt,
            updatedAt: $product->updatedAt,
            startingPrice: $minPrice ?? $product->basePrice,
            totalAvailableStock: $totalStock,
            variantCount: count($variants),
            variants: $variants
        );
    }

    /**
     * @return list<Product>
     */
    public function getAllForAdmin(): array
    {
        return $this->repository->getAllProductsForAdmin();
    }

    public function getForAdminById(int $id): ?Product
    {
        return $id > 0 ? $this->repository->findById($id) : null;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, id?: int, errors?: array<string, string>}
     */
    public function createProduct(array $input): array
    {
        $validation = $this->validateInput($input, null);

        if (!$validation['ok']) {
            return ['ok' => false, 'errors' => $validation['errors']];
        }

        try {
            $id = $this->repository->create($validation['data']);

            return ['ok' => true, 'id' => $id];
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return [
                    'ok' => false,
                    'errors' => ['slug' => 'A product with this slug already exists.'],
                ];
            }

            $this->logDatabaseError('create', $e);

            return [
                'ok' => false,
                'errors' => ['general' => 'Unable to save product right now. Please try again.'],
            ];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function updateProduct(int $id, array $input): array
    {
        if ($this->repository->findById($id) === null) {
            return ['ok' => false, 'errors' => ['general' => 'Product not found.']];
        }

        $validation = $this->validateInput($input, $id);

        if (!$validation['ok']) {
            return ['ok' => false, 'errors' => $validation['errors']];
        }

        try {
            $this->repository->update($id, $validation['data']);

            return ['ok' => true];
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return [
                    'ok' => false,
                    'errors' => ['slug' => 'A product with this slug already exists.'],
                ];
            }

            $this->logDatabaseError('update', $e);

            return [
                'ok' => false,
                'errors' => ['general' => 'Unable to update product right now. Please try again.'],
            ];
        }
    }

    /**
     * Deactivates a product instead of hard-deleting it to protect historical orders.
     */
    public function deactivateProduct(int $id): bool
    {
        if ($this->repository->findById($id) === null) {
            return false;
        }

        try {
            return $this->repository->setActive($id, false);
        } catch (PDOException $e) {
            $this->logDatabaseError('deactivate', $e);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, data?: array{name: string, slug: string, description: string, category: string, base_price: string, image: ?string, is_active: int}, errors?: array<string, string>}
     */
    private function validateInput(array $input, ?int $excludeId): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $slug = strtolower(trim((string) ($input['slug'] ?? '')));
        $description = trim((string) ($input['description'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $basePriceRaw = trim((string) ($input['base_price'] ?? ''));
        $imageRaw = trim((string) ($input['image'] ?? ''));
        $isActive = isset($input['is_active']) && in_array((string) $input['is_active'], ['1', 'on', 'true'], true) ? 1 : 0;

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Product name is required.';
        } elseif (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > self::MAX_NAME_LENGTH) {
            $errors['name'] = 'Product name must be between 2 and 180 characters.';
        }

        if ($slug === '') {
            $errors['slug'] = 'Product slug is required.';
        } elseif (!$this->isValidSlug($slug)) {
            $errors['slug'] = 'Slug may contain only lowercase letters, numbers, and single hyphens.';
        } elseif ($this->repository->slugExists($slug, $excludeId)) {
            $errors['slug'] = 'A product with this slug already exists.';
        }

        if ($category === '') {
            $errors['category'] = 'Category is required.';
        } elseif (mb_strlen($category, 'UTF-8') > self::MAX_CATEGORY_LENGTH) {
            $errors['category'] = 'Category must not exceed 100 characters.';
        }

        if ($basePriceRaw === '') {
            $errors['base_price'] = 'Base price is required.';
        } elseif (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $basePriceRaw) !== 1) {
            $errors['base_price'] = 'Enter a valid non-negative price with up to 2 decimal places.';
        }

        $image = null;
        if ($imageRaw !== '') {
            if (strlen($imageRaw) > self::MAX_IMAGE_LENGTH) {
                $errors['image'] = 'Image URL must not exceed 255 characters.';
            } elseif (!$this->isValidImageUrl($imageRaw)) {
                $errors['image'] = 'Image must be a valid http(s) URL or /assets/ path.';
            } else {
                $image = $imageRaw;
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        return [
            'ok' => true,
            'data' => [
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'category' => $category,
                'base_price' => number_format((float) $basePriceRaw, 2, '.', ''),
                'image' => $image,
                'is_active' => $isActive,
            ],
        ];
    }

    private function isValidSlug(string $slug): bool
    {
        return strlen($slug) >= 2
            && strlen($slug) <= self::MAX_SLUG_LENGTH
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }

    private function isValidImageUrl(string $url): bool
    {
        if (str_starts_with($url, '/assets/')) {
            return !str_contains($url, '..') && preg_match('#^/assets/[A-Za-z0-9/_\-.]+$#', $url) === 1;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    private function logDatabaseError(string $context, PDOException $exception): void
    {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir) || !is_writable($logDir)) {
            return;
        }

        $line = sprintf(
            "[%s] PRODUCT_DB_ERROR (%s): %s\n",
            date('Y-m-d H:i:s'),
            $context,
            $exception->getCode()
        );
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
