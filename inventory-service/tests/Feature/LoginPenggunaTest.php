<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AkunDemoSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginPenggunaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth_jwt.secret' => str_repeat('kunci-uji-', 8)]);
        User::factory()->create([
            'email' => 'kasir@rantauan.test',
            'password' => 'KasirDemo123!',
            'role' => 'kasir',
        ]);
    }

    private function login(array $extra = [])
    {
        return $this->postJson('/api/v1/auth/login', array_merge([
            'email' => 'kasir@rantauan.test',
            'password' => 'KasirDemo123!',
        ], $extra));
    }

    public function test_login_menghasilkan_jwt_dan_role_database(): void
    {
        $response = $this->login(['role' => 'admin'])->assertOk()
            ->assertJsonPath('user.role', 'kasir')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900);

        $this->assertCount(3, explode('.', $response->json('access_token')));
        $this->assertTrue(Hash::check('KasirDemo123!', User::first()->password));
        $this->assertNotSame('KasirDemo123!', User::first()->password);
        $this->assertArrayNotHasKey('password', $response->json('user'));
    }

    public function test_password_salah_ditolak(): void
    {
        $this->login(['password' => 'salah'])->assertUnauthorized();
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_token_sah_menampilkan_identitas(): void
    {
        $token = $this->login()->json('access_token');
        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.role', 'kasir');
    }

    public function test_logout_membatalkan_token(): void
    {
        $token = $this->login()->json('access_token');
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_token_diubah_ditolak(): void
    {
        $token = $this->login()->json('access_token');
        $this->withToken($token.'x')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $token = JWT::encode([
            'iss' => config('auth_jwt.issuer'),
            'aud' => config('auth_jwt.audience'),
            'sub' => (string) User::first()->id,
            'jti' => 'token-lama',
            'iat' => time() - 1200,
            'exp' => time() - 300,
        ], config('auth_jwt.secret'), 'HS256');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_username_sederhana_dan_password_demo_berfungsi_untuk_kedua_role(): void
    {
        config(['demo.admin_password' => '123456', 'demo.kasir_password' => '123456']);
        $this->seed(AkunDemoSeeder::class);

        foreach (['admin', 'kasir'] as $role) {
            $this->postJson('/api/v1/auth/login', ['username' => $role, 'password' => '123456'])
                ->assertOk()->assertJsonPath('user.username', $role)->assertJsonPath('user.role', $role);
            $user = User::where('username', $role)->firstOrFail();
            $this->assertNotSame('123456', $user->password);
            $this->assertTrue(Hash::check('123456', $user->password));
        }
    }

    public function test_username_tidak_dikenal_tetap_ditolak(): void
    {
        $this->postJson('/api/v1/auth/login', ['username' => 'tidak-ada', 'password' => '123456'])
            ->assertUnauthorized()->assertJsonPath('detail', 'Username atau password salah.');
    }
}
