<?php

namespace Tests\Feature;

use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\DenganAdmin;
use Tests\TestCase;

class KelolaProdukTest extends TestCase
{
    use DenganAdmin, RefreshDatabase;

    private function produk(): Produk
    {
        return Produk::create(['sku' => 'HJB-001', 'nama' => 'Pashmina', 'variasi' => 'Black', 'harga' => 60000, 'stok' => 10]);
    }

    public function test_admin_mengedit_identitas_produk_tanpa_mengubah_stok(): void
    {
        $this->produk();

        $this->patchJson('/api/v1/produk/HJB-001', ['nama' => 'Pashmina Two Color', 'variasi' => 'Black, 200 x 75 cm', 'harga' => 165000])
            ->assertOk()->assertJsonPath('data.variasi', 'Black, 200 x 75 cm');

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'nama' => 'Pashmina Two Color', 'harga' => 165000, 'stok' => 10, 'aktif' => true]);
        $this->assertDatabaseCount('outbox', 0);
    }

    public function test_edit_menolak_sku_stok_status_dan_harga_negatif(): void
    {
        $this->produk();

        $this->patchJson('/api/v1/produk/HJB-001', ['nama' => '', 'variasi' => str_repeat('x', 256), 'harga' => -1, 'sku' => 'HJB-002', 'stok' => 999, 'aktif' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['nama', 'variasi', 'harga', 'sku', 'stok', 'aktif']);

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'nama' => 'Pashmina', 'harga' => 60000, 'stok' => 10, 'aktif' => true]);
    }

    public function test_edit_bisa_mengosongkan_variasi_dan_tidak_menerima_atribut_internal(): void
    {
        $this->produk();

        $this->patchJson('/api/v1/produk/HJB-001', ['nama' => 'Pashmina', 'variasi' => null, 'harga' => 0, 'stok_terverifikasi' => false])
            ->assertOk()->assertJsonPath('data.variasi', null);

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'variasi' => null, 'harga' => 0, 'stok_terverifikasi' => true]);
    }

    public function test_edit_dan_nonaktifkan_menolak_tanpa_token(): void
    {
        $this->produk();
        $this->withToken('tidak-valid');

        $this->patchJson('/api/v1/produk/HJB-001', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/produk/HJB-001')->assertUnauthorized();

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'aktif' => true]);
    }

    public function test_kasir_ditolak_mengedit_dan_menonaktifkan(): void
    {
        $this->produk();
        $this->pakaiRole('kasir');

        $this->patchJson('/api/v1/produk/HJB-001', ['nama' => 'Diubah', 'harga' => 1])->assertForbidden();
        $this->deleteJson('/api/v1/produk/HJB-001')->assertForbidden();

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'nama' => 'Pashmina', 'aktif' => true]);
    }

    public function test_nonaktifkan_menyimpan_riwayat_dan_mencegah_penjualan_baru(): void
    {
        $this->produk();
        $this->pakaiRole('kasir');
        $payload = ['operation_id' => (string) Str::uuid(), 'items' => [['sku' => 'HJB-001', 'jumlah' => 1]]];
        $this->postJson('/api/v1/checkout', $payload)->assertOk()->assertJsonPath('data.total', 60000);
        $kasirAuthorization = $this->defaultHeaders['Authorization'];
        $this->pakaiRole('admin');

        $this->deleteJson('/api/v1/produk/HJB-001')->assertNoContent();
        $this->deleteJson('/api/v1/produk/HJB-001')->assertNoContent();

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-001', 'aktif' => false, 'stok' => 9]);
        $this->assertDatabaseCount('checkout', 1);
        $this->assertDatabaseCount('operasi_stok', 1);
        $this->assertDatabaseCount('outbox', 1);
        $this->getJson('/api/v1/produk')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/produk/HJB-001')->assertNotFound();
        $this->patchJson('/api/v1/produk/HJB-001', ['nama' => 'Baru', 'harga' => 1])->assertNotFound();
        $this->withHeader('Authorization', $kasirAuthorization);
        $this->postJson('/api/v1/checkout', $payload)->assertOk()->assertJsonPath('data.total', 60000);
        $payload['operation_id'] = (string) Str::uuid();
        $this->postJson('/api/v1/checkout', $payload)->assertNotFound();
        $this->assertDatabaseCount('checkout', 1);
        $this->assertDatabaseCount('outbox', 1);
    }

    public function test_produk_tidak_ada_menghasilkan_404(): void
    {
        $this->patchJson('/api/v1/produk/XXX-999', ['nama' => 'Produk', 'harga' => 100])->assertNotFound();
        $this->deleteJson('/api/v1/produk/XXX-999')->assertNotFound();
    }
}
