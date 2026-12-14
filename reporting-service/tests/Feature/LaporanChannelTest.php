<?php

namespace Tests\Feature;

use App\Reporting\CatatPenjualan;
use App\Reporting\PesanTidakValid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class LaporanChannelTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(string $role = 'admin'): void
    {
        config(['integrasi.inventory_url' => 'http://inventory.test']);
        Http::preventStrayRequests();
        Http::fake(['http://inventory.test/api/v1/auth/me' => Http::response(['data' => ['id' => 1, 'role' => $role]])]);
        $this->withToken('token-uji');
    }

    private function event(?string $channel, int $quantity = 1, ?string $checkout = null): array
    {
        $event = ['schema_version' => 1, 'operation_id' => (string) Str::uuid(), 'sku_internal' => 'HJB-013',
            'perubahan' => -$quantity, 'alasan' => 'penjualan', 'stok_sesudah' => 10,
            'terjadi_pada' => '2026-12-14T08:00:00+07:00'];
        if ($channel !== null) {
            $event += ['channel' => $channel, 'channel_reference' => 'ORDER-001', 'checkout_id' => $checkout ?? (string) Str::uuid()];
        }

        return $event;
    }

    private function catat(array $event): void
    {
        app(CatatPenjualan::class)($event, (string) Str::uuid());
    }

    public function test_admin_memfilter_dan_membaca_channel_serta_nomor_sumber(): void
    {
        $this->masuk();
        $shopee = $this->event('shopee', 2);
        $this->catat($shopee);
        $this->catat($this->event('tiktok', 3));
        $this->catat($this->event('web', 1));

        $this->getJson('/api/v1/transaksi?channel=shopee')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.channel', 'shopee')->assertJsonPath('data.0.channel_reference', 'ORDER-001')
            ->assertJsonPath('data.0.checkout_id', $shopee['checkout_id'])->assertJsonPath('meta.jumlah_terjual', 2);

        $this->assertDatabaseHas('jurnal_penjualan', ['operation_id' => $shopee['operation_id'], 'channel' => 'shopee']);
    }

    public function test_ringkasan_memisahkan_tiga_channel_dan_data_lama(): void
    {
        $this->masuk();
        $this->catat($this->event('shopee', 2));
        $this->catat($this->event('tiktok', 3));
        $this->catat($this->event('web', 4));
        $this->catat($this->event(null, 5));

        $this->getJson('/api/v1/transaksi')->assertOk()
            ->assertJsonPath('meta.jumlah_terjual', 14)
            ->assertJsonPath('meta.per_channel.0.jumlah_terjual', 4)
            ->assertJsonPath('meta.per_channel.1.jumlah_terjual', 2)
            ->assertJsonPath('meta.per_channel.2.jumlah_terjual', 3)
            ->assertJsonPath('meta.per_channel.3.jumlah_terjual', 5)
            ->assertJsonPath('meta.per_channel.3.jumlah_pesanan', null);

        $this->getJson('/api/v1/transaksi?channel=legacy')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.channel', null);
    }

    public function test_dua_item_satu_checkout_dihitung_satu_pesanan(): void
    {
        $this->masuk();
        $id = (string) Str::uuid();
        $this->catat($this->event('shopee', 1, $id));
        $this->catat($this->event('shopee', 2, $id));

        $this->getJson('/api/v1/transaksi?channel=shopee')->assertOk()
            ->assertJsonPath('meta.per_channel.1.jumlah_pesanan', 1)
            ->assertJsonPath('meta.per_channel.1.baris_item', 2)
            ->assertJsonPath('meta.per_channel.1.jumlah_terjual', 3);
    }

    public function test_kasir_ditolak_dari_laporan_channel(): void
    {
        $this->masuk('kasir');

        $this->getJson('/api/v1/transaksi?channel=shopee')->assertForbidden();
    }

    public function test_filter_channel_asing_ditolak(): void
    {
        $this->masuk();

        $this->getJson('/api/v1/transaksi?channel=asing')->assertUnprocessable()->assertJsonValidationErrors('channel');
    }

    public function test_event_channel_tidak_valid_tidak_mencatat_jurnal(): void
    {
        try {
            $this->catat($this->event('asing'));
            $this->fail('Event channel tidak dikenal seharusnya ditolak.');
        } catch (PesanTidakValid) {
            $this->assertDatabaseCount('jurnal_penjualan', 0);
            $this->assertDatabaseCount('inbox', 0);
        }
    }

    public function test_duplikat_event_channel_tidak_menggandakan_jurnal(): void
    {
        $event = $this->event('shopee', 2);
        $messageId = (string) Str::uuid();
        $catat = app(CatatPenjualan::class);

        $this->assertTrue($catat($event, $messageId));
        $this->assertFalse($catat($event, $messageId));

        $this->assertDatabaseCount('jurnal_penjualan', 1);
    }
}
