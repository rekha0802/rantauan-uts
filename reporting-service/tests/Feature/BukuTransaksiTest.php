<?php

namespace Tests\Feature;

use App\Reporting\CatatPenjualan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BukuTransaksiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['integrasi.inventory_url' => 'http://inventory.test']);
        Http::preventStrayRequests();
    }

    private function identity(string $role = 'admin'): void
    {
        Http::fake(['http://inventory.test/api/v1/auth/me' => Http::response([
            'data' => ['id' => 1, 'role' => $role],
        ])]);
        $this->withToken('token-demo');
    }

    private function catat(string $id = '11111111-1111-4111-8111-111111111111',
        string $message = '55555555-5555-4555-8555-555555555555',
        string $waktu = '2026-11-27T00:30:00+07:00'): void
    {
        app(CatatPenjualan::class)([
            'schema_version' => 1,
            'operation_id' => $id,
            'sku_internal' => 'HJB-001',
            'perubahan' => -2,
            'alasan' => 'penjualan',
            'stok_sesudah' => 18,
            'terjadi_pada' => $waktu,
        ], $message);
    }

    public function test_tanpa_token_ditolak_sebelum_menghubungi_inventory(): void
    {
        $this->getJson('/api/v1/transaksi')->assertUnauthorized();
        $this->getJson('/api/v1/transaksi/11111111-1111-4111-8111-111111111111')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_kasir_ditolak_pada_daftar_dan_detail(): void
    {
        $this->identity('kasir');
        $this->catat();
        $this->getJson('/api/v1/transaksi')->assertForbidden();
        $this->getJson('/api/v1/transaksi/11111111-1111-4111-8111-111111111111')->assertForbidden();
    }

    public function test_admin_melihat_transaksi_dari_consumer_dan_ringkasan(): void
    {
        $this->identity();
        $this->catat();
        $this->getJson('/api/v1/transaksi')->assertOk()
            ->assertJsonPath('data.0.sku', 'HJB-001')
            ->assertJsonPath('data.0.jumlah', 2)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.jumlah_terjual', 2);
        Http::assertSent(fn (Request $request) => $request->url() === 'http://inventory.test/api/v1/auth/me'
            && $request->hasHeader('Authorization', 'Bearer token-demo'));
    }

    public function test_filter_tanggal_memakai_hari_jakarta_bukan_utc(): void
    {
        $this->identity();
        $this->catat();
        $this->catat('22222222-2222-4222-8222-222222222222', '66666666-6666-4666-8666-666666666666', '2026-11-26T23:59:00+07:00');
        $this->getJson('/api/v1/transaksi?dari=2026-11-27&sampai=2026-11-27')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.terjadi_pada', '2026-11-27T00:30:00+07:00');
    }

    public function test_detail_transaksi_dan_nomor_tidak_ada(): void
    {
        $this->identity();
        $this->catat();
        $this->getJson('/api/v1/transaksi/11111111-1111-4111-8111-111111111111')
            ->assertOk()->assertJsonPath('data.message_id', '55555555-5555-4555-8555-555555555555');
        $this->getJson('/api/v1/transaksi/22222222-2222-4222-8222-222222222222')->assertNotFound();
    }

    public function test_filter_salah_ditolak(): void
    {
        $this->identity();
        $this->getJson('/api/v1/transaksi?dari=salah')->assertUnprocessable();
        $this->getJson('/api/v1/transaksi?dari=2026-11-28&sampai=2026-11-27')->assertUnprocessable();
    }

    public function test_token_dicabut_atau_kedaluwarsa_ditolak_oleh_inventory(): void
    {
        Http::fake(['http://inventory.test/api/v1/auth/me' => Http::response([], 401)]);
        $this->withToken('token-lama')->getJson('/api/v1/transaksi')->assertUnauthorized();
    }

    public function test_inventory_tidak_tersedia_menghasilkan_503(): void
    {
        Http::fake(['http://inventory.test/api/v1/auth/me' => Http::failedConnection()]);
        $this->withToken('token-demo')->getJson('/api/v1/transaksi')->assertStatus(503);
    }

    public function test_cors_mengizinkan_ui_inventory(): void
    {
        $this->options('/api/v1/transaksi', [], [
            'Origin' => 'http://localhost:8000',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization',
        ])->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:8000');
    }
}
