<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;
use TrailCart\Models\Product;
use TrailCart\Models\ProductVariant;

class ProductRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Returns active products with aggregated starting price, total available stock,
     * and active variant count in a single query (no N+1).
     *
     * @return list<Product>
     */
    public function getAllActiveProducts(int $limit = 12, int $offset = 0): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.name, p.slug, p.description, p.category, p.base_price,
                    p.image, p.is_active, p.created_at, p.updated_at,
                    COALESCE(MIN(v.price), p.base_price) AS starting_price,
                    COALESCE(SUM(v.stock_quantity - v.reserved_quantity), 0) AS total_available_stock,
                    COUNT(v.id) AS variant_count
             FROM products p
             LEFT JOIN product_variants v
               ON v.product_id = p.id
              AND v.is_active = 1
             WHERE p.is_active = 1
             GROUP BY p.id, p.name, p.slug, p.description, p.category, p.base_price,
                      p.image, p.is_active, p.created_at, p.updated_at
             ORDER BY p.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static fn (array $row): Product => Product::fromArray($row),
            $rows
        );
    }

    public function countActiveProducts(): int
    {
        $stmt = $this->db->query('SELECT COUNT(*) FROM products WHERE is_active = 1');

        return (int) ($stmt ? $stmt->fetchColumn() : 0);
    }

    /**
     * Returns minimal slug and last-updated timestamp for active products (used by sitemap.xml).
     *
     * @return list<array{slug: string, updated_at: string}>
     */
    public function getActiveProductsForSitemap(): array
    {
        $stmt = $this->db->query(
            'SELECT slug, updated_at
             FROM products
             WHERE is_active = 1
             ORDER BY id ASC'
        );

        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * Fetches an active product by its unique slug.
     */
    public function getProductBySlug(string $slug): ?Product
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.name, p.slug, p.description, p.category, p.base_price,
                    p.image, p.is_active, p.created_at, p.updated_at
             FROM products p
             WHERE p.slug = :slug
               AND p.is_active = 1
             LIMIT 1'
        );
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return Product::fromArray($row);
    }

    /**
     * Fetches all active variants for a product using idx_product_variants_product_active.
     *
     * @return list<ProductVariant>
     */
    public function getVariantsByProductId(int $productId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, product_id, sku, variant_name, attributes, price,
                    stock_quantity, reserved_quantity, is_active
             FROM product_variants
             WHERE product_id = :product_id
               AND is_active = 1
             ORDER BY price ASC, id ASC'
        );
        $stmt->execute(['product_id' => $productId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static fn (array $row): ProductVariant => ProductVariant::fromArray($row),
            $rows
        );
    }

    /**
     * Fetches active products together with their active variants in two queries total (no N+1).
     *
     * @return list<Product>
     */
    public function getActiveProductsWithVariants(int $limit = 12, int $offset = 0): array
    {
        $products = $this->getAllActiveProducts($limit, $offset);

        if ($products === []) {
            return [];
        }

        $productIds = array_map(static fn (Product $product): int => $product->id, $products);
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));

        $stmt = $this->db->prepare(
            "SELECT id, product_id, sku, variant_name, attributes, price,
                    stock_quantity, reserved_quantity, is_active
             FROM product_variants
             WHERE product_id IN ({$placeholders})
               AND is_active = 1
             ORDER BY product_id ASC, price ASC, id ASC"
        );
        $stmt->execute($productIds);

        /** @var array<int, list<ProductVariant>> $grouped */
        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $variant = ProductVariant::fromArray($row);
            $grouped[$variant->productId][] = $variant;
        }

        return array_map(
            static fn (Product $p): Product => new Product(
                id: $p->id,
                name: $p->name,
                slug: $p->slug,
                description: $p->description,
                category: $p->category,
                basePrice: $p->basePrice,
                image: $p->image,
                isActive: $p->isActive,
                createdAt: $p->createdAt,
                updatedAt: $p->updatedAt,
                startingPrice: $p->startingPrice,
                totalAvailableStock: $p->totalAvailableStock,
                variantCount: $p->variantCount,
                variants: $grouped[$p->id] ?? []
            ),
            $products
        );
    }

    /**
     * Returns all products (active & inactive) for the admin management table.
     *
     * @return list<Product>
     */
    public function getAllProductsForAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT p.id, p.name, p.slug, p.description, p.category, p.base_price,
                    p.image, p.is_active, p.created_at, p.updated_at,
                    COALESCE(MIN(v.price), p.base_price) AS starting_price,
                    COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.stock_quantity - v.reserved_quantity ELSE 0 END), 0) AS total_available_stock,
                    COUNT(v.id) AS variant_count
             FROM products p
             LEFT JOIN product_variants v ON v.product_id = p.id
             GROUP BY p.id, p.name, p.slug, p.description, p.category, p.base_price,
                      p.image, p.is_active, p.created_at, p.updated_at
             ORDER BY p.id DESC'
        );

        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        return array_map(
            static fn (array $row): Product => Product::fromArray($row),
            $rows
        );
    }

    public function findById(int $id): ?Product
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, slug, description, category, base_price,
                    image, is_active, created_at, updated_at
             FROM products
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Product::fromArray($row) : null;
    }

    public function slugExists(string $slug, ?int $excludeProductId = null): bool
    {
        if ($excludeProductId !== null) {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM products WHERE slug = :slug AND id != :id LIMIT 1'
            );
            $stmt->execute(['slug' => $slug, 'id' => $excludeProductId]);
        } else {
            $stmt = $this->db->prepare('SELECT 1 FROM products WHERE slug = :slug LIMIT 1');
            $stmt->execute(['slug' => $slug]);
        }

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{name: string, slug: string, description: string, category: string, base_price: string, image: ?string, is_active: int} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products (name, slug, description, category, base_price, image, is_active)
             VALUES (:name, :slug, :description, :category, :base_price, :image, :is_active)'
        );
        $stmt->execute([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'],
            'category' => $data['category'],
            'base_price' => $data['base_price'],
            'image' => $data['image'],
            'is_active' => $data['is_active'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array{name: string, slug: string, description: string, category: string, base_price: string, image: ?string, is_active: int} $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE products
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 category = :category,
                 base_price = :base_price,
                 image = :image,
                 is_active = :is_active
             WHERE id = :id
             LIMIT 1'
        );

        return $stmt->execute([
            'id' => $id,
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'],
            'category' => $data['category'],
            'base_price' => $data['base_price'],
            'image' => $data['image'],
            'is_active' => $data['is_active'],
        ]);
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE products SET is_active = :is_active WHERE id = :id LIMIT 1'
        );

        return $stmt->execute([
            'id' => $id,
            'is_active' => $isActive ? 1 : 0,
        ]);
    }
}
