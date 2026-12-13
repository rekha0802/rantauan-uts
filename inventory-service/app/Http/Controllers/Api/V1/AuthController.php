<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Problem;
use App\Models\User;
use App\Services\TokenPengguna;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request, TokenPengguna $tokens): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required_without:email', 'string', 'max:255'],
            'email' => ['required_without:username', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = isset($data['username'])
            ? User::where('username', strtolower(trim($data['username'])))->first()
            : User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return Problem::response($request, 401, 'login-gagal', 'Login gagal',
                'Username atau password salah.');
        }

        return response()->json([
            'access_token' => $tokens->terbitkan($user),
            'token_type' => 'Bearer',
            'expires_in' => config('auth_jwt.ttl'),
            'user' => $user->only(['id', 'name', 'email', 'username', 'role']),
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->only(['id', 'name', 'email', 'username', 'role']),
        ]);
    }

    public function logout(Request $request, TokenPengguna $tokens): JsonResponse
    {
        $tokens->cabut($request->attributes->get('jwt_claims'));

        return response()->json(['message' => 'Logout berhasil.']);
    }
}
