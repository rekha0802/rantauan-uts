<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\User;
use App\Services\TokenPengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth_jwt.secret' => str_repeat('kunci-uji-', 8)]);

        Produk::create([
            'sku' => 'RAN-057',
            'nama' => 'Heer Pashmina Mirracle Voal',
            'harga' => 60000,
            'stok' => 10,
        ]);

        Produk::create([
            'sku' => 'RAN-095',
            'nama' => 'Hawa Pashmina Ceruty Ultrafine',
            'harga' => 55000,
            'stok' => 10,
        ]);
    }

    private function masuk(string $role = 'kasir'): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->withToken(
            app(TokenPengguna::class)->terbitkan($user)
        );
    }

    private function payload(): array
    {
        return [
            'operation_id' => '11111111-1111-4111-8111-111111111111',
            'items' => [
                ['sku' => 'RAN-057', 'jumlah' => 2],
                ['sku' => 'RAN-095', 'jumlah' => 1],
            ],
        ];
    }

    public function test_checkout_beberapa_produk_berhasil(): void
    {
        $this->masuk();

        $this->postJson('/api/v1/checkout', $this->payload())
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.jumlah_item', 3)
            ->assertJsonPath('data.total', 175000);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-057',
            'stok' => 8,
        ]);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-095',
            'stok' => 9,
        ]);

        $this->assertDatabaseCount('checkout', 1);
        $this->assertDatabaseCount('outbox', 2);
        $this->assertDatabaseCount('operasi_stok', 2);
    }

    public function test_checkout_diulang_tidak_memotong_stok_lagi(): void
    {
        $this->masuk();

        $payload = $this->payload();

        $pertama = $this->postJson('/api/v1/checkout', $payload)
            ->assertOk()
            ->json();

        $payload['items'] = array_reverse($payload['items']);

        $this->postJson('/api/v1/checkout', $payload)
            ->assertOk()
            ->assertExactJson($pertama);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-057',
            'stok' => 8,
        ]);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-095',
            'stok' => 9,
        ]);

        $this->assertDatabaseCount('checkout', 1);
        $this->assertDatabaseCount('outbox', 2);
    }

    public function test_satu_produk_kurang_membatalkan_seluruh_checkout(): void
    {
        $this->masuk();

        $payload = $this->payload();
        $payload['items'][1]['jumlah'] = 11;

        $this->postJson('/api/v1/checkout', $payload)
            ->assertStatus(409);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-057',
            'stok' => 10,
        ]);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-095',
            'stok' => 10,
        ]);

        $this->assertDatabaseCount('checkout', 0);
        $this->assertDatabaseCount('outbox', 0);
        $this->assertDatabaseCount('operasi_stok', 0);
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->postJson('/api/v1/checkout', $this->payload())
            ->assertUnauthorized();

        $this->assertDatabaseCount('checkout', 0);
    }

    public function test_role_tanpa_izin_ditolak(): void
    {
        $this->masuk('tamu');

        $this->postJson('/api/v1/checkout', $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('checkout', 0);
    }

    public function test_nomor_checkout_sama_dengan_isi_berbeda_ditolak(): void
    {
        $this->masuk();

        $payload = $this->payload();

        $this->postJson('/api/v1/checkout', $payload)->assertOk();

        $payload['items'][0]['jumlah'] = 3;

        $this->postJson('/api/v1/checkout', $payload)
            ->assertStatus(409);

        $this->assertDatabaseCount('checkout', 1);
        $this->assertDatabaseCount('outbox', 2);

        $this->assertDatabaseHas('produk', [
            'sku' => 'RAN-057',
            'stok' => 8,
        ]);
    }
}
