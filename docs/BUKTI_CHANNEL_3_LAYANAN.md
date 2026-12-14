# Bukti integrasi tiga layanan — 14 Desember 2026

## Implementasi yang diuji

Tiga aplikasi terpisah: **Channel :8002 (Python 3.13 + SQLite), Inventory :8000 (Laravel + MySQL), Reporting :8001 (Laravel + MySQL)**. RabbitMQ adalah broker di antara Inventory dan Reporting. Seluruh aplikasi berjalan lokal melalui Docker Desktop/Ubuntu WSL. Ini bukan bukti deployment cloud atau integrasi platform marketplace asli.

Pesanan dibuat melalui UI/API channel Shopee, TikTok Shop dan Web Rantauan, lalu diteruskan lewat HTTP ke checkout Inventory. Data channel tidak dimasukkan langsung ke database Inventory atau Reporting.

## Uji end-to-end nyata

SKU **HJB-154**, harga demo Rp120.000, masing-masing pesanan 1 unit.

| Channel | Nomor pesanan sumber | UUID checkout | Stok setelah checkout | Reporting |
|---|---|---|---|---|
| shopee | SHP-E2E-20261214-062718 | fa899930-bb02-4177-9ea2-0b807639f817 | 38 | Tercatat |
| tiktok | TTK-E2E-20261214-062718 | 4f2a87ee-d4cb-4353-9782-380f19de71b6 | 37 | Tercatat |
| web | WEB-E2E-20261214-062718 | a7899588-9659-41e1-9fe2-df05751cc67f | 36 | Tercatat |

Stok sebelum pengujian **39**, sesudah tiga pesanan **36**. Setiap pesanan kemudian dikirim ulang satu kali dengan nomor dan isi yang sama. Semua replay menghasilkan ID yang sama dan tidak memotong stok lagi. Admin memeriksa API jurnal tiap item; ketiganya ditemukan dengan respons 200, complete=true.

Sumber terstruktur: [respons uji tanpa token/kredensial](bukti/channel-e2e-20261214.json). Berkas berisi produk demo, UUID dan hasil API; tidak berisi JWT/password.

## Pemeriksaan keamanan dan kegagalan nyata

| Skenario | Hasil |
|---|---|
| GET pesanan Channel tanpa token | 401 |
| Admin mencoba POST pesanan Channel | 403 |
| Kasir mencoba memeriksa jurnal Reporting lewat Channel | 403 |
| Jumlah produk melebihi stok | 409; status ditolak; stok tidak berubah |
| Kirim ulang pesanan sukses di semua channel | Hasil lama; stok tidak dipotong ulang |

## Pemeriksaan UI

Login kasir, pemilihan SKU dari daftar, tambah item dan tombol kirim diuji melalui browser. Pesanan tambahan `SHP-UI-DEMO-1412` berhasil, stok HJB-154 berubah **36 → 35**. Admin membaca pesanan itu melalui UI dan tombol **Cek Reporting** menampilkan “Semua item sudah tercatat di Reporting”, operation_id item `4148cd44-fd01-4f21-a90e-330b399fb39f`. Pesanan tambahan ini terpisah dari tiga transaksi API pada tabel di atas.

## Pengujian otomatis

- Channel: **24 tes lulus** pada runtime container **Python 3.13.18**, durasi 4,028 detik.
- Cakupan: tiga channel, token/role, isolasi akun, validasi SKU/jumlah, nomor ganda, hash konflik, request bersamaan, stok kurang, persistence, retry ketika offline, respons hilang sesudah commit, dan pemeriksaan jurnal.
- Tes Channel menggunakan database sementara dan fake Inventory/Reporting. Tabel uji nyata di atas merupakan bukti terpisah yang memanggil layanan aplikasi sebenarnya.
- Inventory: **66 tes, 356 assertions lulus** pada 14 Desember 2026 sebelum penambahan Channel. Kode bisnis Inventory tidak diubah oleh penambahan ini.
- Reporting: **16 tes, 39 assertions lulus** pada tanggal yang sama. Kode bisnis Reporting tidak diubah.
- Kontrak Channel disediakan pada [OpenAPI](../channel-service/public/openapi.json). Spectral pada kontrak Channel: **tidak ditemukan error atau warning** (peringatan runtime punycode terpisah dari hasil lint).

## Ketahanan dan batas

Pesanan Channel disimpan pada named volume sendiri. Rebuild/restart container pada pengujian mempertahankan riwayat. Respons ambigu disimpan sebagai menunggu dan dapat diulang dengan UUID checkout yang sama; tidak membuat operasi baru secara otomatis. Inventory adalah sumber kebenaran stok. Reporting bersifat eventual consistency dan membutuhkan relay serta consumer aktif.

Pembaruan berikutnya menambahkan metadata channel ke checkout, event dan jurnal. Bukti terbaru ada pada [uji laporan per channel](bukti/channel-reports-e2e-20261214.json). Dalam uji tambahan, POS serta masing-masing marketplace mengurangi stok HJB-154 dari 35 menjadi 32 dan dapat difilter berdasarkan channel. Penjualan langsung memakai kasir Inventory; halaman Channel menampilkan Shopee/TikTok. Angka pada bagian awal dokumen tetap mencatat pengujian awal sebelum pembaruan laporan. Belum ada pembayaran, data pelanggan, pengiriman, webhook platform asli, impor otomatis atau deployment publik.

## Diagram dan panduan

- [Diagram end-to-end tiga layanan](alur-end-to-end.pdf)
- [Arsitektur terbaru](arsitektur.md)
- [Cara menjalankan dan demo Channel](../channel-service/README.md)

## Pengujian laporan per channel

- Inventory: 71 tes / 383 assertions lulus.
- Reporting: 23 tes lulus pada regresi penuh; tujuh tes laporan terbaru lulus dengan 30 assertions setelah penegasan jumlah pesanan data lama.
- Channel: 24 tes lulus.
- Admin browser: filter Shopee menampilkan tiga catatan Shopee tanpa baris TikTok/POS; logo terlihat pada ringkasan.
- Empat pesanan Channel dari demo awal dilengkapi penandanya berdasarkan kecocokan ID checkout/item; stok, event dan hash inbox tidak diubah. Salinan sebelum rekonsiliasi disimpan lokal di luar Git.

## Worker otomatis

Compose Inventory menyalakan outbox-relay; Compose Reporting menyalakan reporting-consumer dengan restart policy. Uji tanpa perintah relay/consumer manual menunjukkan pesanan SHP-AUTO-20261214-070616 mengurangi stok 32 menjadi 31 dan dicatat Reporting. Waktu observasi 07.06.16 → 07.06.18 WIB adalah satu pengamatan, bukan SLA. [Bukti terstruktur](bukti/channel-automatic-worker-20261214.json).
