<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TambahProdukRequest;
use App\Http\Requests\UbahProdukRequest;
use App\Http\Resources\ProdukResource;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProdukController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'limit' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $query = Produk::where('aktif', true)->orderBy('sku');

        if (array_key_exists('limit', $input)) {
            $query->limit((int) $input['limit']);
        }

        return ProdukResource::collection($query->get());
    }

    public function show(Produk $produk)
    {
        abort_unless($produk->aktif, 404);

        return new ProdukResource($produk);
    }

    public function store(TambahProdukRequest $request)
    {
        $produk = Produk::create(
            $request->validated() + ['stok' => 0]
        );

        return (new ProdukResource($produk))
            ->response()
            ->setStatusCode(201)
            ->header(
                'Location',
                url("/api/v1/produk/{$produk->sku}")
            );
    }

    public function update(UbahProdukRequest $request, Produk $produk): ProdukResource
    {
        $terkini = DB::transaction(function () use ($request, $produk) {
            $terkini = Produk::whereKey($produk->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($terkini->aktif, 404);
            $terkini->update($request->validated());

            return $terkini;
        });

        return new ProdukResource($terkini);
    }

    public function destroy(Produk $produk): Response
    {
        DB::transaction(function () use ($produk) {
            $terkini = Produk::whereKey($produk->getKey())->lockForUpdate()->firstOrFail();
            $terkini->update(['aktif' => false]);
        });

        return response()->noContent();
    }
}
