<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;

class AdminController extends Controller
{
    public function index(): void
    {
        $this->view('admin/dashboard', [
            'title' => 'Admin Dashboard — TrailCart',
            'user' => auth_user(),
        ]);
    }
}
