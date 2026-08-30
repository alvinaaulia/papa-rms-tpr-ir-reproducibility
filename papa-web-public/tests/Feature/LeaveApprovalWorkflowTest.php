<?php

namespace Tests\Feature;

use App\Models\Leave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class LeaveApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'leave',
        ]);
    }

    public function test_karyawan_leave_requires_director_decision_after_hrd_approval(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        Sanctum::actingAs($employee);
        $storeResponse = $this->postJson('/api/leave-employee', $this->leavePayload());
        $storeResponse->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'pending')
            ->assertJsonPath('data.status_director', 'pending');

        $leaveId = (int) $storeResponse->json('data.id');
        $this->assertNotNull($leaveId);

        Sanctum::actingAs($director);
        $this->postJson("/api/director/leaves/{$leaveId}/approve", $this->decisionPayload('Menunggu tahap HRD.'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        Sanctum::actingAs($hrd);
        $this->postJson("/api/hrd/leaves/{$leaveId}/approve", $this->decisionPayload('Dokumen cuti sudah lengkap.'))
            ->assertOk()
            ->assertJsonPath('data.status_hrd', 'approved')
            ->assertJsonPath('data.status_director', 'pending');

        $this->assertDatabaseHas('leave', [
            'id_leave' => $leaveId,
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($director);
        $directorQueueResponse = $this->getJson('/api/director/leaves');
        $directorQueueResponse->assertOk();
        $this->assertTrue(
            collect($directorQueueResponse->json('data'))->contains(fn ($item) => ($item['id'] ?? null) === $leaveId)
        );

        $directorHistoryResponse = $this->getJson('/api/director/leaves/approval-history');
        $directorHistoryResponse->assertOk();
        $this->assertFalse(
            collect($directorHistoryResponse->json('data'))->contains(fn ($item) => ($item['id'] ?? null) === $leaveId)
        );

        $this->postJson("/api/director/leaves/{$leaveId}/approve", $this->decisionPayload('Pengajuan sesuai kebijakan perusahaan.'))
            ->assertOk()
            ->assertJsonPath('data.status_director', 'approved');

        $this->assertDatabaseHas('leave', [
            'id_leave' => $leaveId,
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
        ]);

        $directorQueueAfterDecision = $this->getJson('/api/director/leaves')
            ->assertOk()
            ->json('data');
        $this->assertFalse(
            collect($directorQueueAfterDecision)->contains(fn ($item) => ($item['id'] ?? null) === $leaveId)
        );

        $directorHistoryAfterDecision = $this->getJson('/api/director/leaves/approval-history')
            ->assertOk()
            ->json('data');
        $this->assertTrue(
            collect($directorHistoryAfterDecision)->contains(fn ($item) => ($item['id'] ?? null) === $leaveId)
        );

        $this->postJson("/api/director/leaves/{$leaveId}/approve", $this->decisionPayload('Pengajuan sudah pernah diputuskan.'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_hrd_and_director_default_queue_only_show_ready_items(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        $pmPending = $this->createLeave($employee->id, [
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);
        $readyForHrd = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);
        $readyForDirector = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
        ]);
        $legacyReadyForDirector = $this->createLeave($employee->id, [
            'status_pm' => 'pending',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($hrd);
        $hrdList = $this->getJson('/api/hrd/leaves')
            ->assertOk()
            ->json('data');

        $this->assertIsArray($hrdList);
        $this->assertTrue(collect($hrdList)->contains(fn ($item) => ($item['id'] ?? null) === $readyForHrd->id_leave));

        Sanctum::actingAs($director);
        $directorList = $this->getJson('/api/director/leaves')
            ->assertOk()
            ->json('data');

        $this->assertIsArray($directorList);
        $this->assertTrue(collect($directorList)->contains(fn ($item) => ($item['id'] ?? null) === $readyForDirector->id_leave));
        $this->assertTrue(collect($directorList)->contains(fn ($item) => ($item['id'] ?? null) === $legacyReadyForDirector->id_leave));

        // Sanity check: status PM tidak lagi menjadi gate sebelum HRD.
        $this->assertTrue(collect($hrdList)->contains(fn ($item) => ($item['id'] ?? null) === $pmPending->id_leave));
    }

    public function test_pm_leave_approval_endpoints_are_disabled(): void
    {
        $projectManager = $this->createUser('project manager');
        $employee = $this->createUser('karyawan');

        $leave = $this->createLeave($employee->id, [
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($projectManager);
        $this->getJson('/api/pm/leaves/approval-list')
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->getJson('/api/pm/leaves/approval-history')
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->postJson("/api/pm/leaves/{$leave->id_leave}/approve", $this->decisionPayload('PM tidak lagi memproses cuti.'))
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->postJson("/api/pm/leaves/{$leave->id_leave}/reject", $this->decisionPayload('PM tidak lagi memproses cuti.'))
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');
    }

    public function test_leave_approval_requires_reason(): void
    {
        $hrd = $this->createUser('hrd');
        $employee = $this->createUser('karyawan');

        $leave = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($hrd);
        $this->postJson("/api/hrd/leaves/{$leave->id_leave}/approve", ['reason' => '   '])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonValidationErrors(['reason']);
    }

    public function test_approval_history_endpoints_only_return_processed_items(): void
    {
        $employee = $this->createUser('karyawan');
        $projectManager = $this->createUser('project manager');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        $hrdPending = $this->createLeave($employee->id, [
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);
        $hrdApprovedWaitingDirector = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
        ]);
        $directorApproved = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
        ]);
        $hrdRejected = $this->createLeave($employee->id, [
            'status_pm' => 'approved',
            'status_hrd' => 'rejected',
            'status_director' => 'rejected',
        ]);
        $stillPending = $this->createLeave($employee->id, [
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($projectManager);
        $this->getJson('/api/pm/leaves/approval-history')
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        Sanctum::actingAs($hrd);
        $hrdHistory = $this->getJson('/api/hrd/leaves/approval-history')
            ->assertOk()
            ->json('data');

        $this->assertTrue(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $hrdApprovedWaitingDirector->id_leave));
        $this->assertTrue(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $directorApproved->id_leave));
        $this->assertTrue(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $hrdRejected->id_leave));
        $this->assertFalse(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $hrdPending->id_leave));
        $this->assertFalse(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $stillPending->id_leave));

        Sanctum::actingAs($director);
        $directorHistory = $this->getJson('/api/director/leaves/approval-history')
            ->assertOk()
            ->json('data');

        $this->assertTrue(collect($directorHistory)->contains(fn ($item) => ($item['id'] ?? null) === $directorApproved->id_leave));
        $this->assertTrue(collect($directorHistory)->contains(fn ($item) => ($item['id'] ?? null) === $hrdRejected->id_leave));
        $this->assertFalse(collect($directorHistory)->contains(fn ($item) => ($item['id'] ?? null) === $hrdApprovedWaitingDirector->id_leave));
        $this->assertFalse(collect($directorHistory)->contains(fn ($item) => ($item['id'] ?? null) === $stillPending->id_leave));
    }

    public function test_hrd_rejection_finalizes_leave_for_hrd_and_director_history(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        Sanctum::actingAs($employee);
        $storeResponse = $this->postJson('/api/leave-employee', $this->leavePayload());
        $storeResponse->assertCreated();

        $leaveId = (int) $storeResponse->json('data.id');
        $this->assertNotNull($leaveId);

        Sanctum::actingAs($hrd);
        $this->postJson("/api/hrd/leaves/{$leaveId}/reject", $this->decisionPayload('Permohonan cuti tidak dapat dilanjutkan.'))
            ->assertOk()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'rejected')
            ->assertJsonPath('data.status_director', 'rejected');

        $this->postJson("/api/hrd/leaves/{$leaveId}/approve", $this->decisionPayload('Tidak boleh lolos setelah ditolak HRD.'))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $hrdHistory = $this->getJson('/api/hrd/leaves/approval-history')->assertOk()->json('data');
        $this->assertTrue(collect($hrdHistory)->contains(fn ($item) => ($item['id'] ?? null) === $leaveId));

        Sanctum::actingAs($director);
        $directorQueue = $this->getJson('/api/director/leaves')->assertOk()->json('data');
        $this->assertFalse(collect($directorQueue)->contains(fn ($item) => ($item['id'] ?? null) === $leaveId));

        $directorHistory = $this->getJson('/api/director/leaves/approval-history')->assertOk()->json('data');
        $this->assertTrue(collect($directorHistory)->contains(fn ($item) => ($item['id'] ?? null) === $leaveId));
    }

    public function test_submission_routes_initialize_the_correct_approval_stage_for_each_role(): void
    {
        $employee = $this->createUser('karyawan');
        $projectManager = $this->createUser('project manager');
        $hrd = $this->createUser('hrd');

        $this->postJson('/api/leave-employee', $this->leavePayload())
            ->assertUnauthorized();

        Sanctum::actingAs($employee);
        $this->postJson('/api/leave-employee', $this->leavePayload())
            ->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'pending')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'hrd');

        Sanctum::actingAs($projectManager);
        $this->postJson('/api/pm/leaves', $this->leavePayload())
            ->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'pending')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'hrd');

        Sanctum::actingAs($hrd);
        $this->postJson('/api/hrd/my-leaves', $this->leavePayload())
            ->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'approved')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'director');

        $this->postJson('/api/leave-employee', $this->leavePayload())
            ->assertForbidden();
    }

    public function test_leave_submission_validates_required_fields_and_date_order(): void
    {
        $employee = $this->createUser('karyawan');
        Sanctum::actingAs($employee);

        $this->postJson('/api/leave-employee', [
            'leave_type' => 'Cuti Tahunan',
            'reason' => '   ',
            'start_of_leave' => now()->addDays(3)->toDateString(),
            'end_of_leave' => now()->addDay()->toDateString(),
            'leave_address' => '   ',
            'phone_number' => '   ',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'reason',
                'end_of_leave',
                'leave_address',
                'phone_number',
            ]);
    }

    public function test_leave_detail_is_limited_to_owner_and_authorized_approvers(): void
    {
        $owner = $this->createUser('karyawan');
        $otherEmployee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner->id, [
            'status_pm' => 'approved',
        ]);

        Sanctum::actingAs($owner);
        $this->getJson("/api/leaves/{$leave->id_leave}")
            ->assertOk()
            ->assertJsonPath('data.id', $leave->id_leave);

        Sanctum::actingAs($otherEmployee);
        $this->getJson("/api/leaves/{$leave->id_leave}")
            ->assertForbidden();

        Sanctum::actingAs($hrd);
        $this->getJson("/api/leaves/{$leave->id_leave}")
            ->assertOk()
            ->assertJsonPath('data.id', $leave->id_leave);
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

    /**
     * @param  array<string, string|int>  $overrides
     */
    private function createLeave(string $userId, array $overrides = []): Leave
    {
        $defaults = [
            'id_user' => $userId,
            'leave_type' => 'Cuti Tahunan',
            'reason' => 'Tes alur cuti',
            'start_of_leave' => now()->addDays(1)->toDateString(),
            'end_of_leave' => now()->addDays(3)->toDateString(),
            'amount_of_leave' => 3,
            'notes' => null,
            'leave_address' => 'Bandung',
            'phone_number' => '081234567890',
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ];

        return Leave::create(array_merge($defaults, $overrides));
    }

    /**
     * @return array<string, string>
     */
    private function leavePayload(): array
    {
        return [
            'leave_type' => 'Cuti Tahunan',
            'reason' => 'Keperluan keluarga',
            'start_of_leave' => now()->addDays(1)->toDateString(),
            'end_of_leave' => now()->addDays(2)->toDateString(),
            'notes' => 'Mohon approval',
            'leave_address' => 'Yogyakarta',
            'phone_number' => '081234567890',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function decisionPayload(string $reason): array
    {
        return ['reason' => $reason];
    }
}
