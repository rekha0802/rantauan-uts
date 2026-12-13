<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'login');
Route::view('/login', 'login')->name('login');

Route::view('/kasir', 'kasir')->name('kasir');

Route::view('/buku-transaksi', 'buku-transaksi')->name('buku-transaksi');
