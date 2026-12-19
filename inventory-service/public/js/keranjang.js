(() => {
    const tokenKey = 'rantauan.access_token';
    const byId = id => document.getElementById(id);
    const money = value => new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);

    let canCheckout = false;
    let canManage = false;
    let products = [];
    let cart = [];
    let category = 'Semua';
    let busy = false;
    let pending = null;
    let cartKey = '';
    let pendingKey = '';

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function notify(text, success = false) {
        byId('notice').textContent = text;
        byId('notice').hidden = !text;
        byId('notice').classList.toggle('success', success);
    }

    function save() {
        sessionStorage.setItem(cartKey, JSON.stringify(cart));

        if (pending) {
            sessionStorage.setItem(pendingKey, JSON.stringify(pending));
        } else {
            sessionStorage.removeItem(pendingKey);
        }
    }

    function restore(key, fallback) {
        try {
            return JSON.parse(sessionStorage.getItem(key)) || fallback;
        } catch {
            return fallback;
        }
    }

    async function api(path, options = {}) {
        const response = await fetch('/api/v1/' + path, {
            ...options,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                Authorization: 'Bearer ' +
                    (sessionStorage.getItem(tokenKey) || ''),
            },
        });

        if (response.status === 204) return {};

        let body = {};

        try {
            body = await response.json();
        } catch {
            throw new Error('Respons layanan tidak dapat dibaca.');
        }

        if (response.status === 401) {
            sessionStorage.removeItem(tokenKey);
            sessionStorage.setItem('rantauan.after_login', '/kasir');
            location.assign('/login');

            throw Object.assign(
                new Error('Sesi berakhir. Silakan masuk kembali.'),
                { status: 401 }
            );
        }

        if (!response.ok) {
            const errors = body.errors
                ? Object.values(body.errors).flat().join(' ')
                : '';

            throw Object.assign(
                new Error(errors || body.detail ||
                    body.message || 'Permintaan gagal.'),
                { status: response.status }
            );
        }

        return body;
    }

    function categoryOf(product) {
        const name = product.nama.toLowerCase();

        if (/tuni[kc]|shirt|kemeja/.test(name)) return 'Busana';
        if (/ciput|scrunchie|inner hijab/.test(name)) return 'Aksesori';
        if (/pashmina/.test(name)) return 'Pashmina';

        return 'Hijab';
    }

    function addProduct(product) {
        if (!canCheckout || busy || pending) return;

        if (!product.stok_terverifikasi || product.stok < 1) {
            notify('Produk belum memiliki stok yang tersedia.');
            return;
        }

        const item = cart.find(row => row.sku === product.sku);

        if (item) {
            item.jumlah = Math.min(1000, item.jumlah + 1);
        } else {
            if (cart.length >= 50) {
                notify('Maksimal 50 jenis produk per checkout.');
                return;
            }

            cart.push({ sku: product.sku, jumlah: 1 });
        }

        notify('');
        byId('receipt').replaceChildren();
        save();
        renderCart();
        renderProducts();
    }

    function renderProducts() {
        const query = byId('search').value.toLowerCase();
        const list = byId('products');
        list.replaceChildren();

        const filtered = products.filter(product => {
            const text = [
                product.nama,
                product.variasi || '',
                product.sku,
            ].join(' ').toLowerCase();

            return text.includes(query) &&
                (category === 'Semua' ||
                    categoryOf(product) === category);
        });

        byId('product-count').textContent =
            filtered.length + ' produk' +
            (products.some(product => product.stok_simulasi)
                ? ' · stok demo'
                : '');

        if (!filtered.length) {
            list.append(element(
                'p',
                'empty-products',
                'Tidak ada produk yang cocok.'
            ));
        }

        for (const product of filtered) {
            const button = element('button', 'product');
            button.type = 'button';
            button.title = product.nama;
            button.disabled = !canCheckout || busy || Boolean(pending);

            const selected = cart.find(
                item => item.sku === product.sku
            );

            button.setAttribute(
                'aria-pressed',
                String(Boolean(selected))
            );

            const top = element('span', 'product-top');
            top.append(
                element('span', 'category-pill', categoryOf(product)),
                element('span', 'product-sku', product.sku)
            );

            const bottom = element('span', 'product-footer');
            const stockText = !product.stok_terverifikasi
                ? 'Stok belum diisi'
                : (product.stok_simulasi ? 'Stok demo ' : 'Stok ') +
                    product.stok;

            bottom.append(
                element('span', 'price', money(product.harga)),
                element('span', 'stock-badge', stockText)
            );

            button.append(
                top,
                element('span', 'product-title', product.nama),
                element('span', 'product-variation',
                    product.variasi || ''),
                bottom,
                element('span', 'cart-add-label',
                    selected
                        ? selected.jumlah + ' di keranjang · Tambah lagi +'
                        : 'Tambah ke keranjang +')
            );

            button.addEventListener('click', () => addProduct(product));
            if (canManage) {
                const card = element('article', 'admin-product-card');
                const actions = element('div', 'product-actions');
                const edit = element('button', 'secondary', 'Edit produk');
                const deactivate = element('button', 'secondary danger-action', 'Nonaktifkan');
                edit.type = deactivate.type = 'button';
                edit.addEventListener('click', () => openProductEditor(product));
                deactivate.addEventListener('click', () => deactivateProduct(product, deactivate));
                const restock = element('button', 'restock-action', '+ Restok');
                restock.type='button';restock.addEventListener('click',()=>{byId('restock-sku').value=product.sku;byId('restock-product-name').textContent=product.sku+' — '+product.nama+' · Stok saat ini '+product.stok;byId('restock-qty').value='1';byId('restock-dialog').showModal();});
                actions.append(restock, edit, deactivate);
                card.append(button, actions);
                list.append(card);
            } else {
                list.append(button);
            }
        }
    }

    function changeQuantity(sku, quantity) {
        if (!canCheckout || busy || pending) return;

        if (!Number.isInteger(quantity) ||
            quantity < 1 || quantity > 1000) {
            notify('Jumlah harus antara 1 dan 1000.');
            renderCart();
            return;
        }

        const item = cart.find(row => row.sku === sku);
        if (!item) return;

        item.jumlah = quantity;
        save();
        renderCart();
        renderProducts();
    }

    function renderCart() {
        const list = byId('cart-items');
        list.replaceChildren();

        let total = 0;
        let units = 0;
        let missing = false;

        for (const item of cart) {
            const product = products.find(
                row => row.sku === item.sku
            );

            units += item.jumlah;

            if (!product) missing = true;

            const row = element('div', 'cart-row');
            row.append(
                element('strong', 'cart-item-name',
                    product?.nama || item.sku),
                element('small', 'cart-item-variation',
                    product?.variasi || '')
            );

            const bottom = element('div', 'cart-item-bottom');
            const controls = element('div', 'quantity-control');

            const minus = element('button', '', '−');
            minus.type = 'button';
            minus.disabled = busy || Boolean(pending) ||
                item.jumlah <= 1;
            minus.setAttribute('aria-label', 'Kurangi ' + item.sku);
            minus.addEventListener('click', () =>
                changeQuantity(item.sku, item.jumlah - 1));

            const input = element('input');
            input.type = 'number';
            input.min = '1';
            input.max = '1000';
            input.step = '1';
            input.value = item.jumlah;
            input.disabled = busy || Boolean(pending);
            input.setAttribute('aria-label', 'Jumlah ' + item.sku);
            input.addEventListener('change', () =>
                changeQuantity(item.sku, Number(input.value)));

            const plus = element('button', '', '+');
            plus.type = 'button';
            plus.disabled = busy || Boolean(pending) ||
                item.jumlah >= 1000;
            plus.setAttribute('aria-label', 'Tambah ' + item.sku);
            plus.addEventListener('click', () =>
                changeQuantity(item.sku, item.jumlah + 1));

            controls.append(minus, input, plus);

            const subtotal = product
                ? product.harga * item.jumlah
                : 0;

            total += subtotal;

            bottom.append(
                controls,
                element('strong', '', product
                    ? money(subtotal)
                    : 'Tidak tersedia')
            );

            const remove = element('button', 'cart-remove', 'Hapus');
            remove.type = 'button';
            remove.disabled = busy || Boolean(pending);
            remove.addEventListener('click', () => {
                cart = cart.filter(row => row.sku !== item.sku);
                save();
                renderCart();
                renderProducts();
            });

            row.append(bottom, remove);
            list.append(row);
        }

        byId('cart-empty').hidden = cart.length > 0;
        byId('cart-count').textContent =
            cart.length + ' jenis · ' + units + ' unit';
        byId('total').textContent = money(total);
        byId('clear-cart').disabled =
            busy || Boolean(pending) || cart.length === 0;

        byId('sell').disabled = !canCheckout || busy ||
            (!pending && (cart.length === 0 || missing));

        byId('sell').textContent = busy
            ? 'Memproses checkout…'
            : pending
                ? 'Periksa / ulangi checkout'
                : 'Checkout ' + money(total);
    }

    async function loadProducts() {
        const result = await api('produk');
        products = result.data;

        const select = byId('restock-sku');
        const previous = select.value;
        select.replaceChildren();
        const placeholder = element('option', '', 'Pilih SKU — nama produk');
        placeholder.value = '';
        placeholder.disabled = true;
        placeholder.selected = true;
        select.append(placeholder);

        for (const product of products) {
            const option = element('option', '',
                product.sku + ' — ' + product.nama +
                (product.variasi ? ' · ' + product.variasi : ''));

            option.value = product.sku;
            select.append(option);
        }

        if (products.some(product => product.sku === previous)) {
            select.value = previous;
        }

        renderProducts();
        renderCart();
    }

    byId('search').addEventListener('input', renderProducts);

    document.querySelectorAll('[data-category]').forEach(button => {
        button.addEventListener('click', () => {
            category = button.dataset.category;

            document.querySelectorAll('[data-category]').forEach(
                tab => tab.setAttribute(
                    'aria-pressed',
                    String(tab === button)
                )
            );

            renderProducts();
        });
    });

    byId('refresh').addEventListener('click', () =>
        loadProducts().catch(error => notify(error.message)));

    byId('clear-cart').addEventListener('click', () => {
        if (!canCheckout || busy || pending) return;
        cart = [];
        save();
        renderCart();
        renderProducts();
    });

    byId('sale-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (!canCheckout || busy || (!pending && cart.length === 0)) return;

        if (!pending) {
            pending = {
                operation_id: crypto.randomUUID(),
                items: cart.map(item => ({
                    sku: item.sku,
                    jumlah: item.jumlah,
                })),
            };
            save();
        }

        busy = true;
        notify('');
        renderCart();
        renderProducts();

        try {
            const result = await api('checkout', {
                method: 'POST',
                body: JSON.stringify(pending),
            });

            const receipt = byId('receipt');
            receipt.replaceChildren();

            receipt.append(element(
                'strong', '', 'Checkout berhasil'
            ));

            for (const item of result.data.items) {
                receipt.append(element(
                    'div', '',
                    item.nama + ' × ' + item.jumlah +
                    ' — ' + money(item.subtotal)
                ));
            }

            receipt.append(
                element('div', '',
                    'Total: ' + money(result.data.total)),
                element('div', '',
                    'Nomor checkout: ' + result.data.operation_id)
            );

            cart = [];
            pending = null;
            save();

            notify(
                'Seluruh produk berhasil diproses dalam satu checkout.',
                true
            );

            await loadProducts().catch(() => {
                notify(
                    'Checkout berhasil. Klik Perbarui stok untuk memperbarui katalog.',
                    true
                );
            });
        } catch (error) {
            if (error.status >= 400 &&
                error.status < 500 &&
                ![401, 408, 429].includes(error.status)) {
                pending = null;
                save();
                notify(error.message);
                await loadProducts().catch(() => {});
            } else {
                notify(
                    error.status === 401
                        ? error.message
                        : 'Hasil checkout belum dapat dipastikan. Tekan ulangi untuk memeriksa checkout yang sama tanpa memotong stok dua kali.'
                );
            }
        } finally {
            busy = false;
            renderCart();
            renderProducts();
        }
    });

    byId('logout').addEventListener('click', async () => {
        if (busy) return;

        if (canCheckout && pending) {
            notify('Periksa checkout tertunda sebelum keluar.');
            return;
        }

        byId('logout').disabled = true;

        try {
            await api('auth/logout', {
                method: 'POST',
                body: '{}',
            });

            sessionStorage.removeItem(tokenKey);
            location.assign('/login');
        } catch (error) {
            notify(error.message);
            byId('logout').disabled = false;
        }
    });

    byId('add-form').addEventListener('submit', async event => {
        event.preventDefault();

        const form = event.currentTarget;
        const button = form.querySelector('button');
        button.disabled = true;

        try {
            await api('produk', {
                method: 'POST',
                body: JSON.stringify({
                    sku: form.sku.value.trim(),
                    nama: form.nama.value.trim(),
                    variasi: form.variasi.value.trim() || null,
                    harga: Number(form.harga.value),
                    stok: Number(form.stok.value),
                }),
            });

            form.reset();byId('add-product-dialog').close();
            await refreshAfterWrite('Produk berhasil ditambahkan.');
        } catch (error) {
            notify(error.message);
        } finally {
            button.disabled = false;
        }
    });

    byId('open-add-product').addEventListener('click',()=>byId('add-product-dialog').showModal());
    byId('close-add-product').addEventListener('click',()=>byId('add-product-dialog').close());
    let restockPending = null;
    byId('close-restock').addEventListener('click',()=>byId('restock-dialog').close());

    byId('restock-form').addEventListener('submit', async event => {
        event.preventDefault();

        const button = event.currentTarget.querySelector('button');
        button.disabled = true;

        if (!restockPending) {
            restockPending = {
                sku: byId('restock-sku').value,
                operation_id: crypto.randomUUID(),
                perubahan: Number(byId('restock-qty').value),
                alasan: 'restok',
            };
        }

        try {
            await api(
                'produk/' + encodeURIComponent(restockPending.sku) +
                    '/penyesuaian-stok',
                {
                    method: 'POST',
                    body: JSON.stringify({
                        operation_id: restockPending.operation_id,
                        perubahan: restockPending.perubahan,
                        alasan: restockPending.alasan,
                    }),
                }
            );

            restockPending = null;
            byId('restock-dialog').close();
            byId('restock-form').reset();
            byId('restock-qty').value = '';
            await refreshAfterWrite('Restok berhasil disimpan.');
            byId('restock-sku').value = '';
        } catch (error) {
            if (error.status >= 400 &&
                error.status < 500 &&
                ![401, 408, 429].includes(error.status)) {
                restockPending = null;
            }

            notify(error.message);
        } finally {
            button.disabled = false;
        }
    });


    let editingSku = '';
    let editorBusy = false;

    function openProductEditor(product) {
        if (!canManage) return;
        editingSku = product.sku;
        byId('edit-product-code').textContent = 'SKU: ' + product.sku;
        byId('edit-product-name').value = product.nama;
        byId('edit-product-variation').value = product.variasi || '';
        byId('edit-product-price').value = product.harga;
        byId('edit-product-feedback').hidden = true;
        byId('edit-product-dialog').showModal();
    }

    async function refreshAfterWrite(message) {
        notify(message, true);
        try {
            await loadProducts();
        } catch (error) {
            notify(message + ' Katalog belum diperbarui. Klik Perbarui stok.', true);
        }
    }

    byId('cancel-edit-product').addEventListener('click', () => {
        if (!editorBusy) byId('edit-product-dialog').close();
    });

    byId('edit-product-dialog').addEventListener('cancel', event => {
        if (editorBusy) event.preventDefault();
    });

    byId('edit-product-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (!canManage || editorBusy) return;
        const form = event.currentTarget;
        editorBusy = true;
        for (const control of form.elements) control.disabled = true;
        try {
            await api('produk/' + encodeURIComponent(editingSku), {
                method: 'PATCH',
                body: JSON.stringify({
                    nama: byId('edit-product-name').value.trim(),
                    variasi: byId('edit-product-variation').value.trim() || null,
                    harga: Number(byId('edit-product-price').value),
                }),
            });
            byId('edit-product-dialog').close();
            await refreshAfterWrite('Produk ' + editingSku + ' berhasil diperbarui.');
        } catch (error) {
            byId('edit-product-feedback').textContent = error.message;
            byId('edit-product-feedback').hidden = false;
        } finally {
            editorBusy = false;
            for (const control of form.elements) control.disabled = false;
        }
    });

    async function deactivateProduct(product, button) {
        if (!canManage || !window.confirm(
            'Nonaktifkan ' + product.sku + ' — ' + product.nama +
            '? Produk tidak akan tampil di katalog kasir. Riwayat transaksi tetap tersimpan.'
        )) return;
        button.disabled = true;
        try {
            await api('produk/' + encodeURIComponent(product.sku), { method: 'DELETE' });
            await refreshAfterWrite('Produk ' + product.sku + ' berhasil dinonaktifkan. Riwayat transaksi tetap tersimpan.');
        } catch (error) {
            notify(error.message);
        } finally {
            button.disabled = false;
        }
    }

    async function start() {
        if (!sessionStorage.getItem(tokenKey)) {
            sessionStorage.setItem('rantauan.after_login', '/kasir');
            location.replace('/login');
            return;
        }

        try {
            const result = await api('auth/me');

            const user = result.data;

            canCheckout = user.role === 'kasir';
            canManage = user.role === 'admin';
            byId('open-add-product').hidden=!canManage;

            document.body.classList.toggle(
                'admin-mode',
                user.role === 'admin'
            );

            document.querySelector('.checkout').hidden = !canCheckout;

            if (user.role === 'admin') {
                document.querySelector('.page-heading h1').textContent =
                    'Kelola produk & stok';

                document.querySelector('.page-heading .muted').textContent =
                    'Kelola koleksi dan persediaan Rantau.an.';

                const breadcrumb =
                    document.querySelector('.breadcrumb strong');

                if (breadcrumb) {
                    breadcrumb.textContent = '/ Produk & stok';
                }

                const date = document.querySelector('.page-date');

                if (date) {
                    date.textContent = 'Rantau.an · Admin';
                }

                const menu =
                    document.querySelector('.side-nav a[href="/kasir"]');

                if (menu) {
                    menu.innerHTML =
                        '<span aria-hidden="true">▦</span> Produk & stok';
                }
            }


            cartKey = 'rantauan.cart.' + user.id;
            pendingKey = cartKey + '.pending';

            cart = restore(cartKey, []);
            if (!Array.isArray(cart)) cart = [];

            pending = restore(pendingKey, null);

            byId('identity').textContent = user.name;
            byId('role').textContent = user.role === 'admin'
                ? 'Admin / pemilik'
                : 'Kasir';

            byId('admin-tools').hidden = user.role !== 'admin';
            byId('ledger-link').hidden = user.role !== 'admin';

            await loadProducts();

            if (canCheckout && pending) {
                notify(
                    'Ada checkout tertunda. Tekan ulangi untuk memeriksa hasilnya.'
                );
            }
        } catch (error) {
            notify(error.message);
        }
    }

    start();
})();
