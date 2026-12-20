<?php

declare(strict_types=1);

use App\Controllers\LeadController;

/** @var \App\Core\Router $router */

$router->post('/api/leads/hunt-request', [LeadController::class, 'huntRequest']);
$router->get('/api/leads/hunt-status', [LeadController::class, 'huntStatus']);
$router->post('/api/leads/hunt-progress', [LeadController::class, 'huntProgress']);
$router->post('/api/leads/stage', [LeadController::class, 'stage']);
$router->get('/api/leads/staged', [LeadController::class, 'stagedList']);
$router->post('/api/leads/import', [LeadController::class, 'importStaged']);
$router->get('/api/leads/keywords/shuffle', [LeadController::class, 'shuffleKeywords']);
$router->get('/api/leads/keywords', [LeadController::class, 'listKeywords']);
$router->post('/api/leads/keywords/import', [LeadController::class, 'importKeywords']);
$router->post('/api/leads/keywords/delete', [LeadController::class, 'deleteKeyword']);
$router->post('/api/leads/keywords/research', [LeadController::class, 'researchKeywords']);
$router->get('/api/leads', [LeadController::class, 'listLeads']);
$router->post('/api/leads/add', [LeadController::class, 'addManual']);
$router->post('/api/leads/status', [LeadController::class, 'updateStatus']);
$router->post('/api/leads/delete', [LeadController::class, 'deleteLead']);
$router->get('/api/leads/known-urls', [LeadController::class, 'knownUrls']);
$router->post('/api/leads/reset', [LeadController::class, 'resetAll']);
$router->get('/api/leads/analytics', [LeadController::class, 'analytics']);
