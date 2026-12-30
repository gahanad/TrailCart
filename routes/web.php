<?php

declare(strict_types=1);

use TrailCart\Controllers\AdminController;
use TrailCart\Controllers\AuthController;
use TrailCart\Controllers\HomeController;
use TrailCart\Core\Router;
use TrailCart\Middleware\AdminMiddleware;
use TrailCart\Middleware\AuthMiddleware;
use TrailCart\Middleware\CsrfMiddleware;

/** @var Router $router */
$router->get('/', [HomeController::class, 'index']);

// Authentication routes
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register'], [CsrfMiddleware::class]);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);

$router->post('/logout', [AuthController::class, 'logout'], [CsrfMiddleware::class]);

// Protected admin routes (guests -> /login, customers -> 403, admins -> 200)
$router->get('/admin', [AdminController::class, 'index'], [AuthMiddleware::class, AdminMiddleware::class]);
