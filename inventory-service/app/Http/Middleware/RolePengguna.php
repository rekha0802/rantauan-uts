<?php

namespace App\Http\Middleware;

use App\Http\Problem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RolePengguna
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! in_array($request->user()?->role, $roles, true)) {
            return Problem::response($request, 403, 'akses-ditolak', 'Akses ditolak',
                'Role akun Anda tidak memiliki izin untuk operasi ini.');
        }

        if ($request->isMethod('post')
            && $request->routeIs('api.stok.sesuaikan')
            && $request->user()->role === 'kasir'
            && $request->input('alasan') !== 'penjualan') {
            return Problem::response($request, 403, 'akses-ditolak', 'Akses ditolak',
                'Kasir hanya boleh melakukan penjualan. Restok dan koreksi memerlukan akun admin.');
        }


        if ($request->isMethod('post')
            && $request->routeIs('api.stok.sesuaikan')
            && $request->user()->role === 'admin'
            && $request->input('alasan') === 'penjualan') {
            return Problem::response(
                $request,
                403,
                'akses-ditolak',
                'Akses ditolak',
                'Penjualan hanya dapat dilakukan oleh kasir.'
            );
        }

        return $next($request);

    }
}
