# Channel Service — Rantau.an Hijab

Layanan aplikasi ketiga untuk menerima pesanan marketplace **Shopee dan TikTok Shop** dalam format internal yang sama. **Penjualan Langsung (POS)** dicatat pada halaman kasir Inventory port 8000, agar transaksi langsung tidak dicatat pada dua form. Ketiganya memakai stok dan laporan admin yang sama. API channel web dipertahankan untuk kompatibilitas demo awal; UI tidak menyediakan form Web kedua. Pesanan dibuat melalui UI/API simulasi channel, bukan impor CSV dan bukan koneksi langsung ke platform marketplace asli.

## Batas tanggung jawab

- Channel memiliki proses/container, port 8002, database SQLite, dan volume persisten sendiri.
- Channel menyimpan channel, nomor pesanan sumber, pemilik, daftar item, status penerusan, ID checkout dan respons Inventory. Tidak menyimpan password atau JWT.
- Inventory tetap pemilik produk, harga dan stok. Channel memanggil REST Inventory, tanpa membaca database Inventory secara langsung.
- Inventory menerbitkan Outbox melalui RabbitMQ; Reporting mencatat jurnal pada database sendiri.
- Metadata asal pesanan ikut disimpan pada checkout Inventory dan jurnal Reporting melalui field event opsional `channel`, `channel_reference`, dan `checkout_id`. Admin port 8000 dapat memfilter POS, Shopee, TikTok serta membaca ringkasan per asal. Tombol **Cek laporan** tetap menelusuri operation_id item.
- Tiga channel adalah tiga pilihan asal pesanan dalam **satu layanan Channel**, bukan tiga layanan tambahan.

## Menjalankan

Docker Desktop dan layanan Inventory/Reporting harus berjalan. Dari Ubuntu:

```bash
cd ~/rantauan-uts/channel-service
docker compose up -d --build
docker compose ps
```

Buka **http://localhost:8002**. Gunakan akun `kasir` atau `admin` yang sudah dibuat AkunDemoSeeder pada Inventory. Password tetap mengikuti `.env` Inventory; jangan memasukkan secret ke Git.

Konfigurasi default menghubungkan container ke `http://host.docker.internal:8000` (Inventory) dan `:8001` (Reporting). Untuk alamat lain, salin `.env.example` menjadi `.env`, sesuaikan kedua URL, lalu buat ulang container. Tidak ada dependensi pip; runtime Python 3.13 dan standard library.

Untuk menjalankan tanpa Docker dari Ubuntu:

```bash
cd ~/rantauan-uts/channel-service
python3 app.py
```

Default proses lokal mengakses Inventory/Reporting di localhost; database dibuat di `data/channel.sqlite3` dan tidak diikutkan Git. Container menggunakan named volume `channel-data`. Jangan menjalankan `docker compose down -v` jika riwayat pesanan masih diperlukan.

Compose Inventory dan Reporting sekarang menyalakan worker `outbox-relay` serta `reporting-consumer` otomatis. Selama Docker hidup, tidak perlu menjalankan salinan manual. Perintah berikut hanya alternatif saat worker Compose sengaja tidak dipakai:

```bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan outbox:relay --terus
```

```bash
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan reporting:konsumsi
```

## Alur demo

1. Login kasir di port 8002, pilih Shopee atau TikTok Shop. Untuk pembeli yang datang ke rumah/toko, gunakan tautan Penjualan Langsung (POS).
2. Masukkan nomor pesanan baru, atau gunakan **Buat nomor demo** untuk latihan. Cari nama/variasi/SKU dan klik kartu produk untuk menambah barang. Kontrol +/− mengubah jumlah; Hapus membatalkan pilihan.
3. Kirim pesanan. Channel menyimpan status menunggu beserta UUID sebelum menghubungi Inventory.
4. Inventory memvalidasi JWT/role dan seluruh stok, lalu mengurangi stok secara atomik serta mencatat checkout, operasi dan Outbox.
5. Channel menyimpan hasil berhasil atau ditolak. Jika koneksi terputus, status menunggu dapat dikirim ulang memakai UUID yang sama. Jangan memakai nomor baru untuk retry.
6. Relay dan RabbitMQ mengantar event ke consumer Reporting.
7. Login admin pada Channel, pilih channel terkait, lalu klik **Cek laporan**. Hasil hanya menyatakan lengkap bila semua item benar-benar ditemukan lewat API Reporting. Jika belum tercatat, tunggu relay/consumer dan periksa ulang.
8. Buka web admin Inventory pada port 8000 untuk menunjukkan stok serta buku transaksi.

Kasir hanya melihat pesanan miliknya dan dapat mengirim/retry. Admin melihat seluruh pesanan dan memeriksa jurnal, tetapi tidak dapat membuat checkout. Mengakses API tanpa token menghasilkan 401; hak yang tidak sesuai menghasilkan 403.

## Kontrak dan contoh API

[OpenAPI JSON](public/openapi.json) juga tersedia pada `/openapi.json`. Endpoint memakai Bearer JWT dari login Inventory/Channel.

```http
POST /api/v1/orders
Authorization: Bearer <token kasir>
Content-Type: application/json

{"channel":"shopee","reference":"SHP-DEMO-001","items":[{"sku":"HJB-013","jumlah":1}]}
```

Gunakan SKU yang tersedia pada katalog. Endpoint:

| Metode | Path | Akses |
|---|---|---|
| GET | /healthz | Liveness publik |
| POST | /api/v1/auth/login | Login diteruskan ke Inventory |
| GET | /api/v1/auth/me | Token valid |
| POST | /api/v1/auth/logout | Cabut token melalui Inventory |
| GET | /api/v1/products | Katalog Inventory, admin/kasir |
| POST | /api/v1/orders | Kasir |
| GET | /api/v1/orders?channel=shopee | Admin semua akun; kasir milik sendiri; maksimal 100 |
| GET | /api/v1/orders/{id} | Admin atau pemilik pesanan |
| GET | /api/v1/orders/{id}/reporting | Admin |

Status: `berhasil` = checkout Inventory 200; `ditolak` = galat final validasi/stok; `menunggu` = hasil belum pasti/layanan tidak tersedia. HTTP 200 pemeriksaan Reporting adalah respons pemeriksaan: baca field `complete` serta status tiap item, jangan menganggap jurnal sudah ada hanya dari HTTP 200 tersebut.

Keunikan `(channel, reference)` dan hash item mencegah pengiriman dengan isi berbeda (409). Identitas user dicek pada permintaan ulang. Nomor sama di channel berbeda adalah pesanan berbeda. Harga dihitung ulang di Inventory; angka perkiraan pada UI bukan sumber kebenaran. Mekanisme ini tidak mengklaim transaksi terdistribusi exactly-once; pemulihan memakai checkout idempoten yang sudah ada pada Inventory.

## Pengujian

```bash
cd ~/rantauan-uts/channel-service
python3 -m unittest discover -s tests -v
```

Tes memakai database sementara serta fake Inventory/Reporting. Skenario meliputi semua channel, 401/403, isolasi akun, konflik nomor pesanan, request bersamaan, stok kurang, restart, retry ketika layanan mati, dan respons terputus setelah commit. Bukti integrasi nyata disimpan terpisah pada dokumen pengujian proyek; tes ini tidak memanggil platform marketplace.

## Batas demo lokal

HTTP server standard library ditujukan untuk demo lokal. Port Docker hanya dibuka pada 127.0.0.1. Untuk deployment publik diperlukan server produksi/reverse proxy, TLS, batas request dan pemantauan. Channel tidak dapat memproses pesanan saat autentikasi Inventory tidak tersedia. Tidak menyimpan identitas pembeli, pembayaran, pengiriman, retur, atau sinkronisasi stok Seller Center.

## Laporan terpisah di admin

Buka http://localhost:8000/buku-transaksi dengan akun admin. Gunakan Asal penjualan lalu Terapkan filter. POS, Shopee dan TikTok mengurangi stok Inventory yang sama; laporan memisahkan asal, nomor pesanan sumber, jumlah unit dan jumlah pesanan/checkout. Ini belum menghitung omzet, biaya marketplace atau laba. Data lama yang belum diketahui asalnya tetap ditandai, tidak otomatis dianggap POS.
