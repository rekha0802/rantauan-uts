<?php

namespace Tests\Feature;

use App\Models\Outbox;
use App\Models\Produk;
use App\Models\User;
use App\Services\TokenPengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChannelCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function prepare(): User
    {
        config(['auth_jwt.secret' => str_repeat('secret-uji-', 8)]);
        $user = User::factory()->create(['role' => 'kasir']);
        $this->withToken(app(TokenPengguna::class)->terbitkan($user));
        Produk::create(['sku' => 'HJB-013', 'nama' => 'Pashmina', 'harga' => 145000, 'stok' => 10]);

        return $user;
    }

    private function payload(): array
    {
        return ['operation_id' => '11111111-1111-4111-8111-111111111111',
            'channel' => 'shopee', 'channel_reference' => 'SHP-TEST-001',
            'items' => [['sku' => 'HJB-013', 'jumlah' => 2]]];
    }

    public function test_channel_dibawa_ke_snapshot_dan_event_tanpa_memisah_stok(): void
    {
        $this->prepare();

        $this->postJson('/api/v1/checkout', $this->payload())->assertOk()
            ->assertJsonPath('data.channel', 'shopee')->assertJsonPath('data.channel_reference', 'SHP-TEST-001');

        $this->assertDatabaseHas('checkout', ['channel' => 'shopee', 'channel_reference' => 'SHP-TEST-001']);
        $this->assertDatabaseHas('produk', ['sku' => 'HJB-013', 'stok' => 8]);
        $payload = Outbox::firstOrFail()->payload;
        $this->assertSame('shopee', $payload['channel']);
        $this->assertSame('SHP-TEST-001', $payload['channel_reference']);
        $this->assertSame($this->payload()['operation_id'], $payload['checkout_id']);
    }

    public function test_checkout_tanpa_channel_ditandai_pos(): void
    {
        $this->prepare();
        $payload = $this->payload();
        unset($payload['channel'], $payload['channel_reference']);

        $this->postJson('/api/v1/checkout', $payload)->assertOk()->assertJsonPath('data.channel', 'web');

        $this->assertSame('web', Outbox::firstOrFail()->payload['channel']);
    }

    public function test_id_sama_tidak_boleh_diulang_dengan_channel_berbeda(): void
    {
        $this->prepare();
        $this->postJson('/api/v1/checkout', $this->payload())->assertOk();
        $payload = $this->payload();
        $payload['channel'] = 'tiktok';

        $this->postJson('/api/v1/checkout', $payload)->assertConflict();

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-013', 'stok' => 8]);
        $this->assertDatabaseCount('outbox', 1);
    }

    public function test_channel_asing_dan_nomor_sumber_kosong_ditolak_sebelum_ubah_stok(): void
    {
        $this->prepare();
        $payload = $this->payload();
        $payload['channel'] = 'asing';
        $this->postJson('/api/v1/checkout', $payload)->assertUnprocessable()->assertJsonValidationErrors('channel');
        $payload = $this->payload();
        unset($payload['channel_reference']);

        $this->postJson('/api/v1/checkout', $payload)->assertUnprocessable()->assertJsonValidationErrors('channel_reference');

        $this->assertDatabaseHas('produk', ['sku' => 'HJB-013', 'stok' => 10]);
        $this->assertDatabaseCount('outbox', 0);
    }

    public function test_checkout_lama_tetap_bisa_diulang_tanpa_event_baru(): void
    {
        $user = $this->prepare();
        $payload = $this->payload();
        unset($payload['channel'], $payload['channel_reference']);
        $result = ['data' => ['operation_id' => $payload['operation_id'], 'items' => [], 'total' => 290000]];
        DB::table('checkout')->insert(['operation_id' => $payload['operation_id'], 'user_id' => $user->id,
            'payload_hash' => hash('sha256', json_encode(['user_id' => $user->id, 'items' => $payload['items']], JSON_THROW_ON_ERROR)),
            'hasil' => json_encode($result), 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/api/v1/checkout', $payload)->assertOk()->assertExactJson($result);

        $this->assertDatabaseCount('outbox', 0);
        $this->assertDatabaseHas('produk', ['sku' => 'HJB-013', 'stok' => 10]);
    }
}
