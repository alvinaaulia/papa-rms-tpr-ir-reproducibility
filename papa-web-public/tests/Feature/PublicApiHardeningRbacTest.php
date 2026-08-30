<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class PublicApiHardeningRbacTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'master_documents',
            'activity_types',
            'master_leave_types',
        ]);
    }

    public function test_master_document_requires_authentication(): void
    {
        $this->getJson('/api/master-document')->assertStatus(401);
    }

    public function test_master_document_rejects_non_admin_role(): void
    {
        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/master-document')->assertStatus(403);
    }

    public function test_master_document_allows_hrd_role(): void
    {
        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/master-document')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_activity_types_is_director_only(): void
    {
        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/activity-types')->assertStatus(403);

        Sanctum::actingAs($this->createUser('direktur'));
        $this->getJson('/api/activity-types')
            ->assertOk();
    }

    public function test_leave_type_is_auth_only_and_can_be_accessed_by_employee(): void
    {
        $this->getJson('/api/leave-type')->assertStatus(401);

        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/leave-type')->assertOk();
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => ucfirst(str_replace(' ', '-', $role)) . ' User',
            'email' => uniqid($role . '.', true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }
}
