<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jurnal_penjualan', function (Blueprint $table) {
            $table->string('channel', 16)->nullable()->index();
            $table->string('channel_reference', 64)->nullable();
            $table->uuid('checkout_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('jurnal_penjualan', function (Blueprint $table) {
            $table->dropColumn(['channel', 'channel_reference', 'checkout_id']);
        });
    }
};
