<aside class="sidebar">
    @include('partials.brand')
    <div class="sidebar-label">RUANG KERJA</div>
    <nav class="side-nav" aria-label="Menu utama">
        <a href="/kasir" class="{{ request()->is('kasir') ? 'active' : '' }}"><span aria-hidden="true">▦</span> Penjualan langsung <span class="nav-arrow">›</span></a>
        <a id="ledger-link" href="/buku-transaksi" class="{{ request()->is('buku-transaksi') ? 'active' : '' }}" hidden><span aria-hidden="true">▤</span> Buku transaksi <span class="nav-arrow">›</span></a>
        <a href="http://localhost:8002" target="_blank" rel="noopener"><span aria-hidden="true">↗</span> Channel marketplace</a>
    </nav>
    <div class="sidebar-bottom"><div class="profile"><span class="avatar" aria-hidden="true">R</span><div><strong id="identity">Memeriksa akun…</strong><small id="role">Rantau.an Hijab</small></div></div><button id="logout" class="logout-button" type="button"><span aria-hidden="true">↪</span> Keluar dari akun</button></div>
</aside>