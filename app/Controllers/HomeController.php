<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use PDOException;
use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Repositories\ProductRepository;
use TrailCart\Services\ProductService;

class HomeController extends Controller
{
    public function index(): void
    {
        $featuredProducts = [];

        try {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $service = new ProductService(new ProductRepository($pdo));
            $featuredProducts = $service->getFeaturedProducts(3);
        } catch (PDOException) {
            $featuredProducts = [];
        }

        $this->view('home', [
            'title' => 'TrailCart — Travel Gear for the Open Trail',
            'featuredProducts' => $featuredProducts,
        ]);
    }
}
