<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_routes_need_a_valid_token(): void
    {
        $this->getJson('/api/v1/admin/me')->assertUnauthorized();
        $this->getJson('/api/v1/admin/devotions?month=12&year=2026')->assertUnauthorized();
        $this->getJson('/api/v1/admin/uploads')->assertUnauthorized();
        $this->getJson('/api/v1/admin/me', ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();
    }

    public function test_login_me_and_logout_flow(): void
    {
        $this->postJson('/api/v1/admin/login', [
            'email' => 'admin@honeydrops.test',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $login = $this->postJson('/api/v1/admin/login', [
            'email' => 'admin@honeydrops.test',
            'password' => 'secret-admin-pass',
        ])->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 3600)
            ->assertJsonPath('user.email', 'admin@honeydrops.test');

        $token = (string) $login->json('token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@honeydrops.test');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/admin/logout')
            ->assertOk();

        // Logout bumps token_version, so the old token stops working.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/me')
            ->assertUnauthorized();

        // A fresh login works again.
        $newToken = $this->postJson('/api/v1/admin/login', [
            'email' => 'admin@honeydrops.test',
            'password' => 'secret-admin-pass',
        ])->assertOk()->json('token');

        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->getJson('/api/v1/admin/me')
            ->assertOk();
    }
}
