<?php

declare(strict_types=1);

namespace TrailCart\Repositories;

use PDO;

class CartRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findCartIdByUserId(int $userId): ?int
    {
        $stmt = $this->db->prepare('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1');
        $stmt->execute(['user_id' => $userId]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (int) $value;
    }

    public function findOrCreateCartId(int $userId): int
    {
        $existing = $this->findCartIdByUserId($userId);
        if ($existing !== null) {
            return $existing;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO carts (user_id) VALUES (:user_id)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
        );
        $stmt->execute(['user_id' => $userId]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Returns [variant_id => quantity] for an authenticated user's cart.
     *
     * @return array<int, int>
     */
    public function getUserCartQuantities(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ci.variant_id, ci.quantity
             FROM carts c
             INNER JOIN cart_items ci ON ci.cart_id = c.id
             WHERE c.user_id = :user_id
             ORDER BY ci.id ASC'
        );
        $stmt->execute(['user_id' => $userId]);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['variant_id']] = (int) $row['quantity'];
        }

        return $map;
    }

    public function getUserCartItemCount(int $userId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(ci.quantity), 0)
             FROM carts c
             INNER JOIN cart_items ci ON ci.cart_id = c.id
             WHERE c.user_id = :user_id'
        );
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    public function setUserItemQuantity(int $cartId, int $variantId, int $quantity): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO cart_items (cart_id, variant_id, quantity)
             VALUES (:cart_id, :variant_id, :quantity)
             ON DUPLICATE KEY UPDATE quantity = :updated_quantity'
        );
        $stmt->execute([
            'cart_id' => $cartId,
            'variant_id' => $variantId,
            'quantity' => $quantity,
            'updated_quantity' => $quantity,
        ]);
    }

    public function removeUserItem(int $cartId, int $variantId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM cart_items
             WHERE cart_id = :cart_id AND variant_id = :variant_id
             LIMIT 1'
        );
        $stmt->execute([
            'cart_id' => $cartId,
            'variant_id' => $variantId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function clearUserCart(int $cartId): void
    {
        $stmt = $this->db->prepare('DELETE FROM cart_items WHERE cart_id = :cart_id');
        $stmt->execute(['cart_id' => $cartId]);
    }

    /**
     * Fetches authoritative variant and parent product details in one query (no N+1).
     *
     * @param list<int> $variantIds
     * @return array<int, array<string, mixed>>
     */
    public function getVariantsWithProductsByIds(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(
            $variantIds,
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT v.id AS variant_id,
                    v.product_id,
                    v.sku,
                    v.variant_name,
                    v.price,
                    v.stock_quantity,
                    v.reserved_quantity,
                    v.is_active AS variant_is_active,
                    p.name AS product_name,
                    p.slug AS product_slug,
                    p.category,
                    p.image,
                    p.is_active AS product_is_active
             FROM product_variants v
             INNER JOIN products p ON p.id = v.product_id
             WHERE v.id IN ({$placeholders})"
        );
        $stmt->execute($ids);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['variant_id']] = $row;
        }

        return $map;
    }

    /**
     * Fetches a single authoritative variant with its parent product.
     *
     * @return array<string, mixed>|null
     */
    public function getVariantWithProductById(int $variantId): ?array
    {
        $results = $this->getVariantsWithProductsByIds([$variantId]);

        return $results[$variantId] ?? null;
    }
}
