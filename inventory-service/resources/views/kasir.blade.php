<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Penjualan — Rantau.an Hijab</title><link rel="icon" href="/brand/rantauan-mark.svg" type="image/svg+xml"><link rel="stylesheet" href="/brand/workspace.css?v=20261220"></head><body>@include('partials.sidebar')<div class="workspace"><header class="topbar"><span class="breadcrumb">Ruang kerja <strong>/ Penjualan</strong></span><span class="store-status">Rantau.an Hijab</span></header><main class="page-content"><div class="page-heading"><div><p class="eyebrow">PENJUALAN</p><h1>Penjualan langsung (POS)</h1><p class="muted">Catat pembelian yang datang ke rumah atau toko. Pesanan Shopee dan TikTok dicatat melalui menu Channel marketplace.</p></div><span class="page-date">Rantau.an · Kasir</span></div><div id="notice" class="notice" role="alert" aria-live="polite" hidden></div><div class="layout"><section class="catalog"><div class="catalog-toolbar"><div><h2>Koleksi Rantau.an</h2><small id="product-count">Memuat katalog…</small></div><button id="open-add-product" type="button" hidden>+ Tambah produk</button><button id="refresh" class="secondary" type="button">↻ Perbarui stok</button></div><label class="search-wrap"><span style="position:absolute;clip:rect(0,0,0,0)">Cari nama atau SKU</span><input id="search" type="search" placeholder="Cari koleksi, warna, atau SKU…" aria-label="Cari nama atau SKU"></label><div class="category-tabs" aria-label="Kategori produk"><button data-category="Semua" aria-pressed="true" type="button">Semua koleksi</button><button data-category="Hijab" aria-pressed="false" type="button">Hijab</button><button data-category="Pashmina" aria-pressed="false" type="button">Pashmina</button><button data-category="Busana" aria-pressed="false" type="button">Busana</button><button data-category="Aksesori" aria-pressed="false" type="button">Aksesori</button></div><div id="products" class="products" aria-live="polite"><p class="empty-products">Memuat produk…</p></div></section>
<section class="panel checkout">
    <div class="checkout-heading">
        <div>
            <h2>Keranjang belanja</h2>
            <small id="cart-count">0 jenis · 0 unit</small>
        </div>
        <span class="checkout-icon" aria-hidden="true">▧</span>
    </div>

    <p id="cart-empty" class="order-placeholder">
        Keranjang masih kosong.<br>
        Klik produk untuk menambahkannya.
    </p>

    <div id="cart-items" class="cart-items"></div>

    <form id="sale-form">
        <div class="summary">
            <span>Total pembayaran</span>
            <strong id="total">Rp0</strong>
        </div>

        <button id="sell" type="submit" disabled>
            Checkout
        </button>

        <button id="clear-cart"
                class="secondary cart-clear"
                type="button"
                disabled>
            Kosongkan keranjang
        </button>

        <p class="order-note">
            Periksa produk dan jumlah sebelum checkout.
        </p>
    </form>

    <div id="receipt" role="status" aria-live="polite"></div>
</section>
</div>
        <section id="admin-tools" class="panel admin" hidden>
            <h2>Tambah koleksi baru</h2>
            <p class="muted">Untuk menambah stok barang yang sudah ada, klik Restok pada kartu produk.</p>
            <div class="admin-grid">


            </div>
        </section>
</main></div>

<dialog id="add-product-dialog" class="product-dialog"><form id="add-form">
                    <h2>Tambah produk</h2>
                    <label for="new-sku">SKU</label><input id="new-sku" name="sku" pattern="[A-Z]{3}-[0-9]{3}" placeholder="HJB-002" required>
                    <label for="new-name">Nama produk</label><input id="new-name" name="nama" maxlength="255" required>
                    <label for="new-variation">Warna / ukuran / keterangan</label><input id="new-variation" name="variasi" maxlength="255" placeholder="Contoh: Black, ukuran 200 × 75 cm">
                    <label for="new-price">Harga (Rp)</label><input id="new-price" name="harga" type="number" min="0" step="1" required>
                    <label for="new-stock">Stok awal</label><input id="new-stock" name="stok" type="number" min="0" step="1" value="0" required>
                    <div class="product-actions"><button type="submit">Tambah produk</button><button type="button" id="close-add-product" class="secondary">Batal</button></div>
                </form></dialog><dialog id="restock-dialog" class="product-dialog"><form id="restock-form">
                    <h2>Restok produk</h2>
                    <p id="restock-product-name" class="restock-label"></p><select id="restock-sku" required hidden aria-label="SKU produk yang dipilih"></select>
                    <label for="restock-qty">Jumlah tambahan</label><input id="restock-qty" type="number" min="1" step="1" value="1" required>
                    <div class="product-actions"><button type="submit">Simpan restok</button><button type="button" id="close-restock" class="secondary">Batal</button></div>
                </form></dialog><dialog id="edit-product-dialog" class="product-dialog">
    <form id="edit-product-form">
        <h2>Edit produk</h2>
        <p id="edit-product-code" class="muted"></p>
        <label for="edit-product-name">Nama produk</label>
        <input id="edit-product-name" name="nama" maxlength="255" required>
        <label for="edit-product-variation">Warna / ukuran / keterangan</label>
        <input id="edit-product-variation" name="variasi" maxlength="255">
        <label for="edit-product-price">Harga (Rp)</label>
        <input id="edit-product-price" name="harga" type="number" min="0" step="1" required>
        <p class="muted">SKU tetap. Untuk menambah stok, gunakan form restok.</p>
        <p id="edit-product-feedback" class="notice" role="alert" hidden></p>
        <div class="product-actions">
            <button type="submit">Simpan perubahan</button>
            <button id="cancel-edit-product" type="button" class="secondary">Batal</button>
        </div>
    </form>
</dialog>
<script src="/js/keranjang.js?v=20261220"></script>
</body></html>
