<?php

declare(strict_types=1);

use App\Controllers\VpsController;

/** @var \App\Core\Router $router */

$router->post('/api/vps/sync', [VpsController::class, 'sync']);
$router->get('/api/vps/status', [VpsController::class, 'status']);
