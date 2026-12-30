<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Models\User;
use TrailCart\Repositories\CartRepository;
use TrailCart\Services\AuthService;
use TrailCart\Services\CartService;

class AuthController extends Controller
{
    private ?AuthService $authService = null;

    public function showRegister(): void
    {
        if (auth_check()) {
            $this->redirect(is_admin() ? '/admin' : '/');
            return;
        }

        $this->view('auth/register', [
            'title' => 'Create Account — TrailCart',
            'robotsMeta' => 'noindex, nofollow',
            'pageScripts' => ['/assets/js/auth.js'],
            'errors' => [],
            'old' => ['name' => '', 'email' => ''],
        ]);
    }

    public function register(): void
    {
        $name = (string) ($_POST['name'] ?? '');
        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

        $result = $this->authService()->register(
            $name,
            $email,
            $password,
            $passwordConfirmation
        );

        if (!$result['ok']) {
            $this->view('auth/register', [
                'title' => 'Create Account — TrailCart',
                'robotsMeta' => 'noindex, nofollow',
                'pageScripts' => ['/assets/js/auth.js'],
                'errors' => $result['errors'] ?? ['general' => 'Unable to register account.'],
                'old' => [
                    'name' => trim($name),
                    'email' => trim($email),
                ],
            ], 422);
            return;
        }

        Session::flash('success', 'Your account has been created. Please sign in.');
        $this->redirect('/login');
    }

    public function showLogin(): void
    {
        if (auth_check()) {
            $this->redirect(is_admin() ? '/admin' : '/');
            return;
        }

        $this->view('auth/login', [
            'title' => 'Sign In — TrailCart',
            'robotsMeta' => 'noindex, nofollow',
            'pageScripts' => ['/assets/js/auth.js'],
            'error' => null,
            'old' => ['email' => ''],
        ]);
    }

    public function login(): void
    {
        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $result = $this->authService()->attemptLogin($email, $password, $ipAddress);

        if (!$result['ok']) {
            $this->view('auth/login', [
                'title' => 'Sign In — TrailCart',
                'robotsMeta' => 'noindex, nofollow',
                'pageScripts' => ['/assets/js/auth.js'],
                'error' => $result['error'] ?? 'Invalid email or password.',
                'old' => ['email' => trim($email)],
            ], (int) ($result['status'] ?? 401));
            return;
        }

        $user = auth_user();
        if ($user !== null) {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $cartService = new CartService(new CartRepository($pdo));
            $cartService->mergeGuestCartIntoUser($user['id']);
        }

        Session::flash('success', 'Signed in successfully.');
        $intended = Session::get('intended_url');
        Session::remove('intended_url');

        if (
            is_string($intended)
            && str_starts_with($intended, '/')
            && !str_starts_with($intended, '//')
            && $intended !== '/login'
            && $intended !== '/register'
        ) {
            $this->redirect($intended);
            return;
        }

        $target = ($result['role'] ?? User::ROLE_CUSTOMER) === User::ROLE_ADMIN ? '/admin' : '/';
        $this->redirect($target);
    }

    public function logout(): void
    {
        $this->authService()->logout();
        $this->redirect('/');
    }

    private function authService(): AuthService
    {
        if ($this->authService === null) {
            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $this->authService = new AuthService($pdo);
        }

        return $this->authService;
    }
}
