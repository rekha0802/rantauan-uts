<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Produk extends Model
{
    protected $table = 'produk';

    protected $fillable = [
        'sku',
        'nama',
        'harga',
        'stok',
        'variasi',
        'source_key',
        'sumber_katalog',
        'aktif',
        'stok_terverifikasi',
        'stok_simulasi',
    ];

    protected $attributes = [
        'aktif' => true,
        'stok_terverifikasi' => true,
        'stok_simulasi' => false,
    ];

    protected $casts = [
        'harga' => 'integer',
        'stok' => 'integer',
        'aktif' => 'boolean',
        'stok_terverifikasi' => 'boolean',
        'stok_simulasi' => 'boolean',
    ];
}
