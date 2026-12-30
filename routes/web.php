<?php

declare(strict_types=1);

use TrailCart\Controllers\HomeController;
use TrailCart\Core\Router;

/** @var Router $router */
$router->get('/', [HomeController::class, 'index']);
