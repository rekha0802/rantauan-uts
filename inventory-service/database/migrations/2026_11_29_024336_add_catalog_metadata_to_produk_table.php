<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->string('nama', 255)->change();
            $table->string('variasi', 255)->nullable();
            $table->char('source_key', 64)->nullable()->unique();
            $table->string('sumber_katalog', 255)->nullable();
            $table->boolean('aktif')->default(true);
            $table->boolean('stok_terverifikasi')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->dropUnique(['source_key']);
            $table->dropColumn(['variasi', 'source_key', 'sumber_katalog', 'aktif', 'stok_terverifikasi']);
        });
    }
};
