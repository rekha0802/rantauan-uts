<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class TokenPengguna
{
    public function terbitkan(User $user): string
    {
        return JWT::encode([
            'iss' => config('auth_jwt.issuer'),
            'aud' => config('auth_jwt.audience'),
            'sub' => (string) $user->id,
            'jti' => (string) Str::uuid(),
            'iat' => time(),
            'exp' => time() + config('auth_jwt.ttl'),
        ], $this->secret(), 'HS256');
    }

    public function periksa(string $token): object
    {
        $claims = JWT::decode($token, new Key($this->secret(), 'HS256'));

        if (($claims->iss ?? null) !== config('auth_jwt.issuer')
            || ($claims->aud ?? null) !== config('auth_jwt.audience')
            || ! is_string($claims->sub ?? null)
            || ! ctype_digit($claims->sub)
            || ! is_string($claims->jti ?? null)
            || ! is_int($claims->exp ?? null)
            || Cache::has('jwt.dicabut.'.$claims->jti)) {
            throw new RuntimeException('Token tidak valid.');
        }

        return $claims;
    }

    public function cabut(object $claims): void
    {
        Cache::put('jwt.dicabut.'.$claims->jti, true, max(1, $claims->exp - time()));
    }

    private function secret(): string
    {
        $secret = config('auth_jwt.secret');

        if (! is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET belum dikonfigurasi.');
        }

        return $secret;
    }
}
