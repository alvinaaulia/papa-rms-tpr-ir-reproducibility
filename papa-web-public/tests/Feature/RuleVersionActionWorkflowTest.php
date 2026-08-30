<?php

namespace Tests\Feature;

use App\Models\Rules\Rule;
use App\Models\Rules\RuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RuleVersionActionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['users', 'rules', 'rule_versions'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                $this->markTestSkipped("Table '{$tableName}' belum tersedia pada database test.");
            }
        }
    }

    public function test_approved_rule_waiting_for_activation_only_shows_activate_and_locked_edit_actions(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_DRAFT,
            RuleVersion::APPROVAL_APPROVED,
        );

        $this->actingAs($hrd)
            ->get(route('hrd.rules.show', $ruleVersion))
            ->assertOk()
            ->assertSeeText('Aktifkan Aturan')
            ->assertSeeText('Edit Terkunci')
            ->assertDontSeeText('Lanjutkan Draft')
            ->assertDontSeeText('Buat Versi Baru')
            ->assertDontSeeText('Nonaktifkan Aturan');
    }

    public function test_approved_rule_version_cannot_be_opened_in_edit_form(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_DRAFT,
            RuleVersion::APPROVAL_APPROVED,
        );

        $this->actingAs($hrd)
            ->get(route('hrd.rules.edit', $ruleVersion))
            ->assertRedirect(route('hrd.rules.show', $ruleVersion))
            ->assertSessionHas('error', 'Versi aturan yang sudah approved tidak dapat diedit.');
    }

    public function test_active_rule_only_shows_new_version_and_deactivate_actions(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_ACTIVE,
            RuleVersion::APPROVAL_APPROVED,
        );

        $this->actingAs($hrd)
            ->get(route('hrd.rules.show', $ruleVersion))
            ->assertOk()
            ->assertSeeText('Buat Versi Baru')
            ->assertSeeText('Nonaktifkan Aturan')
            ->assertDontSeeText('Aktifkan Aturan')
            ->assertDontSeeText('Edit Terkunci');
    }

    public function test_rejected_draft_rule_shows_repair_action_instead_of_waiting_approval(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_DRAFT,
            RuleVersion::APPROVAL_REJECTED,
        );

        $this->actingAs($hrd)
            ->get(route('hrd.rules.show', $ruleVersion))
            ->assertOk()
            ->assertSeeText('Rejected')
            ->assertSeeText('Perbaiki Aturan')
            ->assertSeeText('Rule ditolak')
            ->assertSee(route('hrd.rules.edit', $ruleVersion), false)
            ->assertDontSee('disabled>Menunggu Approval</button>', false);
    }

    public function test_pending_draft_rule_still_shows_waiting_approval_action(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_DRAFT,
            RuleVersion::APPROVAL_PENDING,
        );

        $this->actingAs($hrd)
            ->get(route('hrd.rules.show', $ruleVersion))
            ->assertOk()
            ->assertSeeText('Menunggu Approval')
            ->assertDontSeeText('Perbaiki Aturan');
    }

    public function test_hrd_can_deactivate_an_active_rule(): void
    {
        $hrd = $this->createHrd();
        $ruleVersion = $this->createRuleVersion(
            RuleVersion::STATUS_ACTIVE,
            RuleVersion::APPROVAL_APPROVED,
        );

        $this->actingAs($hrd)
            ->post(route('hrd.rules.disable', $ruleVersion))
            ->assertRedirect(route('hrd.rules.show', $ruleVersion))
            ->assertSessionHas('success', 'Aturan berhasil dinonaktifkan.');

        $this->assertSame(RuleVersion::STATUS_INACTIVE, $ruleVersion->fresh()->status);
    }

    public function test_activation_replaces_the_previous_active_version_atomically(): void
    {
        $rule = Rule::create(['name' => 'Atomic Activation Rule']);
        $previous = $this->createVersionForRule($rule, 1, RuleVersion::STATUS_ACTIVE, RuleVersion::APPROVAL_APPROVED);
        $candidate = $this->createVersionForRule($rule, 2, RuleVersion::STATUS_DRAFT, RuleVersion::APPROVAL_APPROVED);

        $activated = $candidate->activate();

        $this->assertSame(RuleVersion::STATUS_ACTIVE, $activated->status);
        $this->assertNotNull($activated->activated_at);
        $this->assertSame(RuleVersion::STATUS_INACTIVE, $previous->fresh()->status);
        $this->assertNull($previous->fresh()->activated_at);
        $this->assertSame(1, RuleVersion::query()->where('rule_id', $rule->id)->active()->count());
    }

    public function test_failed_activation_keeps_the_previous_version_active(): void
    {
        $rule = Rule::create(['name' => 'Activation Rollback Rule']);
        $previous = $this->createVersionForRule($rule, 1, RuleVersion::STATUS_ACTIVE, RuleVersion::APPROVAL_APPROVED);
        $candidate = $this->createVersionForRule($rule, 2, RuleVersion::STATUS_DRAFT, RuleVersion::APPROVAL_PENDING);

        try {
            $candidate->activate();
            $this->fail('A non-approved rule version must not be activated.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Rule version must be APPROVED before activation.', $exception->getMessage());
        }

        $this->assertSame(RuleVersion::STATUS_ACTIVE, $previous->fresh()->status);
        $this->assertSame(RuleVersion::STATUS_DRAFT, $candidate->fresh()->status);
    }

    private function createHrd(): User
    {
        return User::create([
            'name' => 'HRD Rule Test',
            'email' => uniqid('hrd.rule.', true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => 'hrd',
        ]);
    }

    private function createRuleVersion(string $status, string $approvalStatus): RuleVersion
    {
        $rule = Rule::create([
            'name' => 'Aturan Lembur Freelancer',
        ]);

        return $this->createVersionForRule($rule, 1, $status, $approvalStatus);
    }

    private function createVersionForRule(
        Rule $rule,
        int $version,
        string $status,
        string $approvalStatus
    ): RuleVersion {
        return RuleVersion::create([
            'rule_id' => $rule->id,
            'version' => $version,
            'status' => $status,
            'approval_status' => $approvalStatus,
            'definition' => [
                'conditions' => [],
                'action' => [
                    'type' => 'SET_COMPONENT',
                    'code' => 'CMP_LEMBUR_FREELANCER',
                    'formula' => 'attendance.overtime_hours * rates.overtime_pay_for_freelancer',
                ],
            ],
            'activated_at' => $status === RuleVersion::STATUS_ACTIVE ? now() : null,
        ]);
    }
}
