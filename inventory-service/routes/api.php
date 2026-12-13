<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\ProdukController;
use App\Http\Controllers\Api\V1\StokController;
use App\Http\Middleware\RolePengguna;
use App\Http\Middleware\TokenPenggunaMiddleware;
use Illuminate\Support\Facades\Route;

Route::post('/v1/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::middleware(TokenPenggunaMiddleware::class)->prefix('v1')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::middleware(RolePengguna::class.':admin,kasir')->group(function () {
        Route::get('/produk', [ProdukController::class, 'index']);
        Route::get('/produk/{produk:sku}', [ProdukController::class, 'show']);
        Route::post('/produk/{produk:sku}/penyesuaian-stok', StokController::class)
            ->name('api.stok.sesuaikan');
    });

    Route::patch('/produk/{produk:sku}', [ProdukController::class, 'update'])
        ->middleware(RolePengguna::class.':admin');

    Route::delete('/produk/{produk:sku}', [ProdukController::class, 'destroy'])
        ->middleware(RolePengguna::class.':admin');

    Route::post('/produk', [ProdukController::class, 'store'])
        ->middleware(RolePengguna::class.':admin');
});

Route::post('/v1/checkout', CheckoutController::class)
    ->middleware([
        TokenPenggunaMiddleware::class,
        RolePengguna::class.':kasir',
    ]);
