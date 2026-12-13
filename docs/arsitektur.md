# Arsitektur Proyek Rantau.an Hijab

Diperbarui 14 Desember 2026. **Tiga layanan aplikasi sudah tersedia: Channel, Inventory dan Reporting.** Masing-masing memiliki proses/container dan database sendiri. RabbitMQ adalah broker tambahan, bukan salah satu dari tiga layanan bisnis.

```mermaid
flowchart TB
    U["UI Channel: Shopee / TikTok Shop / Web Rantauan"] --> C["Channel Service :8002 — berjalan"]
    C --> D0[("SQLite Channel: pesanan, channel, status, ID checkout")]
    C -->|"REST + Bearer JWT: checkout / katalog"| I["Inventory Service :8000 — berjalan"]
    C -->|"Login dan validasi identitas"| I
    A["UI kasir / admin Inventory"] --> I
    I --> D1[("MySQL Inventory: produk, user, checkout, operasi, Outbox")]
    D1 --> R["Relay Outbox — bagian Inventory"]
    R -->|"AMQP: StokDisesuaikan"| E["RabbitMQ: rantauan.events"]
    E -->|"queue reporting.penjualan"| S["Reporting Service :8001 — berjalan"]
    S --> D2[("MySQL Reporting: inbox dan jurnal")]
    S -->|"Validasi token melalui auth/me"| I
    C -->|"Admin cek jurnal per operation_id"| S
    E -->|"monitoring.stok"| N["Command Monitoring — bagian Reporting"]
    S -.->|"Pesan invalid: reject tanpa requeue"| X["RabbitMQ: rantauan.dlx → DLQ"]
    M["API marketplace asli / Import Service: rencana"] -.-> C
```

## Alur satu pesanan

1. Kasir memilih channel dan membuat pesanan simulasi pada UI port 8002. Channel menyimpan nomor sumber dan UUID checkout sebelum memanggil Inventory.
2. Inventory memeriksa token, role, produk dan stok. Seluruh item disimpan secara atomik dengan checkout, operasi stok dan Outbox.
3. Respons checkout disimpan kembali di database Channel. Request ulang dengan nomor dan isi yang sama memakai UUID checkout yang sama; nomor sama dengan isi berbeda ditolak.
4. Relay menerbitkan event ke RabbitMQ. Consumer Reporting melakukan deduplikasi melalui inbox dan menyimpan jurnal per item sebelum ACK.
5. Admin dapat membaca buku transaksi di UI Inventory, atau memeriksa penerimaan setiap item pada UI Channel melalui API Reporting.

## Batas komponen dan implementasi

- REST Channel ke Inventory/Reporting dan jalur event melalui RabbitMQ benar-benar dijalankan. Ketiga database tidak dibaca silang secara langsung.
- Login/JWT berada pada modul Inventory; Channel dan Reporting memvalidasi identitas melalui API Inventory. Tidak ada auth server terpisah yang baru dibuat.
- Shopee, TikTok Shop dan Web merupakan asal pesanan dalam Channel Service. Pemesanan dilakukan pada UI/API simulasi; belum terhubung ke API platform asli atau Seller Center.
- Data channel dan nomor pesanan sumber disimpan pada Channel. Reporting masih mencatat jurnal kuantitas per item tanpa kolom channel; relasi ditelusuri melalui operation_id item pada hasil checkout.
- Katalog demo memakai nama, variasi dan harga dari ekspor produk, sedangkan stok adalah simulasi. File pelanggan/pesanan mentah tidak disimpan di Git.
- Monitoring adalah command dalam Reporting; Outbox dan relay bagian Inventory. Keduanya tidak dihitung sebagai layanan aplikasi tersendiri.
- Uji nyata tiga channel dan hasil pengujian dicatat pada [bukti integrasi tiga layanan](BUKTI_CHANNEL_3_LAYANAN.md).
