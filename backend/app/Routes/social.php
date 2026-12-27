<?php

declare(strict_types=1);

use App\Controllers\SocialController;

/** @var \App\Core\Router $router */

// Admin AI Workspace endpoints (Dept 2 · Social Media / FB Auto-Poster)
$router->get('/api/social/overview', [SocialController::class, 'overview']);
$router->post('/api/social/settings', [SocialController::class, 'saveSettings']);
$router->post('/api/social/generate', [SocialController::class, 'generateDraft']);
$router->post('/api/social/upload-image', [SocialController::class, 'uploadImage']);
$router->post('/api/social/schedule', [SocialController::class, 'schedulePost']);
$router->post('/api/social/post-update', [SocialController::class, 'updatePost']);
$router->post('/api/social/post-delete', [SocialController::class, 'deletePost']);

// PonnoStack VPS Agent polling & result endpoints
$router->get('/api/social/agent-poll', [SocialController::class, 'agentPoll']);
$router->post('/api/social/generation-result', [SocialController::class, 'generationResult']);
$router->post('/api/social/publish-result', [SocialController::class, 'publishResult']);
