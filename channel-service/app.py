"""Channel Service Rantau.an: pesanan multichannel melalui API Inventory."""
import hashlib
import json
import os
import re
import sqlite3
import uuid
from datetime import datetime, timezone
from contextlib import contextmanager
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import parse_qs, urlparse
from urllib.request import Request, urlopen

CHANNELS = {'shopee': 'Shopee', 'tiktok': 'TikTok Shop', 'web': 'Web Rantauan'}
STATIC = Path(__file__).parent / 'public'


def now():
    return datetime.now(timezone.utc).isoformat()


def problem(status, detail):
    return status, {'title': 'Permintaan tidak dapat diproses', 'status': status, 'detail': detail}


class Remote:
    def __init__(self, inventory_url=None, reporting_url=None):
        self.inventory = (inventory_url or os.getenv('INVENTORY_API_URL', 'http://localhost:8000')).rstrip('/')
        self.reporting = (reporting_url or os.getenv('REPORTING_API_URL', 'http://localhost:8001')).rstrip('/')

    def call(self, method, path, token='', body=None, reporting=False):
        headers = {'Accept': 'application/json', 'Content-Type': 'application/json'}
        if token:
            headers['Authorization'] = 'Bearer ' + token
        raw = None if body is None else json.dumps(body).encode()
        req = Request((self.reporting if reporting else self.inventory) + path,
                      data=raw, headers=headers, method=method)
        try:
            with urlopen(req, timeout=12) as response:
                return response.status, json.load(response)
        except HTTPError as error:
            try:
                return error.code, json.loads(error.read())
            except (ValueError, UnicodeError):
                return problem(error.code, 'Layanan tujuan menolak permintaan.')
        except (URLError, TimeoutError, OSError, ValueError):
            return problem(503, 'Layanan tujuan belum dapat dihubungi. Coba lagi dengan nomor pesanan yang sama.')


class ChannelService:
    def __init__(self, database=None, remote=None):
        self.database = str(database or os.getenv('DB_PATH', 'data/channel.sqlite3'))
        self.remote = remote or Remote()
        Path(self.database).parent.mkdir(parents=True, exist_ok=True)
        with self.connect() as db:
            db.execute('PRAGMA journal_mode=WAL')
            db.execute('''CREATE TABLE IF NOT EXISTS orders (
                id TEXT PRIMARY KEY, channel TEXT NOT NULL, reference TEXT NOT NULL,
                user_id TEXT NOT NULL, fingerprint TEXT NOT NULL, items TEXT NOT NULL,
                status TEXT NOT NULL, http_status INTEGER NOT NULL DEFAULT 202,
                result TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
                UNIQUE(channel, reference))''')

    @contextmanager
    def connect(self):
        db = sqlite3.connect(self.database, timeout=15)
        db.row_factory = sqlite3.Row
        try:
            with db:
                yield db
        finally:
            db.close()

    @staticmethod
    def public(row):
        return {**{key: row[key] for key in ('id', 'channel', 'reference', 'status', 'created_at', 'updated_at')},
                'items': json.loads(row['items']),
                'inventory': json.loads(row['result']) if row['result'] else None}

    def validate(self, body):
        if not isinstance(body, dict) or body.get('channel') not in CHANNELS:
            return problem(422, 'Pilih channel Shopee, TikTok Shop, atau Web Rantauan.')
        reference = body.get('reference')
        if not isinstance(reference, str) or not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._/-]{2,63}', reference):
            return problem(422, 'Nomor pesanan harus 3–64 karakter: huruf, angka, titik, garis miring atau tanda hubung.')
        items = body.get('items')
        if not isinstance(items, list) or not 1 <= len(items) <= 50:
            return problem(422, 'Isi pesanan dengan 1 sampai 50 jenis produk.')
        seen = set()
        for item in items:
            if (not isinstance(item, dict) or set(item) != {'sku', 'jumlah'}
                    or not isinstance(item.get('sku'), str)
                    or not re.fullmatch(r'[A-Z]{3}-[0-9]{3}', item['sku'])
                    or type(item.get('jumlah')) is not int or not 1 <= item['jumlah'] <= 1000
                    or item['sku'] in seen):
                return problem(422, 'SKU harus valid dan tidak berulang; jumlah setiap produk 1–1000.')
            seen.add(item['sku'])
        return None

    def submit(self, user, token, body):
        if user.get('role') != 'kasir':
            return problem(403, 'Hanya kasir yang dapat mengirim pesanan channel. Admin dapat melihat riwayat dan hasil sinkronisasi.')
        invalid = self.validate(body)
        if invalid:
            return invalid
        items = sorted(body['items'], key=lambda item: item['sku'])
        encoded = json.dumps(items, sort_keys=True, separators=(',', ':'))
        fingerprint = hashlib.sha256(encoded.encode()).hexdigest()
        with self.connect() as db:
            db.execute('BEGIN IMMEDIATE')
            row = db.execute('SELECT * FROM orders WHERE channel=? AND reference=?',
                             (body['channel'], body['reference'])).fetchone()
            if row:
                if row['user_id'] != str(user['id']):
                    return problem(403, 'Nomor pesanan sudah digunakan akun lain.')
                if row['fingerprint'] != fingerprint:
                    return problem(409, 'Nomor pesanan ini sudah digunakan dengan isi berbeda. Gunakan nomor baru untuk pesanan baru.')
                if row['status'] != 'menunggu':
                    return row['http_status'], {'data': self.public(row), 'replayed': True}
                order_id = row['id']
            else:
                order_id = str(uuid.uuid4())
                timestamp = now()
                db.execute('INSERT INTO orders (id,channel,reference,user_id,fingerprint,items,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
                           (order_id, body['channel'], body['reference'], str(user['id']), fingerprint,
                            encoded, 'menunggu', timestamp, timestamp))
        # ID disimpan sebelum request. Retry setelah timeout menggunakan ID yang sama.
        code, result = self.remote.call('POST', '/api/v1/checkout', token,
                                        {'operation_id': order_id, 'items': items,
                                         'channel': body['channel'], 'channel_reference': body['reference']})
        state = 'berhasil' if code == 200 else ('ditolak' if code in (400, 403, 404, 409, 422) else 'menunggu')
        with self.connect() as db:
            db.execute('UPDATE orders SET status=?,http_status=?,result=?,updated_at=? WHERE id=? AND status=\'menunggu\'',
                       (state, code, json.dumps(result), now(), order_id))
            row = db.execute('SELECT * FROM orders WHERE id=?', (order_id,)).fetchone()
        return row['http_status'], {'data': self.public(row), 'replayed': False}

    def listing(self, user, channel=None):
        if channel and channel not in CHANNELS:
            return problem(422, 'Channel tidak dikenal.')
        clauses, args = [], []
        if user['role'] != 'admin':
            clauses.append('user_id=?')
            args.append(str(user['id']))
        if channel:
            clauses.append('channel=?')
            args.append(channel)
        sql = 'SELECT * FROM orders' + (' WHERE ' + ' AND '.join(clauses) if clauses else '')
        with self.connect() as db:
            rows = db.execute(sql + ' ORDER BY created_at DESC,id DESC LIMIT 100', args).fetchall()
        return 200, {'data': [self.public(row) for row in rows], 'meta': {'limit': 100}}

    def detail(self, user, order_id):
        with self.connect() as db:
            row = db.execute('SELECT * FROM orders WHERE id=?', (order_id,)).fetchone()
        if not row:
            return problem(404, 'Pesanan tidak ditemukan.')
        if user['role'] != 'admin' and row['user_id'] != str(user['id']):
            return problem(403, 'Pesanan ini milik akun lain.')
        return 200, {'data': self.public(row)}

    def dispatch(self, method, path, token='', body=None):
        parsed = urlparse(path)
        route = parsed.path
        if method == 'GET' and route == '/healthz':
            return 200, {'service': 'rantauan-channel', 'status': 'ok', 'version': '1.0.0'}
        if method == 'POST' and route == '/api/v1/auth/login':
            if not isinstance(body, dict) or not isinstance(body.get('username'), str) or not isinstance(body.get('password'), str):
                return problem(422, 'Username dan password wajib diisi.')
            return self.remote.call('POST', route, body={'username': body['username'], 'password': body['password']})
        if not token:
            return problem(401, 'Login terlebih dahulu dan sertakan Bearer token.')
        code, identity = self.remote.call('GET', '/api/v1/auth/me', token)
        if code != 200:
            return code, identity
        user = identity.get('data', {})
        if user.get('role') not in ('admin', 'kasir') or 'id' not in user:
            return problem(403, 'Role tidak memiliki akses ke Channel Service.')
        if method == 'GET' and route == '/api/v1/auth/me':
            return code, identity
        if method == 'POST' and route == '/api/v1/auth/logout':
            return self.remote.call('POST', route, token, {})
        if method == 'GET' and route == '/api/v1/products':
            return self.remote.call('GET', '/api/v1/produk', token)
        if route == '/api/v1/orders':
            if method == 'GET':
                return self.listing(user, parse_qs(parsed.query).get('channel', [None])[0])
            if method == 'POST':
                return self.submit(user, token, body)
        match = re.fullmatch(r'/api/v1/orders/([a-f0-9-]{36})(/reporting)?', route)
        if method == 'GET' and match:
            code, found = self.detail(user, match[1])
            if code != 200 or not match[2]:
                return code, found
            if user['role'] != 'admin':
                return problem(403, 'Pemeriksaan jurnal Reporting hanya untuk admin.')
            order = found['data']
            if order['status'] != 'berhasil':
                return problem(409, 'Pesanan belum berhasil diproses Inventory.')
            records = []
            for item in order['inventory']['data']['items']:
                status, result = self.remote.call('GET', '/api/v1/transaksi/' + item['operation_id'], token, reporting=True)
                records.append({'sku': item['sku'], 'operation_id': item['operation_id'], 'status': status, 'result': result})
            return 200, {'data': records, 'complete': all(item['status'] == 200 for item in records)}
        return problem(404, 'Endpoint tidak ditemukan.')


def handler_for(service):
    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass  # Tidak mencatat token, password, atau payload pesanan.

        def send_json(self, code, body):
            raw = json.dumps(body, ensure_ascii=False).encode()
            self.send_response(code)
            self.send_header('Content-Type', 'application/json; charset=utf-8')
            self.send_header('Cache-Control', 'no-store')
            self.send_header('X-Content-Type-Options', 'nosniff')
            if code == 401:
                self.send_header('WWW-Authenticate', 'Bearer realm="rantauan-channel"')
            self.send_header('Content-Length', str(len(raw)))
            self.end_headers()
            self.wfile.write(raw)

        def do_GET(self):
            route = urlparse(self.path).path
            assets = {'/': ('index.html', 'text/html; charset=utf-8'),
                      '/app.js': ('app.js', 'text/javascript; charset=utf-8'),
                      '/style.css': ('style.css', 'text/css; charset=utf-8'),
                      '/brand.svg': ('brand.svg', 'image/svg+xml'),
                      '/shopee.png': ('shopee.png', 'image/png'),
                      '/tiktok.png': ('tiktok.png', 'image/png'),
                      '/openapi.json': ('openapi.json', 'application/json')}
            if route in assets:
                filename, mime = assets[route]
                raw = (STATIC / filename).read_bytes()
                self.send_response(200)
                self.send_header('Content-Type', mime)
                self.send_header('Content-Length', str(len(raw)))
                self.send_header('X-Content-Type-Options', 'nosniff')
                self.send_header('Cache-Control', 'no-cache')
                self.end_headers()
                self.wfile.write(raw)
                return
            self.execute()

        def do_POST(self):
            self.execute()

        def execute(self):
            try:
                body = None
                if self.command == 'POST':
                    length = int(self.headers.get('Content-Length', '0'))
                    if not 0 <= length <= 65536:
                        self.send_json(*problem(413, 'Ukuran request terlalu besar.'))
                        return
                    if self.headers.get_content_type() != 'application/json':
                        self.send_json(*problem(415, 'Gunakan Content-Type application/json.'))
                        return
                    body = json.loads(self.rfile.read(length))
                auth = self.headers.get('Authorization', '')
                token = auth[7:] if auth.startswith('Bearer ') else ''
                self.send_json(*service.dispatch(self.command, self.path, token, body))
            except (ValueError, UnicodeError):
                self.send_json(*problem(400, 'JSON atau request tidak valid.'))
            except sqlite3.Error:
                self.send_json(*problem(503, 'Database Channel sedang tidak tersedia. Ulangi dengan nomor pesanan yang sama.'))
            except Exception:
                self.send_json(*problem(500, 'Pesanan belum dapat ditampilkan. Ulangi dengan nomor pesanan yang sama.'))
    return Handler


if __name__ == '__main__':
    server = ThreadingHTTPServer((os.getenv('HOST', '127.0.0.1'), int(os.getenv('PORT', '8002'))), handler_for(ChannelService()))
    print('Channel Service siap pada port ' + str(server.server_port), flush=True)
    server.serve_forever()
