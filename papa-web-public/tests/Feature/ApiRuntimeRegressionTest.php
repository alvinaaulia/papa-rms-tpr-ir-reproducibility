<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class ApiRuntimeRegressionTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'contract',
            'projects',
            'tasks',
        ]);
    }

    public function test_hrd_contracts_endpoint_returns_success(): void
    {
        Sanctum::actingAs($this->createUser('hrd'));

        $this->getJson('/api/contracts')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_director_daily_activities_endpoint_is_callable(): void
    {
        Sanctum::actingAs($this->createUser('direktur'));

        $this->getJson('/api/daily-activities-director')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_director_contract_approval_list_includes_mapped_fields(): void
    {
        $employee = $this->createUser('karyawan');
        $this->createContractFor($employee, 'process');

        Sanctum::actingAs($this->createUser('direktur'));

        $this->getJson('/api/contracts/approval-list')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.status_original', 'process')
            ->assertJsonPath('data.0.actions.0', 'approve');
    }

    public function test_employee_contract_list_includes_mapped_fields(): void
    {
        $employee = $this->createUser('karyawan');
        $this->createContractFor($employee, 'approved');

        Sanctum::actingAs($employee);

        $this->getJson('/api/employee/contracts')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.status_original', 'approved')
            ->assertJsonPath('data.0.actions.0', 'approve');
    }

    public function test_pm_contract_list_includes_mapped_fields(): void
    {
        $pm = $this->createUser('project manager');
        $this->createContractFor($pm, 'approved');

        Sanctum::actingAs($pm);

        $this->getJson('/api/pm/contracts')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.0.status_original', 'approved')
            ->assertJsonPath('data.0.actions.0', 'approve');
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

    private function createContractFor(User $user, string $status): Contract
    {
        return Contract::create([
            'id_user' => $user->id,
            'contract_number' => strtoupper(substr($status, 0, 3)) . '-' . uniqid(),
            'contract_date' => now()->toDateString(),
            'start_contract' => now()->subMonth()->toDateString(),
            'end_contract' => now()->addMonths(11)->toDateString(),
            'leave_stock' => 3,
            'status' => $status,
        ]);
    }
}
