<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $keyPath = storage_path('framework/testing');

        if (! is_dir($keyPath)) {
            mkdir($keyPath, 0755, true);
        }

        Passport::loadKeysFrom($keyPath);

        if (! file_exists($keyPath.'/oauth-private.key') || ! file_exists($keyPath.'/oauth-public.key')) {
            Artisan::call('passport:keys', ['--force' => true]);
        }
    }

    public function test_demo_users_can_authenticate_with_their_roles(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', [
            'email' => 'admin@tienditamx.mx',
            'role' => 'administrador',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'caja@tienditamx.mx',
            'role' => 'caja',
        ]);

        $adminToken = $this->login('admin@tienditamx.mx', 'admin123');

        $this->withApiToken($adminToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'admin@tienditamx.mx')
            ->assertJsonPath('role', 'administrador');

        $cashierToken = $this->login('caja@tienditamx.mx', 'caja123');

        $this->withApiToken($cashierToken)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'caja@tienditamx.mx')
            ->assertJsonPath('role', 'caja');
    }

    public function test_unauthenticated_api_request_returns_json_without_accept_header(): void
    {
        $this->get('/api/user')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->seed();

        $this->postJson('/api/auth/login', [
            'email' => 'admin@tienditamx.mx',
            'password' => 'incorrecta',
        ])->assertUnauthorized();
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $this->seed();
        $token = $this->login('admin@tienditamx.mx', 'admin123');

        $this->withApiToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->withApiToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_role_middleware_only_allows_the_requested_role(): void
    {
        $this->seed();

        Route::middleware(['auth:api', 'role:administrador'])
            ->get('/api/test-admin', fn () => response()->json(['ok' => true]));

        $cashierToken = $this->login('caja@tienditamx.mx', 'caja123');

        $this->withApiToken($cashierToken)
            ->getJson('/api/test-admin')
            ->assertForbidden();

        $adminToken = $this->login('admin@tienditamx.mx', 'admin123');

        $this->withApiToken($adminToken)
            ->getJson('/api/test-admin')
            ->assertOk();
    }

    public function test_cors_preflight_allows_any_origin_without_credentials(): void
    {
        $response = $this->call('OPTIONS', '/api/user', [], [], [], [
            'HTTP_ORIGIN' => 'https://client.example.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
        ]);

        $response->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    private function withApiToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function login(string $email, string $password): string
    {
        $response = $this->postJson('/api/auth/login', compact('email', 'password'));

        $response->assertOk()
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user']);

        return $response->json('access_token');
    }
}
