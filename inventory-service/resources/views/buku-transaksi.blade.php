<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buku transaksi — Rantau.an Hijab</title>
    <link rel="icon" href="/brand/rantauan-mark.svg" type="image/svg+xml"><link rel="stylesheet" href="/brand/workspace.css?v=20261220">
</head>
<body>
    @include('partials.sidebar')<div class="workspace"><header class="topbar"><span class="breadcrumb">Ruang kerja <strong>/ Buku transaksi</strong></span><span class="store-status">Rantau.an Hijab</span></header><main class="page-content">
        <p class="eyebrow">CATATAN PENJUALAN</p><h1>Laporan penjualan semua channel</h1>
        <p class="muted">Pantau penjualan langsung (POS), Shopee, dan TikTok Shop. Semua channel mengurangi persediaan Inventory yang sama.</p>
        <div id="notice" class="notice" role="alert" aria-live="polite" hidden></div>
        <div id="ledger" hidden>
            <section class="panel" aria-label="Filter transaksi">
                <div class="channel-tabs" role="group" aria-label="Asal penjualan"><button type="button" data-source="" aria-pressed="true">Semua penjualan</button><button type="button" data-source="web" aria-pressed="false">POS / langsung</button><button type="button" data-source="shopee" aria-pressed="false">Shopee</button><button type="button" data-source="tiktok" aria-pressed="false">TikTok Shop</button><button type="button" data-source="legacy" aria-pressed="false">Data lama</button></div><form id="filters" class="filters">
                    <label for="from">Dari tanggal<input id="from" type="date" name="dari"></label>
                    <label for="until">Sampai tanggal<input id="until" type="date" name="sampai"></label>
                    <label for="sku">SKU<input id="sku" name="sku" pattern="[A-Z]{3}-[0-9]{3}" placeholder="HJB-001"></label>
                    <input id="channel" name="channel" type="hidden" value="">
                    <button type="submit">Terapkan filter</button>
                    <button id="reset" type="button" class="secondary">Reset</button>
                </form>
                <p class="muted" style="font-size:12px;margin-bottom:0">Tanggal dan waktu menggunakan WIB (Asia/Jakarta).</p>
            </section>
            <div class="stats">
                <div class="stat"><span>Baris item dalam filter</span><strong id="count">—</strong></div>
                <div class="stat"><span>Total unit terjual dalam filter</span><strong id="units">—</strong></div>
            </div>
            <div id="channel-summary" class="stats" aria-label="Ringkasan per channel"></div>
            <p class="muted" style="font-size:12px">Ringkasan mengikuti filter tanggal, SKU, dan channel. Satu pesanan dapat berisi beberapa baris item. Data lama tanpa penanda ditampilkan terpisah.</p>
            <section class="panel" aria-label="Daftar transaksi">
                <div style="display:flex;gap:20px;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap">
                    <h2 style="margin:0">Riwayat penjualan</h2><button id="refresh" class="secondary" type="button">Perbarui data</button>
                </div>
                <div class="table-wrap"><table>
                    <thead><tr><th>Waktu (WIB)</th><th>Channel</th><th>Nomor pesanan sumber</th><th>SKU</th><th class="number">Jumlah</th><th>Nomor transaksi</th><th>Detail</th></tr></thead>
                    <tbody id="rows"><tr><td colspan="7">Memuat transaksi…</td></tr></tbody>
                </table></div>
                <div class="pagination"><button id="previous" class="secondary" type="button">Sebelumnya</button><span id="page" aria-live="polite"></span><button id="next" class="secondary" type="button">Berikutnya</button></div>
            </section>
        </div>
        <dialog id="detail-dialog" aria-labelledby="detail-title">
            <h2 id="detail-title">Detail transaksi</h2>
            <p id="detail-error" class="muted" role="alert"></p>
            <dl id="detail-fields"></dl>
            <button id="close-detail" class="secondary" type="button">Tutup</button>
        </dialog>
    </main></div>
    <script>
        const reportBase = @json(config('integrasi.reporting_api_url'));
        const tokenKey = 'rantauan.access_token';
        const channelLabels = {web:'Penjualan Langsung (POS)',shopee:'Shopee',tiktok:'TikTok Shop'};
        const byId = id => document.getElementById(id);
        const formatDate = value => new Intl.DateTimeFormat('id-ID', { dateStyle:'medium', timeStyle:'short', timeZone:'Asia/Jakarta' }).format(new Date(value));
        let page = 1;
        let lastPage = 1;
        let requestId = 0;
        let busy = false;

        function notify(text) { byId('notice').textContent = text; byId('notice').hidden = !text; }

        function returnToLogin() {
            sessionStorage.removeItem(tokenKey);
            sessionStorage.setItem('rantauan.after_login', '/buku-transaksi');
            location.assign('/login');
        }

        async function getJson(url) {
            const response = await fetch(url, { headers: { 'Accept':'application/json', 'Authorization':'Bearer ' + (sessionStorage.getItem(tokenKey) || '') } });
            let body;
            try { body = await response.json(); } catch { body = {}; }
            if (response.status === 401) { returnToLogin(); throw new Error('Sesi berakhir. Silakan masuk kembali.'); }
            if (!response.ok) throw Object.assign(new Error(body.detail || body.message || 'Data belum dapat dimuat. Coba lagi.'), { status:response.status });
            return body;
        }

        function buttons() {
            byId('previous').disabled = busy || page <= 1;
            byId('next').disabled = busy || page >= lastPage;
            byId('refresh').disabled = busy;
        }

        async function load() {
            const id = ++requestId; busy = true; buttons(); notify('');
            const params = new URLSearchParams({page:String(page)});
            const from = byId('from').value; const until = byId('until').value;
            if (from && until && from > until) { notify('Tanggal akhir harus sama dengan atau setelah tanggal awal.'); busy = false; buttons(); return; }
            if (from) params.set('dari', from);
            if (until) params.set('sampai', until);
            if (byId('sku').value.trim()) params.set('sku', byId('sku').value.trim());
            if (byId('channel').value) params.set('channel', byId('channel').value);
            try {
                const result = await getJson(reportBase.replace(/\/$/, '') + '/transaksi?' + params);
                if (id !== requestId) return;
                const rows = byId('rows'); rows.replaceChildren();
                byId('count').textContent = result.meta.total;
                byId('units').textContent = result.meta.jumlah_terjual;
                const summary=byId('channel-summary'); summary.replaceChildren();
                for (const item of result.meta.per_channel || []) {
                    if (item.channel === 'legacy' && !item.baris_item) continue;
                    const card=document.createElement('div'); card.className='stat';
                    const label=document.createElement('span'); label.textContent=item.label;
                    const total=document.createElement('strong'); total.textContent=item.jumlah_terjual+' unit';
                    const count=document.createElement('small'); count.textContent=item.channel === 'legacy' ? item.baris_item+' baris lama · jumlah pesanan belum diketahui' : item.jumlah_pesanan+' pesanan · '+item.baris_item+' baris item';
                    if (item.channel === 'shopee' || item.channel === 'tiktok') { const logo=document.createElement('img'); logo.src='/brand/'+item.channel+'.png'; logo.alt='Logo '+item.label; logo.style='width:38px;height:38px;object-fit:contain;margin-bottom:8px;display:block'; card.append(logo); }
                    card.append(label,total,count); summary.append(card);
                }
                lastPage = result.meta.last_page;
                byId('page').textContent = 'Halaman ' + page + ' dari ' + lastPage;
                if (!result.data.length) { const row = rows.insertRow(); const cell = row.insertCell(); cell.colSpan = 7; cell.textContent = 'Belum ada transaksi untuk filter ini. Coba ubah filter atau perbarui setelah transaksi diproses.'; }
                for (const item of result.data) {
                    const row = rows.insertRow();
                    row.insertCell().textContent = formatDate(item.terjadi_pada);
                    row.insertCell().textContent = channelLabels[item.channel] || 'Data lama';
                    row.insertCell().textContent = item.channel_reference || '—';
                    row.insertCell().textContent = item.sku;
                    const quantity = row.insertCell(); quantity.className='number'; quantity.textContent=item.jumlah;
                    const operation = row.insertCell(); operation.textContent=item.operation_id; operation.style='font-size:12px;overflow-wrap:anywhere;max-width:235px';
                    const action = row.insertCell(); const button = document.createElement('button');
                    button.className='detail'; button.type='button'; button.textContent='Lihat detail';
                    button.setAttribute('aria-label', 'Lihat detail ' + item.operation_id);
                    button.addEventListener('click', () => detail(item.operation_id)); action.append(button);
                }
            } catch (error) {
                if (id !== requestId) return;
                notify(error instanceof TypeError ? 'Tidak dapat menghubungi Reporting. Pastikan layanan Reporting menyala, lalu klik Perbarui data.' : error.message);
                byId('channel-summary').replaceChildren(); byId('rows').replaceChildren(); byId('count').textContent='—'; byId('units').textContent='—'; byId('page').textContent='';
                if (error.status === 403) byId('ledger').hidden=true;
            } finally { if (id === requestId) { busy=false; buttons(); } }
        }

        async function detail(operationId) {
            byId('detail-fields').replaceChildren(); byId('detail-error').textContent='Memuat detail…';
            byId('detail-dialog').showModal();
            try {
                const result = await getJson(reportBase.replace(/\/$/, '') + '/transaksi/' + encodeURIComponent(operationId));
                const item = result.data; byId('detail-error').textContent='';
                for (const [label, value] of [
                    ['Channel',channelLabels[item.channel] || 'Data lama tanpa penanda'], ['Nomor pesanan sumber',item.channel_reference || '—'],
                    ['Nomor checkout',item.checkout_id || '—'], ['Nomor transaksi item',item.operation_id], ['SKU produk',item.sku], ['Jumlah terjual',item.jumlah],
                    ['Waktu penjualan',formatDate(item.terjadi_pada) + ' WIB'], ['Dicatat Reporting',formatDate(item.dicatat_pada) + ' WIB'], ['ID event',item.message_id],
                ]) { const term=document.createElement('dt'); term.textContent=label; const description=document.createElement('dd'); description.textContent=value; byId('detail-fields').append(term,description); }
            } catch (error) { byId('detail-error').textContent=error instanceof TypeError ? 'Tidak dapat menghubungi Reporting. Tutup lalu coba lagi.' : error.message; }
        }

        document.querySelectorAll('[data-source]').forEach(b=>b.addEventListener('click',()=>{byId('channel').value=b.dataset.source;document.querySelectorAll('[data-source]').forEach(t=>t.setAttribute('aria-pressed',String(t===b)));page=1;load();}));
        byId('close-detail').addEventListener('click', () => byId('detail-dialog').close());
        byId('filters').addEventListener('submit', event => { event.preventDefault(); page=1; load(); });
        byId('reset').addEventListener('click', () => { HTMLFormElement.prototype.reset.call(byId('filters')); byId('channel').value='';document.querySelectorAll('[data-source]').forEach(t=>t.setAttribute('aria-pressed',String(t.dataset.source===''))); page=1; load(); });
        byId('refresh').addEventListener('click', load);
        byId('previous').addEventListener('click', () => { if (page > 1) { page--; load(); } });
        byId('next').addEventListener('click', () => { if (page < lastPage) { page++; load(); } });
        byId('logout').addEventListener('click', async () => {
            byId('logout').disabled=true;
            try {
                const response=await fetch('/api/v1/auth/logout', {method:'POST',headers:{'Accept':'application/json','Authorization':'Bearer ' + (sessionStorage.getItem(tokenKey) || '')}});
                if (!response.ok && response.status !== 401) throw new Error('Logout belum berhasil. Coba lagi.');
                sessionStorage.removeItem(tokenKey); location.assign('/login');
            } catch (error) { notify(error.message); byId('logout').disabled=false; }
        });

        async function start() {
            if (!sessionStorage.getItem(tokenKey)) { returnToLogin(); return; }
            try {
                const result=await getJson('/api/v1/auth/me'); byId('identity').textContent=result.data.name;
                if (result.data.role !== 'admin') { notify('Buku transaksi hanya dapat diakses oleh admin atau pemilik. Gunakan menu Transaksi penjualan untuk kembali.'); return; }
                const productMenu=document.querySelector('.side-nav a[href="/kasir"]');
                if (productMenu) productMenu.innerHTML='<span aria-hidden="true">▦</span> Produk & stok';
                byId('ledger').hidden=false;
                byId('ledger-link').hidden=false;
                byId('role').textContent='Admin / pemilik';
                await load();
            } catch (error) { notify(error.message); }
        }
        start();
    </script>
</body>
</html>
