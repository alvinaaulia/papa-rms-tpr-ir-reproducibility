<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class AuthGroupRoleScopingTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'projects',
            'tasks',
            'presence',
        ]);
    }

    public function test_tasks_endpoint_requires_pm_role(): void
    {
        $this->getJson('/api/tasks')->assertStatus(401);

        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/tasks')->assertStatus(403);

        $pm = $this->createUser('project manager');
        $project = Project::create(['name' => 'RBAC Task Project']);
        ProjectTeam::create([
            'id_project' => $project->id_project,
            'id_user' => $pm->id,
            'role_in_project' => 'pm',
            'is_project_manager' => true,
        ]);

        Sanctum::actingAs($pm);
        $this->getJson('/api/tasks?id_project='.$project->id_project)
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_hrd_project_detail_route_requires_hrd_role(): void
    {
        $this->getJson('/api/detail-projects-hrd/non-existent-project')->assertStatus(401);

        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/detail-projects-hrd/non-existent-project')->assertStatus(403);

        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/detail-projects-hrd/non-existent-project')
            ->assertStatus(404);
    }

    public function test_generate_pdf_requires_director_role(): void
    {
        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/generate-pdf')->assertStatus(403);

        Sanctum::actingAs($this->createUser('direktur'));
        $this->getJson('/api/generate-pdf')
            ->assertStatus(422);
    }

    public function test_presence_recap_employees_allows_director_and_hrd(): void
    {
        $this->getJson('/api/presence-recap/employees')->assertStatus(401);

        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/presence-recap/employees')->assertStatus(403);

        Sanctum::actingAs($this->createUser('direktur'));
        $this->getJson('/api/presence-recap/employees')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/presence-recap/employees')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_presence_recap_employee_allows_pm_and_karyawan(): void
    {
        $this->getJson('/api/presence-recap/employee')->assertStatus(401);

        Sanctum::actingAs($this->createUser('hrd'));
        $this->getJson('/api/presence-recap/employee')->assertStatus(403);

        Sanctum::actingAs($this->createUser('karyawan'));
        $this->getJson('/api/presence-recap/employee')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        Sanctum::actingAs($this->createUser('pm'));
        $this->getJson('/api/presence-recap/employee')
            ->assertOk()
            ->assertJsonPath('status', 'success');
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
