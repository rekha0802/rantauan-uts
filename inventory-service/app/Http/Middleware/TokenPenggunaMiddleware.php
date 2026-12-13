<?php

namespace App\Http\Middleware;

use App\Http\Problem;
use App\Models\User;
use App\Services\TokenPengguna;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TokenPenggunaMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->tolak($request);
        }

        try {
            $claims = app(TokenPengguna::class)->periksa($token);
        } catch (Throwable) {
            return $this->tolak($request);
        }

        $user = User::find($claims->sub);

        if (! $user) {
            return $this->tolak($request);
        }

        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jwt_claims', $claims);

        return $next($request);
    }

    private function tolak(Request $request): Response
    {
        return Problem::response($request, 401, 'token-tidak-valid', 'Autentikasi diperlukan',
            'Token tidak ada, tidak valid, kedaluwarsa, atau sudah logout.')
            ->header('WWW-Authenticate', 'Bearer realm="rantauan"');
    }
}
