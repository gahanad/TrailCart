<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use PDOException;
use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\ProductRepository;
use TrailCart\Services\SeoService;

class SeoController extends Controller
{
    public function sitemap(): void
    {
        $seo = new SeoService();
        $urls = [
            ['loc' => $seo->canonicalUrl('/'), 'lastmod' => null],
            ['loc' => $seo->canonicalUrl('/products'), 'lastmod' => null],
        ];

        try {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $products = (new ProductRepository($pdo))->getActiveProductsForSitemap();

            foreach ($products as $row) {
                $slug = (string) ($row['slug'] ?? '');
                if ($slug === '') {
                    continue;
                }

                $updatedAt = (string) ($row['updated_at'] ?? '');
                $lastmod = null;
                if ($updatedAt !== '') {
                    $ts = strtotime($updatedAt);
                    if ($ts !== false) {
                        $lastmod = date('Y-m-d', $ts);
                    }
                }

                $urls[] = [
                    'loc' => $seo->canonicalUrl('/products/' . rawurlencode($slug)),
                    'lastmod' => $lastmod,
                ];
            }
        } catch (PDOException) {
            // Still emit valid sitemap containing static storefront entry points.
        }

        $xmlLines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $entry) {
            $xmlLines[] = '  <url>';
            $xmlLines[] = '    <loc>' . htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            if ($entry['lastmod'] !== null) {
                $xmlLines[] = '    <lastmod>' . htmlspecialchars($entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
            }
            $xmlLines[] = '  </url>';
        }

        $xmlLines[] = '</urlset>';

        http_response_code(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo implode("\n", $xmlLines) . "\n";
    }
}
