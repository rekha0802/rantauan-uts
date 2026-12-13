<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Problem;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BukuTransaksiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
            'sku' => ['nullable', 'regex:/^[A-Z]{3}-[0-9]{3}$/'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        if (! empty($input['dari']) && ! empty($input['sampai']) && $input['sampai'] < $input['dari']) {
            return Problem::response($request, 422, 'filter-tidak-valid', 'Filter tidak valid',
                'Tanggal akhir harus sama dengan atau setelah tanggal awal.');
        }

        $query = DB::table('jurnal_penjualan');

        if (! empty($input['dari'])) {
            $query->where('terjadi_pada', '>=', CarbonImmutable::parse($input['dari'], 'Asia/Jakarta')
                ->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }

        if (! empty($input['sampai'])) {
            $query->where('terjadi_pada', '<', CarbonImmutable::parse($input['sampai'], 'Asia/Jakarta')
                ->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s'));
        }

        if (! empty($input['sku'])) {
            $query->where('sku_internal', $input['sku']);
        }

        $jumlah = (int) (clone $query)->sum('jumlah');
        $page = $query->orderByDesc('terjadi_pada')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => array_map(fn (object $row) => $this->data($row), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'jumlah_terjual' => $jumlah,
                'timezone' => 'Asia/Jakarta',
            ],
        ]);
    }

    public function show(Request $request, string $operationId): JsonResponse
    {
        $row = DB::table('jurnal_penjualan')->where('operation_id', $operationId)->first();

        if (! $row) {
            return Problem::response($request, 404, 'transaksi-tidak-ditemukan', 'Transaksi tidak ditemukan',
                'Transaksi belum tercatat di Reporting atau nomor transaksi tidak ditemukan.');
        }

        return response()->json(['data' => $this->data($row)]);
    }

    private function data(object $row): array
    {
        return [
            'operation_id' => $row->operation_id,
            'message_id' => $row->message_id,
            'sku' => $row->sku_internal,
            'jumlah' => (int) $row->jumlah,
            'terjadi_pada' => CarbonImmutable::parse($row->terjadi_pada, 'UTC')
                ->setTimezone('Asia/Jakarta')->toIso8601String(),
            'dicatat_pada' => CarbonImmutable::parse($row->created_at, 'UTC')
                ->setTimezone('Asia/Jakarta')->toIso8601String(),
        ];
    }
}
