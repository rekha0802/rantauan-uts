# Checkpoint 2 — autentikasi dan UI Rantau.an Hijab

> Dokumen ini mempertahankan cakupan CP2. Pengembangan final sudah menambahkan **Channel Service** sebagai aplikasi ketiga; lihat [panduan Channel](../channel-service/README.md) dan [bukti tiga layanan](BUKTI_CHANNEL_3_LAYANAN.md).

Diperbarui 14 Desember 2026. Kode pada repository ini mencakup perkembangan CP2 dan UI proyek akhir. Bukti CP1 di dokumen lama tetap menjadi arsip dengan tanggal pengujiannya sendiri.

## Komponen yang tersedia

- **Inventory**, port 8000: autentikasi JWT, akun admin/kasir, katalog, pengelolaan produk, restok, checkout banyak produk, operasi idempoten, dan Outbox.
- **Reporting**, port 8001: consumer RabbitMQ, inbox deduplikasi, jurnal kuantitas penjualan, dan API buku transaksi khusus admin.
- **RabbitMQ**: broker pengiriman event; bukan layanan bisnis ketiga. Auth merupakan modul Inventory. Import marketplace dan deployment cloud masih rancangan, belum koneksi otomatis ke Shopee/TikTok Shop.

## Instalasi baru

Ikuti [SETUP](SETUP.md) untuk Git, Docker Desktop/WSL, instalasi dependensi, konfigurasi database/broker, dan migrasi kedua layanan. Jangan menyalin `.env` orang lain. `.env.example` hanya memuat nama konfigurasi, tanpa secret aktif.

Tambahkan/isi konfigurasi berikut pada `.env` Inventory sebelum menyiapkan akun:

```dotenv
JWT_SECRET=
DEMO_ADMIN_PASSWORD=
DEMO_KASIR_PASSWORD=
REPORTING_API_URL=http://localhost:8001/api/v1
```

Isi JWT_SECRET dengan secret acak lokal (misalnya hasil `openssl rand -hex 32`). Tentukan password demo sendiri, minimal enam karakter; nilainya tidak dicantumkan di Git. Username seeder adalah `admin` dan `kasir`.

Konfigurasi Reporting:

```dotenv
INVENTORY_API_URL=http://host.docker.internal:8000
FRONTEND_ORIGIN=http://localhost:8000
```

Gunakan host/port tersebut untuk konfigurasi Docker Desktop yang disediakan. Setelah `.env` siap dan dependensi terpasang, jalankan dari Ubuntu:

```bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail up -d
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan db:seed --class=AkunDemoSeeder
./vendor/bin/sail artisan db:seed --class=KatalogDemoSeeder
./vendor/bin/sail artisan rabbitmq:siapkan

cd ~/rantauan-uts/reporting-service
./vendor/bin/sail up -d
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan migrate
```

KatalogDemoSeeder menyediakan 10 produk, dengan stok awal simulasi 10 unit untuk produk yang belum diinisialisasi. Seeder tidak mereset stok yang sudah terisi. Nama/variasi/harga produk berasal dari ekspor katalog; tidak ada alamat, telepon atau identitas pembeli. Produk tambahan dapat dibuat melalui UI admin.

Jalankan dua terminal terpisah dan biarkan tetap terbuka:

```bash
# Terminal consumer
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan reporting:konsumsi
```

```bash
# Terminal relay
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan outbox:relay --terus
```

## UI dan izin akun

Buka [login](http://localhost:8000/login). Password mengikuti `.env` saat seeder dijalankan.

| Akun | Fitur |
|---|---|
| kasir | Cari katalog, tambah beberapa barang ke keranjang, atur jumlah, checkout, logout |
| admin | Tambah/edit/nonaktif produk, variasi/ukuran, restok, lihat/filter/detail buku transaksi, logout |

Admin tidak dapat checkout. Kasir tidak dapat mengelola produk atau membaca buku transaksi. Mengubah URL atau memanggil API langsung tetap memerlukan otorisasi. Halaman utama UI: `/kasir` dan `/buku-transaksi`; isi/menu mengikuti role.

## Request dan kontrak API

[OpenAPI Inventory](../inventory-service/openapi.yaml) merupakan sumber kontrak terbaru; collection Postman CP1 adalah arsip dan perlu token untuk endpoint yang kini terlindungi.

| Endpoint | Penggunaan |
|---|---|
| POST :8000/api/v1/auth/login | JSON username dan password, menghasilkan access_token |
| GET :8000/api/v1/auth/me | Identitas akun, Bearer token |
| POST :8000/api/v1/auth/logout | Mencabut token yang dipakai |
| GET :8000/api/v1/produk | Katalog untuk admin/kasir |
| POST :8000/api/v1/produk | Tambah produk, admin |
| PATCH :8000/api/v1/produk/{sku} | Edit produk, admin |
| DELETE :8000/api/v1/produk/{sku} | Nonaktif produk, admin |
| POST :8000/api/v1/produk/{sku}/penyesuaian-stok | Penyesuaian stok, izin arah operasi mengikuti role |
| POST :8000/api/v1/checkout | Keranjang, kasir |
| GET :8001/api/v1/transaksi | Daftar transaksi, admin |
| GET :8001/api/v1/transaksi/{operationId} | Detail satu operasi item, admin |

JWT berlaku 900 detik. UI menyimpan token pada sessionStorage; logout membatalkan token. Reporting memvalidasi identitas melalui Inventory. Contoh checkout (SKU harus tersedia):

```json
{"operation_id":"081037ac-8029-4ea3-a461-d196f236ae55","items":[{"sku":"HJB-013","jumlah":1},{"sku":"HJB-154","jumlah":1}]}
```

Gunakan UUID baru untuk transaksi baru. UUID yang sama dan isi sama mengembalikan hasil pertama; isi berbeda ditolak 409.

## Alur satu transaksi

1. Kasir login, lalu mengirim checkout dengan Bearer token dan operation_id.
2. Inventory memvalidasi role dan stok seluruh item. Jika satu item kekurangan stok, seluruh checkout batal.
3. Dalam satu transaksi database, Inventory mengurangi stok dan menyimpan checkout, operasi stok serta pesan Outbox per item.
4. Relay menerbitkan event `StokDisesuaikan` ke exchange `rantauan.events`, routing key `stok.penjualan.v1`.
5. RabbitMQ mengantar pesan ke queue `reporting.penjualan`. Consumer menyimpan inbox dan jurnal; pesan duplikat tidak menambah jurnal lagi. ACK dilakukan setelah commit.
6. Admin membuka buku transaksi. Satu checkout dua item tampil sebagai dua baris jurnal kuantitas, bukan laporan omzet. Catatan dapat muncul sesaat setelah checkout karena pemrosesan asinkron.

## Pengujian dan demo

```bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan test
docker run --rm -v "$PWD":/work -w /work stoplight/spectral lint -r .spectral.yaml openapi.yaml

cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan test
```

Hasil pengujian ulang 14 Desember 2026 (WSL Ubuntu, Sail):

- Inventory: **66 passed, 356 assertions**, durasi 6,84 detik.
- Reporting: **16 passed, 39 assertions**, durasi 3,28 detik.
- Spectral pada OpenAPI 0.6.0: **tidak ditemukan error**. Peringatan deprecation `punycode` dari runtime alat tidak menggagalkan lint.
- `git diff --check`: lolos.

Tes menggunakan SQLite testing terpisah dari database demonstrasi. Hasil ini memverifikasi skenario otomatis pada laptop pengembangan, bukan bukti instalasi di komputer lain atau deployment cloud.

[Diagram end-to-end sesuai P15 bagian 4.4](alur-end-to-end.pdf) menelusuri request, event, dan perubahan data satu checkout. Contoh pada diagram berasal dari uji manual 12 Desember 2026; hitungan tes di atas berasal dari pengujian ulang 14 Desember 2026.

Urutan demo: nyalakan layanan dan consumer/relay; login kasir; checkout dua produk; lihat stok dan jurnal melalui admin; tunjukkan error stok kurang; uji 401 tanpa token dan 403 menggunakan token kasir pada Reporting; tampilkan hasil tes dan Swagger.

```bash
# Tanpa token: harus 401
curl -i http://localhost:8001/api/v1/transaksi
# Token kasir valid: harus 403
curl -i http://localhost:8001/api/v1/transaksi -H "Authorization: Bearer $TOKEN_KASIR"
```

Ambil token baru melalui login di terminal yang sama sebelum contoh kedua. Jangan menyalin token, secret, `.env`, atau file pesanan mentah ke repository/laporan. Hasil error ditunjukkan apa adanya; kredensial demo tidak sama dengan kredensial produksi.
