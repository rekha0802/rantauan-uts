<?php

namespace App\Http\Middleware;

use App\Http\Problem;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class AdminReporting
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->unauthorized($request);
        }

        try {
            $identity = Http::acceptJson()->withToken($token)
                ->connectTimeout(3)->timeout(5)
                ->get(rtrim(config('integrasi.inventory_url'), '/').'/api/v1/auth/me');
        } catch (ConnectionException) {
            return $this->unavailable($request);
        }

        if ($identity->status() === 401) {
            return $this->unauthorized($request);
        }

        if (! $identity->successful() || ! is_array($identity->json('data'))) {
            return $this->unavailable($request);
        }

        if ($identity->json('data.role') !== 'admin') {
            return Problem::response($request, 403, 'akses-ditolak', 'Akses ditolak',
                'Buku transaksi hanya dapat diakses oleh admin atau pemilik.');
        }

        return $next($request);
    }

    private function unauthorized(Request $request): Response
    {
        return Problem::response($request, 401, 'token-tidak-valid', 'Autentikasi diperlukan',
            'Silakan masuk kembali dengan akun yang valid.')
            ->header('WWW-Authenticate', 'Bearer realm="rantauan-reporting"');
    }

    private function unavailable(Request $request): Response
    {
        return Problem::response($request, 503, 'layanan-identitas-tidak-tersedia', 'Layanan belum tersedia',
            'Identitas pengguna belum dapat diperiksa. Coba lagi setelah layanan Inventory tersedia.');
    }
}
