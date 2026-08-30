<?php

namespace Tests\Feature;

use App\Models\Overtime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class OvertimeApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'overtime',
        ]);
    }

    public function test_employee_overtime_goes_from_hrd_queue_to_director_queue_and_can_be_fully_approved(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        Sanctum::actingAs($employee);
        $storeResponse = $this->postJson('/api/overtime-employee', $this->overtimePayload());

        $storeResponse->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'pending')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'hrd')
            ->assertJsonPath('data.status', 'pending');

        $overtimeId = $storeResponse->json('data.id');
        $this->assertNotEmpty($overtimeId);

        Sanctum::actingAs($hrd);
        $hrdQueueResponse = $this->getJson('/api/hrd/overtimes/approval-list');

        $hrdQueueResponse->assertOk();
        $hrdQueueData = $hrdQueueResponse->json('data');
        $this->assertIsArray($hrdQueueData);
        $queueItem = collect($hrdQueueData)->firstWhere('id', $overtimeId);
        $this->assertNotNull($queueItem);
        $this->assertTrue((bool) ($queueItem['can_take_action'] ?? false));

        $hrdApproveResponse = $this->postJson("/api/hrd/overtimes/{$overtimeId}/approve");
        $hrdApproveResponse->assertOk()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'approved')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'director')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('overtime', [
            'id_overtime' => $overtimeId,
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($director);
        $directorQueueResponse = $this->getJson('/api/director/overtimes/approval-list');
        $directorQueueResponse->assertOk();

        $directorQueueItem = collect($directorQueueResponse->json('data'))->firstWhere('id', $overtimeId);
        $this->assertNotNull($directorQueueItem);
        $this->assertTrue((bool) ($directorQueueItem['can_take_action'] ?? false));

        $this->postJson("/api/director/overtimes/{$overtimeId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status_director', 'approved')
            ->assertJsonPath('data.current_approval_stage', 'completed')
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('overtime', [
            'id_overtime' => $overtimeId,
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
            'status' => 'approved',
        ]);
    }

    public function test_pm_overtime_submission_requires_hrd_and_director_approval_and_pm_approval_is_disabled(): void
    {
        $pm = $this->createUser('project manager');
        $hrd = $this->createUser('hrd');

        Sanctum::actingAs($pm);
        $pmStoreResponse = $this->postJson('/api/pm/overtimes', $this->overtimePayload());

        $pmStoreResponse->assertCreated()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'pending')
            ->assertJsonPath('data.status_director', 'pending')
            ->assertJsonPath('data.current_approval_stage', 'hrd')
            ->assertJsonPath('data.status', 'pending');

        $overtimeId = $pmStoreResponse->json('data.id');
        $this->assertNotEmpty($overtimeId);

        $this->getJson('/api/pm/approvals')
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->postJson("/api/pm/overtimes/{$overtimeId}/approve")
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->postJson("/api/pm/overtimes/{$overtimeId}/reject")
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        Sanctum::actingAs($hrd);
        $hrdQueueResponse = $this->getJson('/api/hrd/overtimes/approval-list');

        $hrdQueueResponse->assertOk();
        $hrdQueueData = $hrdQueueResponse->json('data');
        $this->assertIsArray($hrdQueueData);
        $this->assertTrue(collect($hrdQueueData)->contains(fn ($item) => ($item['id'] ?? null) === $overtimeId));
    }

    public function test_hrd_rejection_is_final_and_visible_in_rejected_histories(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('direktur');

        Sanctum::actingAs($employee);
        $storeResponse = $this->postJson('/api/overtime-employee', $this->overtimePayload());
        $storeResponse->assertCreated();
        $overtimeId = $storeResponse->json('data.id');
        $this->assertNotEmpty($overtimeId);

        Sanctum::actingAs($hrd);
        $hrdRejectResponse = $this->postJson("/api/hrd/overtimes/{$overtimeId}/reject");
        $hrdRejectResponse->assertOk()
            ->assertJsonPath('data.status_pm', 'approved')
            ->assertJsonPath('data.status_hrd', 'rejected')
            ->assertJsonPath('data.status_director', 'rejected')
            ->assertJsonPath('data.status', 'rejected');

        $hrdPendingQueueResponse = $this->getJson('/api/hrd/overtimes/approval-list?status_hrd=pending');
        $hrdPendingQueueResponse->assertOk();
        $this->assertFalse(
            collect($hrdPendingQueueResponse->json('data'))->contains(
                fn ($item) => ($item['id'] ?? null) === $overtimeId
            )
        );

        $hrdRejectedHistoryResponse = $this->getJson('/api/hrd/overtimes/approval-list?status_hrd=rejected');
        $hrdRejectedHistoryResponse->assertOk();
        $this->assertTrue(
            collect($hrdRejectedHistoryResponse->json('data'))->contains(
                fn ($item) => ($item['id'] ?? null) === $overtimeId
            )
        );

        $this->assertDatabaseHas('overtime', [
            'id_overtime' => $overtimeId,
            'status_pm' => 'approved',
            'status_hrd' => 'rejected',
            'status_director' => 'rejected',
            'status' => 'rejected',
        ]);

        Sanctum::actingAs($director);
        $this->postJson("/api/director/overtimes/{$overtimeId}/approve")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_legacy_employee_overtime_with_pending_pm_status_still_appears_in_hrd_queue(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');

        $overtime = Overtime::create([
            'id_user' => $employee->id,
            'date' => now()->addDay()->toDateString(),
            'start_overtime' => '18:00',
            'end_overtime' => '20:00',
            'total_overtime' => 120,
            'description' => 'Data lama yang tertahan di tahap PM',
            'status' => 'pending',
            'status_pm' => 'pending',
            'status_hrd' => 'pending',
        ]);

        Sanctum::actingAs($hrd);

        $response = $this->getJson('/api/hrd/overtimes/approval-list');
        $response->assertOk();

        $queueItem = collect($response->json('data'))->firstWhere('id', $overtime->id_overtime);
        $this->assertNotNull($queueItem);
        $this->assertSame('approved', $queueItem['status_pm']);
        $this->assertSame('hrd', $queueItem['current_approval_stage']);
        $this->assertTrue((bool) $queueItem['can_take_action']);
    }

    public function test_legacy_employee_overtime_with_rejected_pm_status_can_still_be_processed_by_hrd(): void
    {
        $employee = $this->createUser('karyawan');
        $hrd = $this->createUser('hrd');

        $overtime = Overtime::create([
            'id_user' => $employee->id,
            'date' => now()->addDay()->toDateString(),
            'start_overtime' => '18:00',
            'end_overtime' => '20:00',
            'total_overtime' => 120,
            'description' => 'Data lama dengan status PM rejected',
            'status' => 'pending',
            'status_pm' => 'rejected',
            'status_hrd' => 'pending',
            'status_director' => 'pending',
        ]);

        Sanctum::actingAs($hrd);

        $this->postJson("/api/hrd/overtimes/{$overtime->id_overtime}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('overtime', [
            'id_overtime' => $overtime->id_overtime,
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
        ]);
    }

    public function test_employee_and_pm_can_upload_image_proof_with_overtime_submission(): void
    {
        Storage::fake('public');

        foreach ([
            ['role' => 'karyawan', 'endpoint' => '/api/overtime-employee'],
            ['role' => 'project manager', 'endpoint' => '/api/pm/overtimes'],
        ] as $submission) {
            $user = $this->createUser($submission['role']);
            Sanctum::actingAs($user);

            $response = $this->post(
                $submission['endpoint'],
                array_merge($this->overtimePayload(), [
                    'proof' => UploadedFile::fake()->image('bukti-lembur.png', 120, 120),
                ]),
                ['Accept' => 'application/json'],
            );

            $response->assertCreated();

            $proofUrl = (string) $response->json('data.proof_url');
            $this->assertStringStartsWith('/storage/overtime_proofs/', $proofUrl);
            Storage::disk('public')->assertExists(
                str_replace('/storage/', '', $proofUrl),
            );
        }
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
     * @return array<string, string>
     */
    private function overtimePayload(): array
    {
        return [
            'date' => now()->addDay()->toDateString(),
            'start_overtime' => '18:00',
            'end_overtime' => '20:00',
            'description' => 'Penyelesaian tugas proyek',
        ];
    }
}
