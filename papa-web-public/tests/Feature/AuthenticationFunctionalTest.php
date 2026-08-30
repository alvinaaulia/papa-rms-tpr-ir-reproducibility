<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class AuthenticationFunctionalTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
        ]);
    }

    public function test_bb_login_01_login_berhasil(): void
    {
        $hrUser = $this->createUser('hrd.test@mascitra.com', 'password123', 'hrd');

        $response = $this->loginRequest([
            'email' => 'hrd.test@mascitra.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.email', $hrUser->email)
            ->assertJsonPath('user.role', 'hrd')
            ->assertJsonStructure(['token', 'user']);

        $this->assertAuthenticatedAs($hrUser);
    }

    public function test_bb_login_02_password_salah(): void
    {
        $this->createUser('hrd.test@mascitra.com', 'password123', 'hrd');

        $response = $this->loginRequest([
            'email' => 'hrd.test@mascitra.com',
            'password' => 'salah-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    public function test_bb_login_03_email_tidak_terdaftar(): void
    {
        $this->createUser('hrd.test@mascitra.com', 'password123', 'hrd');

        $response = $this->loginRequest([
            'email' => 'tidak-terdaftar@mascitra.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    public function test_bb_login_04_field_kosong(): void
    {
        $response = $this->loginRequest([
            'email' => '',
            'password' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_bb_login_05_akses_role_hrd_dan_direktur(): void
    {
        $hrUser = $this->createUser('hrd.test@mascitra.com', 'password123', 'hrd');
        $directorUser = $this->createUser('direktur.test@mascitra.com', 'password123', 'direktur');

        $this->actingAs($hrUser)
            ->get('/hrd/leave-application')
            ->assertOk();

        $this->actingAs($hrUser)
            ->get('/director/leave-list')
            ->assertRedirect('/hrd/leave-list');

        $this->actingAs($directorUser)
            ->get('/director/leave-list')
            ->assertOk();

        $this->actingAs($directorUser)
            ->get('/hrd/leave-application')
            ->assertRedirect('/director/leave-application');
    }

    private function loginRequest(array $payload)
    {
        $this->get('/login');
        $csrfToken = session()->token();

        return $this->withHeader('X-CSRF-TOKEN', $csrfToken)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson('/api/auth/login', $payload);
    }

    private function createUser(string $email, string $plainPassword, string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $email,
            'password' => Hash::make($plainPassword),
            'role' => $role,
        ]);
    }
}
