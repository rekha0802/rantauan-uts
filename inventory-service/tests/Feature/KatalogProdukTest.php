<?php

namespace Tests\Feature;

use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Concerns\DenganAdmin;
use Tests\TestCase;

class KatalogProdukTest extends TestCase
{
    use DenganAdmin;
    use RefreshDatabase;

    private function sourcePath(): string
    {
        $path = storage_path('framework/testing/katalog-uji.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'source_file' => 'katalog-uji.xlsx',
            'source_sha256' => str_repeat('a', 64),
            'products' => [[
                'source_key' => str_repeat('b', 64),
                'nama' => 'Heer Square Mirracle Voile',
                'variasi' => 'Oat beige, 140cm x 140cm',
                'harga' => 105000,
            ]],
        ]));

        return $path;
    }

    public function test_impor_menggunakan_nama_variasi_harga_tanpa_mengarang_stok(): void
    {
        $path = $this->sourcePath();
        $this->artisan('katalog:impor', ['path' => $path])->assertSuccessful();
        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-001', 'nama' => 'Heer Square Mirracle Voile',
            'variasi' => 'Oat beige, 140cm x 140cm', 'harga' => 105000,
            'stok' => 0, 'stok_terverifikasi' => false, 'aktif' => true,
        ]);
        $this->getJson('/api/v1/produk')->assertOk()->assertJsonPath('data.0.variasi', 'Oat beige, 140cm x 140cm')
            ->assertJsonPath('data.0.stok_terverifikasi', false);
        File::delete($path);
    }

    public function test_impor_ulang_tidak_menduplikasi_atau_menimpa_stok_admin(): void
    {
        $path = $this->sourcePath();
        $this->artisan('katalog:impor', ['path' => $path])->assertSuccessful();
        Produk::where('sku', 'RAN-001')->update(['stok' => 12, 'stok_terverifikasi' => true]);
        $this->artisan('katalog:impor', ['path' => $path])->assertSuccessful();
        $this->assertDatabaseCount('produk', 1);
        $this->assertDatabaseHas('produk', ['sku' => 'RAN-001', 'stok' => 12, 'stok_terverifikasi' => true]);
        File::delete($path);
    }

    public function test_produk_latihan_diarsipkan_tanpa_menghapus_data_dan_tidak_bisa_dijual(): void
    {
        $this->pakaiRole('kasir');

        Produk::create(['sku' => 'DMO-001', 'nama' => 'Produk Simulasi Demo', 'harga' => 45000, 'stok' => 16]);
        $path = $this->sourcePath();
        $this->artisan('katalog:impor', ['path' => $path])->assertSuccessful();
        $this->assertDatabaseHas('produk', ['sku' => 'DMO-001', 'aktif' => false, 'stok' => 16]);
        $this->getJson('/api/v1/produk')->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'RAN-001');
        $this->getJson('/api/v1/produk/DMO-001')->assertNotFound();
        $this->postJson('/api/v1/produk/DMO-001/penyesuaian-stok', [
            'operation_id' => '11111111-1111-4111-8111-111111111111',
            'perubahan' => -1, 'alasan' => 'penjualan',
        ])->assertNotFound();
        File::delete($path);
    }

    public function test_penjualan_ditolak_sampai_admin_mengisi_stok(): void
    {
        $this->pakaiRole('kasir');

        $path = $this->sourcePath();
        $this->artisan('katalog:impor', ['path' => $path])->assertSuccessful();
        $this->postJson('/api/v1/produk/RAN-001/penyesuaian-stok', [
            'operation_id' => '11111111-1111-4111-8111-111111111111',
            'perubahan' => -1, 'alasan' => 'penjualan',
        ])->assertStatus(409)->assertJsonPath('detail', 'Stok produk belum diisi. Minta admin mengisi stok sebelum melakukan penjualan.');
        $this->assertDatabaseCount('outbox', 0);
        $this->pakaiRole('admin');
        $this->postJson('/api/v1/produk/RAN-001/penyesuaian-stok', [
            'operation_id' => '22222222-2222-4222-8222-222222222222',
            'perubahan' => 5, 'alasan' => 'restok',
        ])->assertOk()->assertJsonPath('data.stok', 5)->assertJsonPath('data.stok_terverifikasi', true);
        $this->pakaiRole('kasir');
        $this->postJson('/api/v1/produk/RAN-001/penyesuaian-stok', [
            'operation_id' => '33333333-3333-4333-8333-333333333333',
            'perubahan' => -1, 'alasan' => 'penjualan',
        ])->assertOk()->assertJsonPath('data.stok', 4);
        File::delete($path);
    }

    public function test_katalog_rusak_ditolak_sebelum_mengubah_produk(): void
    {
        $path = $this->sourcePath();
        $data = json_decode(File::get($path), true);
        $data['products'][0]['harga'] = -1;
        File::put($path, json_encode($data));
        $this->artisan('katalog:impor', ['path' => $path])->assertFailed();
        $this->assertDatabaseCount('produk', 0);
        File::delete($path);
    }
}
