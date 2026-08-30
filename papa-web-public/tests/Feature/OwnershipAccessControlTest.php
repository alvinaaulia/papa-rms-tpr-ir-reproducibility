<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\MasterSalary;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class OwnershipAccessControlTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'contract',
            'master_salary',
            'salary',
        ]);
    }

    public function test_employee_cannot_access_other_employee_salary_scope(): void
    {
        $owner = $this->createUser('karyawan', 'owner');
        $otherEmployee = $this->createUser('karyawan', 'other');

        $masterSalary = $this->createMasterSalaryFor($owner);
        $salary = $this->createSalaryFor($masterSalary);

        Sanctum::actingAs($otherEmployee);

        $this->getJson('/api/salary/user/' . $owner->id)->assertStatus(403);
        $this->getJson('/api/salary/detail/' . $salary->ID_salary)->assertStatus(403);
        $this->deleteJson('/api/salary/' . $salary->ID_salary)->assertStatus(403);
    }

    public function test_hrd_can_access_any_employee_salary_scope(): void
    {
        $owner = $this->createUser('karyawan', 'owner');
        $hrd = $this->createUser('hrd', 'hrd');

        $masterSalary = $this->createMasterSalaryFor($owner);
        $salary = $this->createSalaryFor($masterSalary);

        Sanctum::actingAs($hrd);

        $this->getJson('/api/salary/user/' . $owner->id)->assertOk();
        $this->getJson('/api/salary/detail/' . $salary->ID_salary)->assertOk();
    }

    public function test_employee_owner_cannot_mutate_own_salary_scope(): void
    {
        $owner = $this->createUser('karyawan', 'owner');

        $masterSalary = $this->createMasterSalaryFor($owner);
        $salary = $this->createSalaryFor($masterSalary);

        Sanctum::actingAs($owner);

        $this->postJson('/api/salary', [
            'id_master_salary' => $masterSalary->id_master_salary,
            'salary_date' => '2026-05-31',
        ])->assertStatus(403);

        $this->deleteJson('/api/salary/' . $salary->ID_salary)->assertStatus(403);
    }

    public function test_generated_salary_transfer_proof_cannot_be_updated(): void
    {
        $owner = $this->createUser('karyawan', 'owner');
        $hrd = $this->createUser('hrd', 'hrd');

        $masterSalary = $this->createMasterSalaryFor($owner);
        $salary = $this->createSalaryFor($masterSalary);

        Sanctum::actingAs($hrd);

        $this->postJson('/api/salary/' . $salary->ID_salary . '/update-proof')
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_employee_cannot_open_other_employee_contract_detail(): void
    {
        $owner = $this->createUser('karyawan', 'owner');
        $otherEmployee = $this->createUser('karyawan', 'other');
        $contract = $this->createContractFor($owner, 'approved');

        Sanctum::actingAs($otherEmployee);

        $this->getJson('/api/contracts/' . $contract->id_contract)->assertStatus(403);
        $this->getJson('/api/employee/contracts/' . $contract->id_contract)->assertStatus(404);
        $this->postJson('/api/employee/contracts/' . $contract->id_contract . '/approve-employee')->assertStatus(403);
    }

    public function test_hrd_can_open_employee_contract_detail(): void
    {
        $owner = $this->createUser('karyawan', 'owner');
        $hrd = $this->createUser('hrd', 'hrd');
        $contract = $this->createContractFor($owner, 'approved');

        Sanctum::actingAs($hrd);

        $this->getJson('/api/contracts/' . $contract->id_contract)->assertOk();
    }

    public function test_pm_cannot_approve_other_pm_contract(): void
    {
        $ownerPm = $this->createUser('project manager', 'owner-pm');
        $otherPm = $this->createUser('project manager', 'other-pm');
        $contract = $this->createContractFor($ownerPm, 'approved');

        Sanctum::actingAs($otherPm);

        $this->postJson('/api/pm/contracts/' . $contract->id_contract . '/approve-pm')->assertStatus(403);
    }

    private function createUser(string $role, string $key): User
    {
        return User::create([
            'name' => ucfirst($key) . ' ' . ucfirst(str_replace(' ', '-', $role)),
            'email' => $key . '.' . uniqid('', true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    private function createMasterSalaryFor(User $user): MasterSalary
    {
        return MasterSalary::create([
            'id_user' => $user->id,
            'employee_category' => 'karyawan_tetap',
            'salary_amount' => 5000000,
            'pph21' => 250000,
            'net_salary' => 4750000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-31',
        ]);
    }

    private function createSalaryFor(MasterSalary $masterSalary): Salary
    {
        return Salary::create([
            'ID_master_salary' => $masterSalary->id_master_salary,
            'salary_amount' => 4750000,
            'gross_salary' => 5000000,
            'total_deductions' => 250000,
            'calculation_facts' => [],
            'rule_engine_result' => [],
            'salary_date' => Carbon::parse('2026-05-31')->toDateString(),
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
