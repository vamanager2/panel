<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Gateway\GatewayController;

// Internal endpoints for vamanager2-gateway (/api/internal/gateway).
Route::get('/nodes/{uuid}', [GatewayController::class, 'key'])->where('uuid', '[0-9a-fA-F-]{36}');
Route::post('/events', [GatewayController::class, 'event']);
Route::post('/heartbeat', [GatewayController::class, 'heartbeat']);
