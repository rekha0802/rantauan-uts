<?php

use App\Http\Controllers\Api\V1\BukuTransaksiController;
use App\Http\Middleware\AdminReporting;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(AdminReporting::class)->group(function () {
    Route::get('/transaksi', [BukuTransaksiController::class, 'index']);
    Route::get('/transaksi/{operationId}', [BukuTransaksiController::class, 'show'])->whereUuid('operationId');
});
