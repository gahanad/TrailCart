<?php

declare(strict_types=1);

namespace TrailCart\Services;

use TrailCart\Models\Product;

/**
 * Generates SEO metadata, canonical URLs, and Schema.org Product JSON-LD
 * strictly from authoritative database records. Never fabricates brand,
 * ratings, or review data.
 */
class SeoService
{
    private readonly string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        if ($baseUrl === null) {
            /** @var array{url?: string} $appConfig */
            $appConfig = require dirname(__DIR__, 2) . '/config/app.php';
            $baseUrl = (string) ($appConfig['url'] ?? 'http://localhost');
        }

        $this->baseUrl = rtrim(trim($baseUrl), '/');
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Produces a clean canonical URL rooted at APP_URL without tracking query params.
     */
    public function canonicalUrl(string $path, int $page = 1): string
    {
        $normalized = '/' . ltrim($path, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        $url = $this->baseUrl . $normalized;

        if ($page > 1) {
            $url .= '?page=' . $page;
        }

        return $url;
    }

    /**
     * Converts a relative asset URL (e.g. /assets/images/x.svg) into an absolute URL.
     */
    public function absoluteUrl(string $urlOrPath): string
    {
        $trimmed = trim($urlOrPath);
        if ($trimmed === '') {
            return $this->baseUrl . '/assets/images/product-placeholder.svg';
        }

        if (preg_match('#^https?://#i', $trimmed) === 1) {
            return $trimmed;
        }

        return $this->baseUrl . '/' . ltrim($trimmed, '/');
    }

    /**
     * Generates a clean single-line meta description capped at $maxLength characters.
     */
    public function metaDescription(string $rawText, int $maxLength = 155): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags($rawText)));
        if ($clean === '') {
            return '';
        }

        if (mb_strlen($clean, 'UTF-8') <= $maxLength) {
            return $clean;
        }

        $slice = mb_substr($clean, 0, $maxLength - 1, 'UTF-8');
        $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace >= (int) ($maxLength * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
        }

        return rtrim($slice, ".,;:- \t\n\r") . '…';
    }

    /**
     * Builds Schema.org Product JSON-LD from real database Product + active ProductVariant records.
     *
     * Omits optional properties when unavailable. Never invents brand, reviews, or ratings.
     *
     * @return array<string, mixed>
     */
    public function buildProductJsonLd(Product $product, string $canonicalUrl): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'url' => $canonicalUrl,
            'image' => [$this->absoluteUrl($product->imageUrl())],
        ];

        $description = $this->metaDescription($product->description, 300);
        if ($description !== '') {
            $schema['description'] = $description;
        }

        if (trim($product->category) !== '') {
            $schema['category'] = $product->category;
        }

        $variants = $product->variants;

        if (count($variants) === 1) {
            $variant = $variants[0];
            if ($variant->sku !== '') {
                $schema['sku'] = $variant->sku;
            }
            $schema['offers'] = [
                '@type' => 'Offer',
                'url' => $canonicalUrl,
                'priceCurrency' => 'INR',
                'price' => number_format(CartService::decimalToPaise($variant->price) / 100, 2, '.', ''),
                'availability' => $variant->isInStock()
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
            ];
            if ($variant->sku !== '') {
                $schema['offers']['sku'] = $variant->sku;
            }
        } elseif (count($variants) > 1) {
            $offers = [];
            foreach ($variants as $variant) {
                $offer = [
                    '@type' => 'Offer',
                    'url' => $canonicalUrl,
                    'priceCurrency' => 'INR',
                    'price' => number_format(CartService::decimalToPaise($variant->price) / 100, 2, '.', ''),
                    'availability' => $variant->isInStock()
                        ? 'https://schema.org/InStock'
                        : 'https://schema.org/OutOfStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                ];
                if ($variant->sku !== '') {
                    $offer['sku'] = $variant->sku;
                }
                if ($variant->variantName !== '') {
                    $offer['name'] = $product->name . ' — ' . $variant->variantName;
                }
                $offers[] = $offer;
            }
            $schema['offers'] = $offers;
        } else {
            // No active variants exist; reflect out-of-stock honestly without inventing prices.
            $schema['offers'] = [
                '@type' => 'Offer',
                'url' => $canonicalUrl,
                'priceCurrency' => 'INR',
                'price' => number_format(CartService::decimalToPaise($product->basePrice) / 100, 2, '.', ''),
                'availability' => 'https://schema.org/OutOfStock',
            ];
        }

        return $schema;
    }

    /**
     * Encodes structured data safely for <script type="application/ld+json">.
     *
     * @param array<string, mixed> $schema
     */
    public static function encodeJsonLd(array $schema): string
    {
        $json = json_encode(
            $schema,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return $json !== false ? $json : '{}';
    }
}
