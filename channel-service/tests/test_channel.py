import copy
import json
import tempfile
import threading
import unittest
from concurrent.futures import ThreadPoolExecutor
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen

from app import ChannelService, Remote, handler_for


class FakeInventory:
    def __init__(self):
        self.orders = {}
        self.stock = 10
        self.calls = 0
        self.fail_before = False
        self.lose_response = False
        self.reporting_ready = True
        self.lock = threading.Lock()

    def call(self, method, path, token='', body=None, reporting=False):
        if path == '/api/v1/auth/login':
            return 200, {'access_token': 'kasir-token', 'user': {'id': 2, 'role': 'kasir'}}
        if token not in ('kasir-token', 'other-token', 'admin-token'):
            return 401, {'detail': 'Token tidak valid.'}
        if path == '/api/v1/auth/me':
            return 200, {'data': {'id': 1 if token == 'admin-token' else (3 if token == 'other-token' else 2),
                                  'name': 'Demo', 'role': 'admin' if token == 'admin-token' else 'kasir'}}
        if path == '/api/v1/auth/logout':
            return 200, {'message': 'Logout berhasil.'}
        if path == '/api/v1/produk':
            return 200, {'data': [{'sku': 'HJB-013', 'nama': 'Pashmina', 'harga': 145000, 'stok': self.stock}]}
        if reporting:
            return (200, {'data': {'operation_id': path.rsplit('/', 1)[-1], 'jumlah': 1}}) if self.reporting_ready else (404, {'detail': 'Belum tercatat.'})
        if path == '/api/v1/checkout':
            with self.lock:
                self.calls += 1
                if self.fail_before:
                    return 503, {'detail': 'Inventory offline.'}
                if body['operation_id'] in self.orders:
                    return 200, self.orders[body['operation_id']]
                if any(item['jumlah'] > self.stock for item in body['items']):
                    return 409, {'detail': 'Stok tidak cukup.'}
                self.stock -= sum(item['jumlah'] for item in body['items'])
                result = {'data': {'operation_id': body['operation_id'], 'total': 145000,
                                   'items': [{**item, 'operation_id': 'f8e1cdf6-f780-4db8-8577-3c310c609bc9', 'stok_sesudah': self.stock} for item in body['items']]}}
                self.orders[body['operation_id']] = result
                if self.lose_response:
                    self.lose_response = False
                    return 503, {'detail': 'Respons terputus setelah commit.'}
                return 200, result
        return 404, {'detail': 'Tidak ditemukan.'}


class ChannelTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.remote = FakeInventory()
        self.service = ChannelService(Path(self.temp.name) / 'channel.sqlite3', self.remote)
        self.order = {'channel': 'shopee', 'reference': 'SHP-001', 'items': [{'sku': 'HJB-013', 'jumlah': 1}]}

    def tearDown(self):
        self.temp.cleanup()

    def submit(self, body=None, token='kasir-token'):
        return self.service.dispatch('POST', '/api/v1/orders', token, body or copy.deepcopy(self.order))

    def test_semua_tiga_channel_mengirim_checkout(self):
        for channel in ('shopee', 'tiktok', 'web'):
            with self.subTest(channel=channel):
                body = copy.deepcopy(self.order)
                body['channel'] = channel
                code, result = self.submit(body)
                self.assertEqual(code, 200)
                self.assertEqual(result['data']['channel'], channel)
                self.assertEqual(result['data']['status'], 'berhasil')
        self.assertEqual(self.remote.stock, 7)

    def test_tanpa_token_ditolak_sebelum_checkout(self):
        self.assertEqual(self.submit(token='')[0], 401)
        self.assertEqual(self.remote.calls, 0)

    def test_token_tidak_valid_ditolak(self):
        self.assertEqual(self.submit(token='expired')[0], 401)

    def test_admin_tidak_boleh_mengirim_pesanan(self):
        self.assertEqual(self.submit(token='admin-token')[0], 403)
        self.assertEqual(self.remote.calls, 0)

    def test_nomor_sama_tidak_memotong_stok_dua_kali(self):
        first = self.submit()[1]['data']
        code, second = self.submit()
        self.assertEqual(code, 200)
        self.assertTrue(second['replayed'])
        self.assertEqual(first['id'], second['data']['id'])
        self.assertEqual(self.remote.stock, 9)
        self.assertEqual(self.remote.calls, 1)

    def test_nomor_sama_isi_berbeda_ditolak_409(self):
        self.submit()
        body = copy.deepcopy(self.order)
        body['items'][0]['jumlah'] = 2
        self.assertEqual(self.submit(body)[0], 409)
        self.assertEqual(self.remote.stock, 9)

    def test_stok_kurang_disimpan_sebagai_ditolak(self):
        body = copy.deepcopy(self.order)
        body['items'][0]['jumlah'] = 11
        code, result = self.submit(body)
        self.assertEqual(code, 409)
        self.assertEqual(result['data']['status'], 'ditolak')
        self.assertEqual(self.remote.stock, 10)
        self.assertEqual(self.submit(body)[0], 409)
        self.assertEqual(self.remote.calls, 1)

    def test_layanan_mati_dapat_diulang_dengan_id_sama(self):
        self.remote.fail_before = True
        code, first = self.submit()
        self.assertEqual(code, 503)
        self.assertEqual(first['data']['status'], 'menunggu')
        self.remote.fail_before = False
        code, second = self.submit()
        self.assertEqual(code, 200)
        self.assertEqual(first['data']['id'], second['data']['id'])
        self.assertEqual(self.remote.stock, 9)

    def test_respons_hilang_setelah_commit_tidak_menggandakan_checkout(self):
        self.remote.lose_response = True
        self.assertEqual(self.submit()[0], 503)
        self.assertEqual(self.remote.stock, 9)
        self.assertEqual(self.submit()[0], 200)
        self.assertEqual(self.remote.stock, 9)
        self.assertEqual(len(self.remote.orders), 1)

    def test_request_bersamaan_tidak_menggandakan_checkout(self):
        with ThreadPoolExecutor(max_workers=4) as pool:
            results = list(pool.map(lambda _: self.submit(), range(4)))
        self.assertTrue(all(code == 200 for code, _ in results))
        self.assertEqual(self.remote.stock, 9)
        self.assertEqual(len(self.remote.orders), 1)

    def test_kasir_hanya_melihat_pesanannya(self):
        self.submit()
        self.assertEqual(self.service.dispatch('GET', '/api/v1/orders', 'other-token')[1]['data'], [])
        self.assertEqual(len(self.service.dispatch('GET', '/api/v1/orders', 'admin-token')[1]['data']), 1)

    def test_nomor_akun_lain_tidak_bisa_diambil(self):
        self.submit()
        self.assertEqual(self.submit(token='other-token')[0], 403)

    def test_detail_menolak_akses_akun_lain(self):
        order_id = self.submit()[1]['data']['id']
        self.assertEqual(self.service.dispatch('GET', '/api/v1/orders/' + order_id, 'other-token')[0], 403)

    def test_filter_channel_membatasi_riwayat(self):
        self.submit()
        self.assertEqual(self.service.dispatch('GET', '/api/v1/orders?channel=tiktok', 'kasir-token')[1]['data'], [])

    def test_payload_tidak_valid_tidak_mengirim_checkout(self):
        for change in ({'channel': 'asing'}, {'reference': '<script>'}, {'items': []},
                       {'items': [{'sku': 'HJB-013', 'jumlah': True}]},
                       {'items': [{'sku': 'HJB-013', 'jumlah': 1.5}]},
                       {'items': [{'sku': 'HJB-013', 'jumlah': 0}]},
                       {'items': [{'sku': 'HJB-013', 'jumlah': 1}, {'sku': 'HJB-013', 'jumlah': 1}]}):
            with self.subTest(change=change):
                self.assertEqual(self.submit({**self.order, **change})[0], 422)
        self.assertEqual(self.remote.calls, 0)

    def test_admin_memeriksa_jurnal_reporting(self):
        order_id = self.submit()[1]['data']['id']
        code, result = self.service.dispatch('GET', '/api/v1/orders/' + order_id + '/reporting', 'admin-token')
        self.assertEqual(code, 200)
        self.assertTrue(result['complete'])
        self.assertEqual(result['data'][0]['result']['data']['jumlah'], 1)

    def test_jurnal_belum_tercatat_bukan_sukses_palsu(self):
        order_id = self.submit()[1]['data']['id']
        self.remote.reporting_ready = False
        result = self.service.dispatch('GET', '/api/v1/orders/' + order_id + '/reporting', 'admin-token')[1]
        self.assertFalse(result['complete'])

    def test_kasir_tidak_boleh_memeriksa_reporting(self):
        order_id = self.submit()[1]['data']['id']
        self.assertEqual(self.service.dispatch('GET', '/api/v1/orders/' + order_id + '/reporting', 'kasir-token')[0], 403)

    def test_pesanan_tetap_ada_setelah_service_dibuat_ulang(self):
        order_id = self.submit()[1]['data']['id']
        restarted = ChannelService(self.service.database, self.remote)
        result = restarted.dispatch('POST', '/api/v1/orders', 'kasir-token', self.order)
        self.assertEqual(result[1]['data']['id'], order_id)
        self.assertEqual(self.remote.stock, 9)


class HttpTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        service = ChannelService(Path(self.temp.name) / 'http.sqlite3', FakeInventory())
        self.server = ThreadingHTTPServer(('127.0.0.1', 0), handler_for(service))
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()
        self.base = 'http://127.0.0.1:' + str(self.server.server_port)

    def tearDown(self):
        self.server.shutdown()
        self.server.server_close()
        self.thread.join()
        self.temp.cleanup()

    def test_http_health(self):
        with urlopen(self.base + '/healthz') as response:
            self.assertEqual(json.load(response)['service'], 'rantauan-channel')

    def test_http_tanpa_token_401_dengan_bearer_challenge(self):
        with self.assertRaises(HTTPError) as context:
            urlopen(self.base + '/api/v1/orders')
        self.assertEqual(context.exception.code, 401)
        self.assertIn('Bearer', context.exception.headers['WWW-Authenticate'])
        context.exception.close()

    def test_http_json_rusak_400(self):
        req = Request(self.base + '/api/v1/orders', data=b'{bad', headers={'Content-Type': 'application/json'})
        with self.assertRaises(HTTPError) as context:
            urlopen(req)
        self.assertEqual(context.exception.code, 400)
        context.exception.close()

    def test_http_menolak_form_biasa(self):
        req = Request(self.base + '/api/v1/orders', data=b'x=1')
        with self.assertRaises(HTTPError) as context:
            urlopen(req)
        self.assertEqual(context.exception.code, 415)
        context.exception.close()

    def test_remote_meneruskan_bearer_dan_json_melalui_http(self):
        seen = {}
        class Upstream(BaseHTTPRequestHandler):
            def do_POST(self):
                seen['auth'] = self.headers['Authorization']
                seen['body'] = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
                self.send_response(200)
                self.end_headers()
                self.wfile.write(b'{"data":{"ok":true}}')
            def log_message(self, *_):
                pass
        server = ThreadingHTTPServer(('127.0.0.1', 0), Upstream)
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            remote = Remote('http://127.0.0.1:' + str(server.server_port))
            code, result = remote.call('POST', '/checkout', 'test-token', {'items': []})
            self.assertEqual(code, 200)
            self.assertTrue(result['data']['ok'])
            self.assertEqual(seen, {'auth': 'Bearer test-token', 'body': {'items': []}})
        finally:
            server.shutdown()
            server.server_close()
            thread.join()


if __name__ == '__main__':
    unittest.main()
