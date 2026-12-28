<?php

declare(strict_types=1);

use App\Controllers\SocialController;
use App\Controllers\SocialVideoController;

/** @var \App\Core\Router $router */

// Admin AI Workspace endpoints (Dept 2 · Manual FB Image Auto-Poster — No AI)
$router->get('/api/social/overview', [SocialController::class, 'overview']);
$router->post('/api/social/settings', [SocialController::class, 'saveSettings']);
$router->post('/api/social/verify-fb', [SocialController::class, 'verifyFacebook']);
$router->post('/api/social/create', [SocialController::class, 'createScheduledPost']);
$router->post('/api/social/sync-to-fb', [SocialController::class, 'syncToFacebook']);
$router->post('/api/social/post-update', [SocialController::class, 'updatePost']);
$router->post('/api/social/post-delete', [SocialController::class, 'deletePost']);

// Dept 2 · Separate Facebook Native Video Manager (Resumable Chunked Upload <= 100 MB)
$router->get('/api/social/video/overview', [SocialVideoController::class, 'overview']);
$router->post('/api/social/video/settings', [SocialVideoController::class, 'saveSettings']);
$router->post('/api/social/video/init', [SocialVideoController::class, 'initUpload']);
$router->post('/api/social/video/chunk', [SocialVideoController::class, 'uploadChunk']);
$router->post('/api/social/video/finish', [SocialVideoController::class, 'finishUpload']);
$router->post('/api/social/video/update', [SocialVideoController::class, 'updateVideo']);
$router->post('/api/social/video/delete', [SocialVideoController::class, 'deleteVideo']);

// PonnoStack VPS Agent polling & result endpoints
$router->get('/api/social/agent-poll', [SocialController::class, 'agentPoll']);
$router->post('/api/social/publish-result', [SocialController::class, 'publishResult']);
