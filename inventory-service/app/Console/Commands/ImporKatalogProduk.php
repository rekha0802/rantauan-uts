<?php

namespace App\Console\Commands;

use App\Models\Produk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ImporKatalogProduk extends Command
{
    protected $signature = 'katalog:impor {path}';

    protected $description = 'Mengimpor nama, variasi, dan harga produk tanpa mengasumsikan stok';

    public function handle(): int
    {
        try {
            $data = json_decode(File::get($this->argument('path')), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->error('File katalog tidak ditemukan atau JSON tidak valid.');

            return self::FAILURE;
        }

        $validator = Validator::make($data, [
            'source_file' => ['required', 'string', 'max:255'],
            'source_sha256' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'products' => ['required', 'array', 'min:1', 'max:999'],
            'products.*.source_key' => ['required', 'distinct', 'regex:/^[a-f0-9]{64}$/'],
            'products.*.nama' => ['required', 'string', 'max:255'],
            'products.*.variasi' => ['present', 'nullable', 'string', 'max:255'],
            'products.*.harga' => ['required', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            $this->error('Katalog ditolak: '.implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $folder = storage_path('app/catalog-backups');
        File::ensureDirectoryExists($folder);
        File::put($folder.'/produk-'.now()->format('Ymd-His-u').'.json',
            Produk::orderBy('id')->get()->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        [$added, $updated, $archived] = DB::transaction(function () use ($data) {
            $added = 0;
            $updated = 0;
            $next = 1;

            foreach ($data['products'] as $item) {
                $produk = Produk::where('source_key', $item['source_key'])->first();

                if (! $produk) {
                    while ($next <= 999 && Produk::where('sku', sprintf('RAN-%03d', $next))->exists()) {
                        $next++;
                    }

                    if ($next > 999) {
                        throw new \RuntimeException('Kode SKU katalog tidak mencukupi.');
                    }

                    $produk = new Produk([
                        'sku' => sprintf('RAN-%03d', $next++),
                        'source_key' => $item['source_key'],
                        'stok' => 0,
                        'stok_terverifikasi' => false,
                    ]);
                    $added++;
                } else {
                    $updated++;
                }

                $produk->fill([
                    'nama' => $item['nama'],
                    'variasi' => $item['variasi'],
                    'harga' => $item['harga'],
                    'sumber_katalog' => $data['source_file'],
                    'aktif' => true,
                ])->save();
            }

            $archived = Produk::where('aktif', true)->whereNull('source_key')
                ->whereIn('nama', ['Produk Simulasi Demo', 'Produk Simulasi A', 'Produk Simulasi Postman'])
                ->update(['aktif' => false]);

            return [$added, $updated, $archived];
        });

        $this->info("Katalog: {$added} ditambahkan, {$updated} diperbarui, {$archived} produk latihan diarsipkan.");
        $this->line('Stok lama dipertahankan. Produk baru menunggu stok awal dari admin.');

        return self::SUCCESS;
    }
}
