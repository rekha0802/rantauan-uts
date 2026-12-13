<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\User;
use App\Services\TokenPengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OtorisasiProdukTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_jwt.secret' => str_repeat('kunci-uji-', 8)]);
        Produk::create(['sku' => 'HJB-001', 'nama' => 'Hijab Demo', 'harga' => 45000, 'stok' => 10]);
    }

    private function sebagai(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->withToken(app(TokenPengguna::class)->terbitkan($user));
    }

    private function jual(array $timpa = [])
    {
        return $this->postJson('/api/v1/produk/HJB-001/penyesuaian-stok', array_replace([
            'operation_id' => '11111111-1111-4111-8111-111111111111',
            'perubahan' => -2,
            'alasan' => 'penjualan',
        ], $timpa));
    }

    public function test_semua_operasi_produk_menolak_tanpa_token(): void
    {
        $this->getJson('/api/v1/produk')->assertUnauthorized();
        $this->getJson('/api/v1/produk/XXX-999')->assertUnauthorized();
        $this->postJson('/api/v1/produk', [])->assertUnauthorized();
        $this->jual()->assertUnauthorized();
        $this->assertSame(10, Produk::first()->stok);
    }

    public function test_kasir_boleh_membaca_dan_penjualan_dikirim_ke_outbox_sekali(): void
    {
        $this->sebagai('kasir');
        $this->getJson('/api/v1/produk')->assertOk()->assertJsonPath('data.0.sku', 'HJB-001');
        $this->jual()->assertOk()->assertJsonPath('data.stok', 8);
        $this->jual()->assertOk()->assertJsonPath('data.stok', 8);
        $this->assertSame(8, Produk::first()->stok);
        $this->assertDatabaseCount('outbox', 1);
        $this->assertDatabaseCount('operasi_stok', 1);
    }

    public function test_kasir_tidak_boleh_menambah_produk(): void
    {
        $this->sebagai('kasir');
        $this->postJson('/api/v1/produk', ['sku' => 'HJB-002', 'nama' => 'Baru', 'harga' => 40000])
            ->assertForbidden()->assertJsonPath('status', 403);
        $this->assertDatabaseCount('produk', 1);
    }

    public function test_kasir_tidak_boleh_restok_atau_koreksi(): void
    {
        $this->sebagai('kasir');
        $this->jual(['alasan' => 'restok', 'perubahan' => 3])->assertForbidden();
        $this->jual(['alasan' => 'koreksi'])->assertForbidden();
        $this->assertSame(10, Produk::first()->stok);
        $this->assertDatabaseCount('outbox', 0);
    }

    public function test_admin_boleh_menambah_produk_dan_restok(): void
    {
        $this->sebagai('admin');
        $this->postJson('/api/v1/produk', ['sku' => 'HJB-002', 'nama' => 'Baru', 'harga' => 40000])
            ->assertCreated();
        $this->jual(['alasan' => 'restok', 'perubahan' => 3])->assertOk()->assertJsonPath('data.stok', 13);
    }

    public function test_role_tidak_dikenal_ditolak(): void
    {
        $this->sebagai('tamu');
        $this->getJson('/api/v1/produk')->assertForbidden();
        $this->jual()->assertForbidden();
    }

    public function test_stok_kurang_menampilkan_konflik_tanpa_mencatat_penjualan(): void
    {
        $this->sebagai('kasir');
        $this->jual(['perubahan' => -11])->assertStatus(409)
            ->assertJsonPath('detail', 'Stok tidak cukup untuk perubahan yang diminta.');
        $this->assertSame(10, Produk::first()->stok);
        $this->assertDatabaseCount('outbox', 0);
    }

    public function test_admin_ditolak_melakukan_penjualan_dan_checkout(): void
    {
        $this->sebagai('admin');

        $this->jual()->assertForbidden();

        $this->postJson('/api/v1/checkout', [
            'operation_id' => '11111111-1111-4111-8111-111111111111',
            'items' => [
                ['sku' => 'HJB-001', 'jumlah' => 1],
            ],
        ])->assertForbidden();

        $this->assertSame(10, Produk::first()->stok);
        $this->assertDatabaseCount('outbox', 0);
        $this->assertDatabaseCount('checkout', 0);
    }
}
