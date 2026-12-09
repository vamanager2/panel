<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Node\PairingController;

// Public endpoints for nodes that are not paired yet (/api/node).
Route::get('/hello', [PairingController::class, 'hello'])->middleware('throttle:60,1');
Route::post('/pairing', [PairingController::class, 'store'])->middleware('throttle:node.pairing');
Route::get('/pairing/{uuid}', [PairingController::class, 'show'])
    ->where('uuid', '[0-9a-f-]{36}')
    ->middleware('throttle:120,1');
Route::post('/unpair', [PairingController::class, 'unpair'])->middleware('throttle:10,1');
