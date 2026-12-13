<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\TokenPengguna;

trait DenganAdmin
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['auth_jwt.secret' => str_repeat('kunci-uji-', 8)]);

        $this->pakaiRole('admin');
    }

    protected function pakaiRole(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->withToken(
            app(TokenPengguna::class)->terbitkan($user)
        );
    }
}
