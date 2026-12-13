<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Masuk — Rantau.an Hijab</title><link rel="icon" href="/brand/rantauan-mark.svg" type="image/svg+xml"><link rel="stylesheet" href="/brand/workspace.css?v=20261129"></head>
<body class="login-page"><main class="auth-shell"><aside class="auth-story">@include('partials.brand')<div class="auth-copy"><p class="eyebrow">RANTAU.AN WORKSPACE</p><h1>Ruang untuk<br>tumbuh bersama.</h1><p>Kelola koleksi, persediaan, dan penjualan Rantau.an dalam satu ruang kerja.</p></div><div class="auth-decoration" aria-hidden="true"></div><div class="auth-footer">Rantau.an Hijab · Ruang kerja tim</div></aside>
<div class="auth-main"><section class="auth-card" aria-label="Autentikasi pengguna"><div class="mobile-brand">@include('partials.brand')</div><p class="eyebrow">SELAMAT DATANG KEMBALI</p><div id="login-panel"><h2>Masuk ke ruang kerja</h2><p class="hint">Lanjutkan aktivitas hari ini dengan akun tim Anda.</p><form id="login-form"><label for="username">Username</label><input id="username" name="username" type="text" autocomplete="username" placeholder="Masukkan username" autocapitalize="none" spellcheck="false" required><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password Anda" required><button id="login-button" type="submit">Masuk ke akun <span aria-hidden="true">→</span></button></form><p class="login-support">Butuh akses akun? Hubungi admin Rantau.an.</p></div>
<div id="account-panel" hidden><h2>Selamat datang kembali.</h2><p class="hint">Pilih halaman untuk melanjutkan pekerjaan.</p><dl><dt>Nama</dt><dd id="account-name"></dd><dt>Username</dt><dd id="account-email"></dd><dt>Role</dt><dd id="account-role"></dd></dl><div class="account-actions"><a href="/kasir">Buka penjualan →</a><a id="ledger-link" class="secondary-link" href="/buku-transaksi" hidden>Buku transaksi</a></div><button id="logout-button" class="secondary" type="button">Keluar dari akun</button></div><p id="message" role="alert" aria-live="polite"></p></section></div></main>
    <script>
        const storageKey = 'rantauan.access_token';
        const message = document.getElementById('message');
        const form = document.getElementById('login-form');
        const loginButton = document.getElementById('login-button');
        const logoutButton = document.getElementById('logout-button');

        function showUser(user) {
            document.getElementById('account-name').textContent = user.name;
            document.getElementById('account-email').textContent = user.username || user.email;
            document.getElementById('account-role').textContent = user.role === 'admin' ? 'Admin / pemilik' : 'Kasir';
            document.getElementById('login-panel').hidden = true;
            document.getElementById('account-panel').hidden = false;
            document.getElementById('ledger-link').hidden = user.role !== 'admin';
        }

        function showLogin(text = '') {
            sessionStorage.removeItem(storageKey);
            document.getElementById('login-panel').hidden = false;
            document.getElementById('account-panel').hidden = true;
            message.textContent = text;
        }

        async function api(path, options = {}) {
            const token = sessionStorage.getItem(storageKey);
            const response = await fetch('/api/v1/auth/' + path, {
                ...options,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(token ? { 'Authorization': 'Bearer ' + token } : {}),
                },
            });
            const body = await response.json();
            if (!response.ok) {
                if (response.status === 401 && path !== 'login') {
                    showLogin('Sesi berakhir. Silakan masuk kembali.');
                }
                throw new Error(response.status === 429
                    ? 'Terlalu banyak percobaan. Tunggu satu menit, lalu coba lagi.'
                    : body.detail || body.message || 'Permintaan gagal. Silakan coba lagi.');
            }
            return body;
        }

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            message.textContent = '';
            loginButton.disabled = true;
            loginButton.textContent = 'Memeriksa akun…';
            try {
                const result = await api('login', {
                    method: 'POST',
                    body: JSON.stringify({ username: form.username.value.trim(), password: form.password.value }),
                });
                sessionStorage.setItem(storageKey, result.access_token);
                form.password.value = '';
                showUser(result.user);
                const next = sessionStorage.getItem('rantauan.after_login');
                sessionStorage.removeItem('rantauan.after_login');
                location.assign(['/kasir', '/buku-transaksi'].includes(next) ? next : '/kasir');
            } catch (error) {
                message.textContent = error instanceof TypeError ? 'Tidak dapat menghubungi layanan. Periksa koneksi dan coba lagi.' : error.message;
            } finally {
                loginButton.disabled = false;
                loginButton.textContent = 'Masuk';
            }
        });

        logoutButton.addEventListener('click', async () => {
            logoutButton.disabled = true;
            message.textContent = '';
            try {
                await api('logout', { method: 'POST', body: '{}' });
                showLogin('Anda sudah keluar.');
            } catch (error) {
                message.textContent = error instanceof TypeError ? 'Logout belum berhasil. Periksa koneksi lalu coba lagi.' : error.message;
            } finally {
                logoutButton.disabled = false;
            }
        });

        if (sessionStorage.getItem(storageKey)) {
            api('me').then(result => showUser(result.data)).catch(error => showLogin(error.message));
        }
    </script>
</body></html>