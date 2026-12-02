<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\Blokbay\Blokbay;
use Paymenter\Extensions\Gateways\Blokbay\BlokbayConnectController;

Route::post('/extensions/gateways/blokbay/webhook', [Blokbay::class, 'webhook'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('extensions.gateways.blokbay.webhook');

Route::get('/extensions/gateways/blokbay/return/{invoice}', [Blokbay::class, 'returned'])
    ->middleware(['web'])
    ->where('invoice', '[0-9]+')
    ->name('extensions.gateways.blokbay.return');

// One-click connection (administrators only; the actions check the permission and the CSRF token themselves).
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/extensions/gateways/blokbay/connect/start', [BlokbayConnectController::class, 'start'])
        ->name('extensions.gateways.blokbay.connect.start');
    Route::get('/extensions/gateways/blokbay/connect/return', [BlokbayConnectController::class, 'returned'])
        ->name('extensions.gateways.blokbay.connect.return');
    Route::post('/extensions/gateways/blokbay/connect/express', [BlokbayConnectController::class, 'express'])
        ->name('extensions.gateways.blokbay.connect.express');
});
