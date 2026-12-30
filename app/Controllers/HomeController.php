<?php

declare(strict_types=1);

namespace TrailCart\Controllers;

use TrailCart\Core\Controller;

class HomeController extends Controller
{
    public function index(): void
    {
        $this->html(
            '<!DOCTYPE html>'
            . '<html lang="en">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>TrailCart</title>'
            . '</head>'
            . '<body>'
            . '<h1>Welcome to TrailCart</h1>'
            . '</body>'
            . '</html>'
        );
    }
}
