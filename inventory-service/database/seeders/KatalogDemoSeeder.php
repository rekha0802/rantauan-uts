<?php

namespace Database\Seeders;

use App\Models\Produk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class KatalogDemoSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/rantauan-demo-10.json');
        $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);

        if (count($data['products'] ?? []) !== 10) {
            throw new RuntimeException('Katalog demo harus berisi tepat 10 produk.');
        }

        if (Artisan::call('katalog:impor', ['path' => $path]) !== 0) {
            throw new RuntimeException('Impor katalog demo gagal.');
        }

        $keys = array_column($data['products'], 'source_key');

        DB::transaction(function () use ($keys) {
            Produk::whereNotIn('source_key', $keys)->whereNotNull('source_key')->update(['aktif' => false]);

            foreach (Produk::whereIn('source_key', $keys)->lockForUpdate()->get() as $produk) {
                if (! $produk->stok_terverifikasi) {
                    $produk->stok = 10;
                    $produk->stok_simulasi = true;
                    $produk->stok_terverifikasi = true;
                }

                $produk->aktif = true;
                $produk->save();
            }
        });

        $this->command?->info('10 produk Rantau.an aktif. Stok awal simulasi 10 unit; stok yang sudah diisi tidak direset.');
    }
}
