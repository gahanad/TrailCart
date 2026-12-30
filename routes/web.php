<?php

declare(strict_types=1);

use TrailCart\Controllers\AdminController;
use TrailCart\Controllers\AdminProductController;
use TrailCart\Controllers\AuthController;
use TrailCart\Controllers\CartController;
use TrailCart\Controllers\CheckoutController;
use TrailCart\Controllers\HomeController;
use TrailCart\Controllers\PaymentController;
use TrailCart\Controllers\ProductController;
use TrailCart\Controllers\SeoController;
use TrailCart\Core\Router;
use TrailCart\Middleware\AdminMiddleware;
use TrailCart\Middleware\AuthMiddleware;
use TrailCart\Middleware\CsrfMiddleware;

/** @var Router $router */
$router->get('/', [HomeController::class, 'index']);
$router->get('/sitemap.xml', [SeoController::class, 'sitemap']);

// Public product catalogue routes
$router->get('/products', [ProductController::class, 'index']);
$router->get('/products/{slug}', [ProductController::class, 'show']);

// Shopping cart page & JSON API routes (guest session cart + authenticated DB cart)
$router->get('/cart', [CartController::class, 'index']);
$router->get('/api/cart', [CartController::class, 'show']);
$router->post('/api/cart/items', [CartController::class, 'addItem'], [CsrfMiddleware::class]);
$router->patch('/api/cart/items/{variantId}', [CartController::class, 'updateItem'], [CsrfMiddleware::class]);
$router->delete('/api/cart/items/{variantId}', [CartController::class, 'removeItem'], [CsrfMiddleware::class]);
$router->delete('/api/cart', [CartController::class, 'clear'], [CsrfMiddleware::class]);

// Checkout & Razorpay TEST mode payment routes (authenticated + CSRF)
$authOnly = [AuthMiddleware::class];
$authPost = [AuthMiddleware::class, CsrfMiddleware::class];

$router->get('/checkout', [CheckoutController::class, 'index'], $authOnly);
$router->post('/api/checkout/orders', [CheckoutController::class, 'placeOrder'], $authPost);
$router->post('/api/payments/orders/{orderNumber}/razorpay', [PaymentController::class, 'createRazorpayOrder'], $authPost);
$router->post('/api/payments/verify', [PaymentController::class, 'verify'], $authPost);
$router->post('/api/payments/failed', [PaymentController::class, 'markFailed'], $authPost);
$router->get('/orders/{orderNumber}', [CheckoutController::class, 'showOrder'], $authOnly);

// Razorpay webhook endpoint (authenticated via HMAC-SHA256 webhook signature, NOT CSRF)
$router->post('/api/webhooks/razorpay', [PaymentController::class, 'webhook']);

// Authentication routes
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register'], [CsrfMiddleware::class]);

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class]);

$router->post('/logout', [AuthController::class, 'logout'], [CsrfMiddleware::class]);

// Protected admin routes (guests -> /login, customers -> 403, admins -> 200)
$adminAuth = [AuthMiddleware::class, AdminMiddleware::class];
$adminPost = [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class];

$router->get('/admin', [AdminController::class, 'index'], $adminAuth);

$router->get('/admin/products', [AdminProductController::class, 'index'], $adminAuth);
$router->get('/admin/products/create', [AdminProductController::class, 'create'], $adminAuth);
$router->post('/admin/products', [AdminProductController::class, 'store'], $adminPost);
$router->get('/admin/products/{id}/edit', [AdminProductController::class, 'edit'], $adminAuth);
$router->post('/admin/products/{id}/update', [AdminProductController::class, 'update'], $adminPost);
$router->post('/admin/products/{id}/delete', [AdminProductController::class, 'delete'], $adminPost);
