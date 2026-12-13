<?php

namespace Tests\Feature;

use App\Models\Produk;
use Database\Seeders\KatalogDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DenganAdmin;
use Tests\TestCase;

class KatalogDemoTest extends TestCase
{
    use DenganAdmin;
    use RefreshDatabase;

    public function test_demo_mengaktifkan_tepat_sepuluh_produk_dari_sheet_dan_menandai_stok(): void
    {
        Produk::create(['sku' => 'DMO-001', 'nama' => 'Produk Simulasi Demo', 'harga' => 45000, 'stok' => 16]);
        Produk::create(['sku' => 'RAN-999', 'nama' => 'Produk sumber lain', 'source_key' => str_repeat('f', 64), 'harga' => 10000, 'stok' => 4]);
        $this->seed(KatalogDemoSeeder::class);
        $this->assertSame(10, Produk::where('aktif', true)->count());
        $this->assertSame(10, Produk::where('aktif', true)->distinct()->count('nama'));
        $this->assertSame(10, Produk::where('aktif', true)->where('stok_simulasi', true)->where('stok', 10)->count());
        $this->assertDatabaseHas('produk', ['sku' => 'DMO-001', 'aktif' => false, 'stok' => 16]);
        $this->assertDatabaseHas('produk', ['sku' => 'RAN-999', 'aktif' => false, 'stok' => 4]);
        $this->getJson('/api/v1/produk')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.stok_simulasi', true);
        $this->assertDatabaseCount('outbox', 0);
    }

    public function test_seed_ulang_tidak_menggandakan_produk_atau_mereset_stok_yang_sudah_berubah(): void
    {
        $this->seed(KatalogDemoSeeder::class);
        $produk = Produk::where('aktif', true)->firstOrFail();
        $produk->stok = 7;
        $produk->save();
        $this->seed(KatalogDemoSeeder::class);
        $this->assertSame(7, $produk->fresh()->stok);
        $this->assertSame(10, Produk::where('aktif', true)->count());
        $this->assertDatabaseCount('produk', 10);
    }
}
