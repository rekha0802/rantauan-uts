# Rantau.an Hijab — integrasi tiga layanan

Proyek kelompok Integrasi Sistem dan Komputasi Awan, RNER Project.
Dokumentasi diperbarui 20 Desember 2026.

Panduan program terbaru: [Panduan penggunaan dan demo](docs/PANDUAN_TERBARU.md).

Mulai dari [panduan Channel Service](channel-service/README.md) untuk alur tiga layanan.
Setup Inventory dan Reporting tetap mengikuti [panduan CP2](docs/CHECKPOINT_2.md).
Dokumen bukti CP1 tetap disimpan sebagai riwayat; tanggal dan hasilnya tidak dianggap pengujian ulang CP2.

## Link aplikasi, Swagger, dan RabbitMQ

Repository: [rekha0802/rantauan-uts](https://github.com/rekha0802/rantauan-uts).

| Keperluan | Alamat setelah aplikasi dinyalakan |
|---|---|
| Login web Rantau.an | [Buka login](http://localhost:8000/login) |
| Kasir / produk admin (sesuai role) | [Buka ruang kerja](http://localhost:8000/kasir) |
| Buku transaksi admin | [Buka buku transaksi](http://localhost:8000/buku-transaksi) |
| Channel simulasi Shopee dan TikTok | [Buka Channel](http://localhost:8002) |
| Swagger: Inventory, Reporting, Channel | [Buka Swagger UI](http://localhost:8082) |
| RabbitMQ Management | [Buka RabbitMQ](http://localhost:15673) |

Alamat `localhost` dibuka di laptop yang menjalankan proyek. GitHub menyimpan kode dan panduan; GitHub tidak menjalankan aplikasi atau broker tersebut.

Cara menyalakan seluruh komponen ada di [panduan terbaru](docs/PANDUAN_TERBARU.md). Swagger menggunakan [compose-swagger.yaml](compose-swagger.yaml) dan tiga [definisi API](docs/swagger). RabbitMQ, relay Outbox, dan consumer mengikuti Compose masing-masing layanan; akun RabbitMQ mengikuti konfigurasi lokal, bukan akun GitHub.

## Tujuan dan ruang lingkup

Sistem menyatukan pesanan simulasi marketplace dan penjualan langsung pada stok Inventory yang sama. File ekspor dipakai untuk menyiapkan katalog, bukan sebagai bukti koneksi API marketplace asli. Integrasi aplikasi yang berjalan adalah REST Channel ke Inventory dan pesan RabbitMQ dari Inventory ke Reporting.

Saat ini **Channel, Inventory dan Reporting sudah berjalan**. Channel menangani pesanan simulasi
Shopee dan TikTok Shop melalui API Inventory. Pembelian langsung (POS) dicatat di web Inventory; API channel web hanya dipertahankan untuk kompatibilitas. Fitur yang tersedia termasuk login JWT, role admin/kasir,
UI kasir dengan keranjang, pengelolaan produk dan stok, serta buku transaksi admin.
Import Service masih direncanakan. Tidak ada integrasi langsung API marketplace atau pembaruan
stok Seller Center secara otomatis.

Transaksi demonstrasi memakai stok simulasi. Katalog demo berisi sepuluh nama,
variasi dan harga produk yang diambil dari ekspor katalog pesanan; data pelanggan
dan file pesanan mentah tidak disertakan.
Data owner Shopee telah dianalisis secara lokal dan terbatas. Data owner TikTok
belum tersedia. Stok simulasi bukan stok fisik owner dan rekap kuantitas belum
merupakan laporan omzet usaha.

## Struktur repository

~~~text
rantauan-uts/
├── README.md
├── docs/
│   ├── arsitektur.md
│   └── SETUP.md
├── channel-service/  # UI/API channel dan database pesanan mandiri
├── inventory-service/
│   ├── openapi.yaml
│   ├── .spectral.yaml
│   ├── docs/
│   ├── app/
│   ├── database/migrations/
│   └── tests/
└── reporting-service/
    ├── app/
    ├── database/migrations/
    └── tests/
~~~

## Arsitektur dan tanggung jawab

[Diagram arsitektur](docs/arsitektur.md) membedakan komponen berjalan dan rencana.

| Layanan | Tanggung jawab | Status |
|---|---|---|
| Channel | UI/API pesanan Shopee, TikTok Shop dan Web; database mandiri; penerusan idempoten ke Inventory | Berjalan |
| Import | Parser file marketplace dan mapping impor otomatis | Direncanakan |
| Inventory | Login JWT, role, UI, produk, stok, checkout idempoten dan Outbox | Berjalan |
| Sales Reporting | Consumer, inbox dan jurnal kuantitas penjualan | Berjalan |

Channel, Inventory dan Reporting mempunyai database masing-masing.
Channel memakai SQLite persisten; Inventory dan Reporting memakai MySQL terpisah. Command Monitoring
berada dalam proyek Reporting sebagai subscriber demonstrasi. Layanan ketiga
yang berdiri sendiri adalah Channel Service, bukan broker atau Monitoring.

REST dari Postman, curl atau Swagger menuju Inventory sudah berjalan. REST Import ke Inventory
masih direncanakan. Jalur asinkron yang berjalan:

~~~text
Inventory: transaksi stok + ledger operasi + Outbox
→ relay → RabbitMQ → Reporting: transaksi inbox + jurnal → ack
                    └→ queue terpisah → Monitoring
~~~

Reporting dapat tertinggal sampai event diproses. Broker mati tidak otomatis
membatalkan perubahan stok yang sah; event menunggu di Outbox untuk dikirim ulang.

## Teknologi

Channel Service menggunakan Python 3.13 standard library, SQLite dan Docker Compose; tidak memerlukan paket pip.

Laravel 13, runtime Sail PHP 8.5, MySQL 8.4, RabbitMQ 4.3 Management,
php-amqplib seri 3.7, OpenAPI 3.1, Spectral dan Swagger UI.
Versi dependensi dikunci melalui composer.lock di masing-masing layanan.
Feature test memakai SQLite di memori; pengujian manual memakai MySQL.

## Instalasi dari nol

Ikuti [panduan SETUP](docs/SETUP.md). Panduan mencakup checkout baru,
instalasi Composer melalui Docker, konfigurasi lokal dan migrasi.

Repository kelompok: https://github.com/rekha0802/rantauan-uts
Uji clone bersih berhasil pada komputer yang sama dengan port dan volume
terpisah. Hasil tersedia di TESTING.md. Laptop anggota lain belum diuji.

## Menjalankan lingkungan yang sudah terpasang

Jalankan dari Ubuntu. Lokasi berikut mengikuti folder pengembangan kelompok.

~~~bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail up -d
./vendor/bin/sail exec rabbitmq rabbitmq-diagnostics -q ping
./vendor/bin/sail artisan rabbitmq:siapkan

cd ~/rantauan-uts/reporting-service
./vendor/bin/sail up -d
~~~

Tunggu MySQL healthy dan RabbitMQ berhasil ping. Jika broker masih memulai,
tunggu sebentar lalu ulangi pemeriksaannya sebelum melanjutkan.

Gunakan terminal terpisah untuk proses berikut:

~~~bash
# Terminal A: Reporting
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan reporting:konsumsi
~~~

~~~bash
# Terminal B: Monitoring demonstrasi
cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan monitoring:stok
~~~

~~~bash
# Terminal C: relay satu proses
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan outbox:relay --terus
~~~

Ctrl+C menghentikan proses terminal tersebut. Relay awal dirancang untuk satu
proses aktif; pengujian urutan tidak membuktikan urutan global banyak proses.

| Komponen | Alamat/port host |
|---|---|
| Channel Service | http://localhost:8002 |
| Inventory | http://localhost:8000 |
| API daftar produk | http://localhost:8000/api/v1/produk |
| Reporting, halaman Laravel | http://localhost:8001 |
| RabbitMQ Management | http://localhost:15673 |
| AMQP UTS | 5673 |
| MySQL Inventory | 3309 |
| MySQL Reporting | 3310 |
| Swagger UI, bila dijalankan | http://localhost:8082 |

Password, JWT_SECRET dan APP_KEY disimpan dalam .env lokal. Langkah pembuatan akun demo dan seeder ada pada [panduan CP2](docs/CHECKPOINT_2.md).

## Alur tiga layanan

```text
UI marketplace Shopee / TikTok Shop
  → Channel Service :8002 (database pesanan sendiri)
  → REST + Bearer JWT → Inventory :8000 (stok + checkout + Outbox)
  → relay → RabbitMQ → Reporting :8001 (inbox + jurnal)
  → admin memeriksa jurnal melalui UI/API
POS pembeli langsung → Inventory → Outbox → RabbitMQ → Reporting (channel web/POS)
```

Pesanan channel dibuat dalam UI/API simulasi. Ini integrasi layanan aplikasi yang benar-benar
berkomunikasi, bukan koneksi langsung ke platform Shopee/TikTok Shop.

## Bukti tiga layanan terbaru

[Uji integrasi nyata tiga channel](docs/BUKTI_CHANNEL_3_LAYANAN.md): stok 39 → 36,
tiga replay tidak memotong stok lagi, dan tiga jurnal diterima Reporting.
Channel lulus 24 tes pada container Python 3.13.18.

## Hasil CP2 terbaru

Pengujian ulang 14 Desember 2026: Inventory **66 tes / 356 assertions**, Reporting
**16 tes / 39 assertions**, semuanya lulus. OpenAPI 0.6.0 lolos Spectral tanpa error.
Lihat [fitur, setup dan demo CP2](docs/CHECKPOINT_2.md) serta
[diagram alur end-to-end](docs/alur-end-to-end.pdf).

## API dan kontrak

[OpenAPI Inventory](inventory-service/openapi.yaml), versi dokumentasi 0.6.0. Lihat kontrak untuk login, checkout, edit dan nonaktif produk.

| Operasi | Hasil utama |
|---|---|
| GET /api/v1/produk | 200; limit opsional 1–100, invalid menghasilkan 422 |
| POST /api/v1/produk | 201 + Location; validasi gagal 422 |
| GET /api/v1/produk/{sku} | 200 atau 404 |
| POST /api/v1/produk/{sku}/penyesuaian-stok | 200; 404, 409 atau 422 |

Galat yang dikontrakkan memakai application/problem+json. Penjualan harus
mengurangi stok, restok harus menambah stok, koreksi boleh kedua arah tetapi
bukan nol. Ini aturan operasi stok simulasi, bukan aturan status pesanan owner
yang telah dikonfirmasi.

operation_id yang sama dengan isi sama mengembalikan respons pertama tanpa efek
stok/event baru; isi berbeda menghasilkan 409. Pengiriman ulang event memakai
message_id yang sama. Reporting memproses message_id paling banyak sekali dalam
inbox; transport tetap at-least-once, bukan exactly-once.

[Kontrak event](inventory-service/docs/kontrak-event.md) memuat payload versi 1.
Subscriber demonstrasi tambahan menggunakan queue monitoring.stok dengan binding
stok.*.v1. Reporting memakai reporting.penjualan dengan binding stok.penjualan.v1
dan DLQ reporting.penjualan.dlq melalui rantauan.dlx.

## Pengujian

[Matriks bukti pengujian lengkap](docs/BUKTI_PENGUJIAN_LENGKAP.md) ([PDF lampiran](docs/BUKTI_PENGUJIAN_LENGKAP.pdf)) memuat limit, SKU, seluruh operasi REST, validasi, retry, Outbox dan integrasi event beserta sumber test dan log hasil aktual.

Lihat [catatan pengujian terpusat](TESTING.md) dan
[panduan demo empat menit](docs/PANDUAN_DEMO.md).

~~~bash
cd ~/rantauan-uts/inventory-service
./vendor/bin/sail artisan test

cd ~/rantauan-uts/reporting-service
./vendor/bin/sail artisan test
~~~

Hasil di bawah adalah arsip CP1. Hasil pemeriksaan CP2 terbaru ada di [panduan CP2](docs/CHECKPOINT_2.md):

- Inventory: 29 passed, 179 assertions.
- Reporting: 7 passed, 14 assertions.
- Spectral: tidak ada error pada kontrak versi dokumentasi 0.4.0 (pemeriksaan 2 November 2026).
- Uji manual: dua subscriber, replay, DLQ dan x-death, UI publish,
  broker mati/pulih, dan urutan tiga event pada satu relay/consumer.

Bukti skenario:

- [Broker mati dan pulih](inventory-service/docs/uji-broker-mati.md)
- [Dead letter queue](inventory-service/docs/uji-dlq.md)
- [Publish langsung dari UI dan duplikat](inventory-service/docs/uji-publish-ui.md)
- [Urutan event](inventory-service/docs/uji-urutan-event.md)

Publish langsung dari UI adalah fixture consumer: tidak mengubah Inventory.
Catatan UJI-001 harus dipisahkan dari rekonsiliasi stok produk Inventory.

Untuk lint dan Swagger, lihat SETUP. Review kontrak oleh anggota lain belum
tercatat; tampilnya Swagger dan lulus lint tidak menggantikan review manusia.

## Kelompok dan pembagian tugas

Kelompok telah menetapkan pembagian tanggung jawab berikut.
Penugasan mencakup CP1, autentikasi/UI CP2, dan dokumentasi proyek akhir.

| Anggota | Tanggung jawab |
|---|---|
| Rekhanur Faidah | Kontrak REST, Inventory, stok dan Outbox |
| Nurul Zahra Fatimah | Analisis data, rancangan Import dan mapping produk |
| Reisya Sahriyatul Fitrri | RabbitMQ, Reporting dan pengujian consumer |
| Eka Putri | Dokumentasi, pengujian API melalui Postman dan persiapan demo |

Anggota kelompok telah memperoleh akses collaborator pada repository.
Setiap anggota menggunakan akun sendiri untuk mencatat perubahan yang dikerjakan.
Akses collaborator berbeda dari bukti instalasi layanan pada komputer anggota.

## Kelengkapan pengumpulan Checkpoint 1

- Dokumen analisis final 7 halaman, Times New Roman dan spasi 1,15.
- Slides presentasi final 21 slide, termasuk identitas anggota dan pembagian tugas.
- Repository kode dengan OpenAPI, kontrak event, feature test dan panduan setup.
- [Collection Postman](docs/postman/Rantauan-Checkpoint1.postman_collection.json) untuk pengujian API.
- Kontrak event telah diselaraskan dengan subscriber Monitoring.
- Uji clone bersih pada komputer yang sama telah berhasil.

PDF dan PPT disiapkan sebagai berkas pengumpulan terpisah. Bagian ini tidak
menyatakan bahwa kedua berkas tersebut sudah diunggah ke repository.

## Persiapan demonstrasi

Gunakan [panduan demo](docs/PANDUAN_DEMO.md), collection Postman dan hasil test.
Siapkan Docker Desktop, terminal Ubuntu, Postman serta RabbitMQ Management.
Gunakan data sintetis dan identitas operasi baru untuk transaksi baru.
Hasil review kontrak anggota lain dan durasi latihan utuh belum dicatat di sini.
Uji instalasi pada komputer anggota lain belum termasuk bukti yang tersedia.

Login, UI kasir dan dashboard pengelolaan admin sudah diimplementasikan.
Channel Service sudah diimplementasikan sebagai layanan ketiga.
Import file otomatis, koneksi API marketplace asli dan deployment cloud/cluster belum diimplementasikan.
Lingkup berikutnya harus mengikuti instruksi dosen yang tersedia; dokumen ini
tidak mengklaim semua ketentuan UAS sudah diketahui atau selesai.

## Privasi

Dataset owner, salinan kerja pseudonim, password, APP_KEY, raw uploads dan log
sensitif tidak disertakan dalam repository atau paket tugas. .gitignore membantu
mencegah penambahan file, tetapi isi file dan riwayat Git tetap perlu diperiksa.
Gunakan transaksi sintetis untuk screenshot, contoh API dan demonstrasi.

## Pembagian halaman dan laporan terbaru

- Kasir :8000: **Penjualan Langsung (POS)** untuk pembeli yang datang ke rumah/toko.
- Channel :8002: pesanan simulasi **Shopee dan TikTok Shop**. Tidak menyediakan form POS kedua.
- Admin :8000/buku-transaksi: filter dan ringkasan POS/Shopee/TikTok, nomor pesanan sumber dan ID checkout.
- Stok tetap satu sumber pada Inventory. Tidak ada persediaan terpisah per channel.
- Asal pesanan dibawa melalui event opsional; data lama tanpa sumber terverifikasi tidak ditebak.
- Setelah pull pembaruan ini, jalankan migrasi pada Inventory dan Reporting, restart consumer Reporting, lalu rebuild Channel.

[Respons uji nyata laporan channel](docs/bukti/channel-reports-e2e-20261214.json) menunjukkan stok 35 → 32 untuk tiga checkout, dan replay tidak memotong ulang.

Relay dan consumer kini aktif sebagai worker Compose (outbox-relay dan reporting-consumer). `sail up -d` menyalakannya; gunakan `sail logs -f outbox-relay` atau `sail logs -f reporting-consumer` untuk demo. Worker merupakan bagian Inventory/Reporting, bukan layanan bisnis baru. Jangan menjalankan salinan manual bila worker sudah aktif.
