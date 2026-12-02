<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\Blokbay\Blokbay;

Route::post('/extensions/gateways/blokbay/webhook', [Blokbay::class, 'webhook'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('extensions.gateways.blokbay.webhook');

Route::get('/extensions/gateways/blokbay/return/{invoice}', [Blokbay::class, 'returned'])
    ->middleware(['web'])
    ->where('invoice', '[0-9]+')
    ->name('extensions.gateways.blokbay.return');
