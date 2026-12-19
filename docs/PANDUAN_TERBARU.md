# Panduan program terbaru

Pembaruan 20 Desember 2026. Panduan ini menjelaskan implementasi lokal yang tersedia, bukan layanan marketplace produksi.

## Tiga aplikasi dan alamat

- Channel: http://localhost:8002 — pesanan simulasi Shopee/TikTok dan riwayat.
- Inventory: http://localhost:8000/login — login; /kasir untuk POS atau pengelolaan produk sesuai role.
- Buku transaksi admin: http://localhost:8000/buku-transaksi — UI membaca Reporting di port 8001.
- Swagger: http://localhost:8082 — pilih Inventory, Reporting, atau Channel.
- RabbitMQ Management: http://localhost:15673 — akun mengikuti konfigurasi lingkungan lokal.

## Menyalakan instalasi yang sudah tersedia

Docker Desktop dan WSL Integration harus aktif. Di Ubuntu:

```bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail up -d
./vendor/bin/sail artisan rabbitmq:siapkan
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail up -d
cd ~/rantauan-uts/channel-service
docker compose up -d --build
cd ~/rantauan-uts
docker compose -f compose-swagger.yaml up -d
```

Untuk instalasi baru, ikuti docs/SETUP.md dan docs/CHECKPOINT_2.md untuk dependensi, .env, migrasi dan seeder. Jangan menjalankan migrasi fresh atau menghapus volume pada data yang ingin dipertahankan. Relay dan consumer berjalan otomatis lewat Compose.

## Pemakaian UI

Kasir POS: cari atau filter kartu produk, klik untuk menambah ke keranjang, periksa jumlah/total, lalu checkout. Admin tidak diizinkan checkout.

Channel: pilih Shopee/TikTok; isi nomor sumber atau buat nomor demo; cari dan klik kartu produk; atur jumlah dengan +/−; kirim sekali. Status menunggu diulang dari riwayat menggunakan nomor yang sama. Admin memeriksa pencatatan dengan Cek laporan, bukan membuat pesanan.

Admin produk: tombol Tambah produk di atas katalog membuka formulir. Pada kartu barang, Restok membuka jumlah tambahan untuk barang terpilih; Edit produk mengubah nama/variasi/harga; Nonaktifkan menyembunyikan produk dari katalog aktif sambil mempertahankan riwayat.

Admin laporan: tombol Semua/POS/Shopee/TikTok/Data lama langsung memfilter asal. Tanggal dan SKU adalah filter tambahan. Reset mengembalikan semua asal. Total yang tersedia berupa unit dan pesanan, belum omzet/laba.

## Memeriksa pemrosesan pesan

```bash
cd ~/rantauan-uts/reporting-service
docker compose logs -f --tail=0 reporting-consumer
```

Checkout yang diterima consumer menampilkan Dicatat: event. Antrean nol dapat berarti pesan sudah diproses. Konfirmasi hasil melalui jurnal dan identitas transaksi, bukan hanya jumlah antrean.

## Pengujian

```bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan test
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan test
cd ~/rantauan-uts/channel-service
python3 -m unittest discover -s tests -v
```

Pada revisi 20 Desember, 71 tes Inventory (383 assertions) dan 24 tes Channel lulus. Lima tes pencatatan Reporting (12 assertions) juga diulang dan lulus. Bukti penuh Reporting sebelumnya: 23 tes dan 69 assertions pada 14 Desember; angka historis ini bukan klaim pengujian ulang seluruh Reporting pada 20 Desember.

## Kontrak dan batasan

- Inventory/Reporting: inventory-service/openapi.yaml versi 0.7.0.
- Channel: channel-service/public/openapi.json versi 1.1.0.
- Swagger menampilkan tiga definisi dari docs/swagger melalui compose-swagger.yaml.
- Shopee/TikTok adalah simulasi internal. Belum ada panggilan berhasil ke API resmi atau sinkronisasi stok Seller Centre.
- Upaya onboarding Shopee dan pencarian persyaratan TikTok didokumentasikan pada laporan. Akses resmi memerlukan proses platform dan otorisasi pemilik toko; tahap itu menjadi pengembangan selanjutnya.
- README mendeskripsikan kode kerja lokal terbaru. Keberadaan perubahan pada GitHub harus diperiksa dari commit yang benar-benar sudah di-push.
