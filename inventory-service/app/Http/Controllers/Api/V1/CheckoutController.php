<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\StokDisesuaikan;
use App\Http\Controllers\Controller;
use App\Http\Problem;
use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\ProdukResource;
use App\Models\Outbox;
use App\Models\Produk;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function __invoke(CheckoutRequest $request)
    {
        $input = $request->validated();
        $operationId = strtolower($input['operation_id']);
        $userId = $request->user()->id;
        $channel = $input['channel'] ?? 'web';
        $channelReference = $input['channel_reference'] ?? null;

        $items = collect($input['items'])
            ->map(fn (array $item) => [
                'sku' => $item['sku'],
                'jumlah' => (int) $item['jumlah'],
            ])
            ->sortBy('sku')
            ->values()
            ->all();

        $hash = hash('sha256', json_encode([
            'user_id' => $userId,
            'items' => $items,
            'channel' => $channel,
            'channel_reference' => $channelReference,
        ], JSON_THROW_ON_ERROR));

        try {
            $hasil = DB::transaction(function () use (
                $request,
                $operationId,
                $userId,
                $items,
                $hash,
                $channel,
                $channelReference
            ) {
                $produk = Produk::whereIn('sku', array_column($items, 'sku'))
                    ->where('aktif', true)
                    ->orderBy('sku')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('sku');

                $lama = DB::table('checkout')
                    ->where('operation_id', $operationId)
                    ->first();

                if ($lama) {
                    return $this->hasilLama($request, $lama, $userId, $hash);
                }

                foreach ($items as $item) {
                    $barang = $produk->get($item['sku']);

                    if (! $barang) {
                        $this->tolak(
                            $request,
                            404,
                            "Produk {$item['sku']} tidak tersedia."
                        );
                    }

                    if (! $barang->stok_terverifikasi) {
                        $this->tolak(
                            $request,
                            409,
                            "Stok {$barang->nama} belum diisi oleh admin."
                        );
                    }

                    if ($barang->stok < $item['jumlah']) {
                        $this->tolak(
                            $request,
                            409,
                            "Stok {$barang->nama} tidak cukup. Tersedia {$barang->stok}."
                        );
                    }
                }

                $rincian = [];
                $total = 0;
                $jumlahItem = 0;

                foreach ($items as $item) {
                    $barang = $produk->get($item['sku']);
                    $jumlah = $item['jumlah'];
                    $harga = (int) $barang->harga;

                    if ($harga < 0 || $harga > intdiv(PHP_INT_MAX, $jumlah)) {
                        $this->tolak($request, 422, 'Nilai transaksi terlalu besar.');
                    }

                    $subtotal = $harga * $jumlah;

                    if ($subtotal > PHP_INT_MAX - $total) {
                        $this->tolak($request, 422, 'Total transaksi terlalu besar.');
                    }

                    $idItem = (string) Str::uuid();

                    $barang->stok -= $jumlah;
                    $barang->save();

                    Outbox::catat(new StokDisesuaikan(
                        operationId: $idItem,
                        sku: $barang->sku,
                        perubahan: -$jumlah,
                        alasan: 'penjualan',
                        stokSesudah: $barang->stok,
                        terjadiPada: $barang->updated_at->toIso8601String(),
                        channel: $channel,
                        channelReference: $channelReference,
                        checkoutId: $operationId,
                    ));

                    $hasilStok = [
                        'data' => (new ProdukResource($barang))->resolve($request),
                    ];

                    DB::table('operasi_stok')->insert([
                        'operation_id' => $idItem,
                        'sku' => $barang->sku,
                        'payload_hash' => hash('sha256', json_encode([
                            'sku' => $barang->sku,
                            'perubahan' => -$jumlah,
                            'alasan' => 'penjualan',
                        ], JSON_THROW_ON_ERROR)),
                        'hasil' => json_encode($hasilStok, JSON_THROW_ON_ERROR),
                    ]);

                    $rincian[] = [
                        'operation_id' => $idItem,
                        'sku' => $barang->sku,
                        'nama' => $barang->nama,
                        'variasi' => $barang->variasi,
                        'harga_satuan' => $harga,
                        'jumlah' => $jumlah,
                        'subtotal' => $subtotal,
                        'stok_sesudah' => $barang->stok,
                    ];

                    $total += $subtotal;
                    $jumlahItem += $jumlah;
                }

                $hasil = [
                    'data' => [
                        'operation_id' => $operationId,
                        'channel' => $channel,
                        'channel_reference' => $channelReference,
                        'items' => $rincian,
                        'jumlah_item' => $jumlahItem,
                        'total' => $total,
                        'waktu' => now()->toIso8601String(),
                    ],
                ];

                DB::table('checkout')->insert([
                    'operation_id' => $operationId,
                    'user_id' => $userId,
                    'channel' => $channel,
                    'channel_reference' => $channelReference,
                    'payload_hash' => $hash,
                    'hasil' => json_encode($hasil, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $hasil;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $lama = DB::table('checkout')
                ->useWritePdo()
                ->where('operation_id', $operationId)
                ->first();

            if (! $lama) {
                throw $e;
            }

            $hasil = $this->hasilLama($request, $lama, $userId, $hash);
        }

        return response()->json($hasil);
    }

    private function hasilLama(
        CheckoutRequest $request,
        object $lama,
        int $userId,
        string $hash
    ): array {
        $items = collect($request->validated('items'))->sortBy('sku')->values()->all();
        $legacyHash = hash('sha256', json_encode([
            'user_id' => $userId,
            'items' => array_map(fn (array $item) => ['sku' => $item['sku'], 'jumlah' => (int) $item['jumlah']], $items),
        ], JSON_THROW_ON_ERROR));
        $channel = $request->validated('channel') ?? 'web';
        $reference = $request->validated('channel_reference');
        $legacyMetadataMatches = ($lama->channel ?? 'web') === $channel
            && $lama->channel_reference === $reference;
        $hashMatches = hash_equals($lama->payload_hash, $hash)
            || ($legacyMetadataMatches && hash_equals($lama->payload_hash, $legacyHash));

        if ((int) $lama->user_id !== $userId || ! $hashMatches) {
            $this->tolak(
                $request,
                409,
                'Nomor checkout sudah digunakan untuk transaksi berbeda.'
            );
        }

        return json_decode($lama->hasil, true, 512, JSON_THROW_ON_ERROR);
    }

    private function tolak(
        CheckoutRequest $request,
        int $status,
        string $detail
    ): never {
        throw new HttpResponseException(
            Problem::response(
                $request,
                $status,
                'checkout-ditolak',
                'Checkout tidak dapat diproses',
                $detail
            )
        );
    }
}
