<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout', function (Blueprint $table) {
            $table->string('channel', 16)->nullable()->index();
            $table->string('channel_reference', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('checkout', function (Blueprint $table) {
            $table->dropColumn(['channel', 'channel_reference']);
        });
    }
};
