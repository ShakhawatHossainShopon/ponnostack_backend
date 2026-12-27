<?php

declare(strict_types=1);

use App\Controllers\SocialController;

/** @var \App\Core\Router $router */

// Admin AI Workspace endpoints (Dept 2 · Manual FB Auto-Poster & Scheduler — No AI)
$router->get('/api/social/overview', [SocialController::class, 'overview']);
$router->post('/api/social/settings', [SocialController::class, 'saveSettings']);
$router->post('/api/social/verify-fb', [SocialController::class, 'verifyFacebook']);
$router->post('/api/social/create', [SocialController::class, 'createScheduledPost']);
$router->post('/api/social/sync-to-fb', [SocialController::class, 'syncToFacebook']);
$router->post('/api/social/post-update', [SocialController::class, 'updatePost']);
$router->post('/api/social/post-delete', [SocialController::class, 'deletePost']);

// PonnoStack VPS Agent polling & result endpoints
$router->get('/api/social/agent-poll', [SocialController::class, 'agentPoll']);
$router->post('/api/social/publish-result', [SocialController::class, 'publishResult']);
