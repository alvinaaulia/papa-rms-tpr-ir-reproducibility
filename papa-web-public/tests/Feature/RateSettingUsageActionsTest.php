<?php

namespace Tests\Feature;

use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\Rule;
use App\Models\Rules\RuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RateSettingUsageActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardRequiredTables();
    }

    public function test_used_rate_setting_is_archived_instead_of_deleted(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('overtime_per_hour', true);
        $this->createRuleReferencingRateKey('overtime_per_hour');

        $this->actingAs($hrd)
            ->delete(route('hrd.rate-settings.destroy', $rateSetting))
            ->assertRedirect(route('hrd.rate-settings'));

        $assertPayload = [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'is_active' => 0,
        ];
        if (Schema::hasColumn('payroll_rate_settings', 'status')) {
            $assertPayload['status'] = PayrollRateSetting::STATUS_ARCHIVED;
        }

        $this->assertDatabaseHas('payroll_rate_settings', $assertPayload);
    }

    public function test_unused_rate_setting_is_archived_instead_of_deleted(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('unpaid_leave_per_day', false);

        $this->actingAs($hrd)
            ->delete(route('hrd.rate-settings.destroy', $rateSetting))
            ->assertRedirect(route('hrd.rate-settings'));

        $assertPayload = [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'is_active' => 0,
        ];
        if (Schema::hasColumn('payroll_rate_settings', 'status')) {
            $assertPayload['status'] = PayrollRateSetting::STATUS_ARCHIVED;
        }

        $this->assertDatabaseHas('payroll_rate_settings', $assertPayload);
    }

    public function test_used_rate_setting_can_be_deactivated(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('late_deduction_per_minute', true);
        $this->createRuleReferencingRateKey('late_deduction_per_minute');

        $this->actingAs($hrd)
            ->post(route('hrd.rate-settings.deactivate', $rateSetting))
            ->assertRedirect(route('hrd.rate-settings.detail', $rateSetting));

        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'is_active' => 0,
        ]);
    }

    public function test_approved_rate_setting_can_be_deactivated_even_when_unused(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('overtime_per_minute', true);

        $this->actingAs($hrd)
            ->post(route('hrd.rate-settings.deactivate', $rateSetting))
            ->assertRedirect(route('hrd.rate-settings.detail', $rateSetting));

        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'is_active' => 0,
        ]);
    }

    public function test_inactive_approved_rate_detail_shows_new_version_and_inactive_status(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('performance_bonus_amount', false);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $rateSetting))
            ->assertOk()
            ->assertSeeText('Buat Versi Baru')
            ->assertSeeText('Sudah Nonaktif')
            ->assertDontSeeText('Edit');
    }

    public function test_active_approved_rate_detail_shows_new_version_and_deactivate_actions(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('late_deduction_per_minute', true);
        $this->createRuleReferencingRateKey('late_deduction_per_minute');

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $rateSetting))
            ->assertOk()
            ->assertSeeText('Buat Versi Baru')
            ->assertSeeText('Nonaktifkan')
            ->assertDontSeeText('Edit');
    }

    public function test_hrd_session_creates_rate_setting_as_draft_through_web_route(): void
    {
        $hrd = $this->createUser('hrd');

        $this->actingAs($hrd)
            ->postJson(route('hrd.rate-settings.store'), [
                'rate_key' => 'overtime_per_hour',
                'rate_name' => 'Tarif Lembur Baru',
                'rate_value' => 25000,
                'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
                'unit' => 'IDR/jam',
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Dibuat menggunakan sesi web HRD.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rate_key', 'overtime_per_hour')
            ->assertJsonPath('data.approval_status', PayrollRateSetting::APPROVAL_DRAFT);

        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_key' => 'overtime_per_hour',
            'rate_name' => 'Tarif Lembur Baru',
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'submitted_by' => null,
            'submitted_at' => null,
        ]);
    }

    public function test_new_version_from_approved_rate_is_prefilled_and_saved_as_draft(): void
    {
        $hrd = $this->createUser('hrd');
        $sourceRate = $this->createRateSetting('overtime_per_hour', true);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.create', [
                'source_rate_setting_id' => $sourceRate->rate_setting_id,
            ]))
            ->assertOk()
            ->assertSeeText('Versi Master Tarif Baru')
            ->assertSee('value="' . $sourceRate->rate_setting_id . '"', false)
            ->assertSee('value="overtime_per_hour"', false)
            ->assertSee('value="1000"', false);

        $response = $this->actingAs($hrd)
            ->postJson(route('hrd.rate-settings.store'), [
                'source_rate_setting_id' => $sourceRate->rate_setting_id,
                'rate_key' => $sourceRate->rate_key,
                'rate_name' => 'Tarif Lembur Versi Baru',
                'rate_value' => 1500,
                'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
                'unit' => 'IDR/jam',
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Draft pengganti versi approved.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.approval_status', PayrollRateSetting::APPROVAL_DRAFT)
            ->assertJsonPath('data.is_active', false);

        $draftId = (int) $response->json('data.rate_setting_id');

        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_setting_id' => $draftId,
            'rate_key' => $sourceRate->rate_key,
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'submitted_by' => null,
            'is_active' => 0,
        ]);
        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_setting_id' => $sourceRate->rate_setting_id,
            'approval_status' => PayrollRateSetting::APPROVAL_APPROVED,
            'is_active' => 1,
        ]);
    }

    public function test_future_effective_rate_approval_keeps_current_rate_until_effective_date(): void
    {
        $director = $this->createUser('director');
        $currentRate = $this->createRateSetting('overtime_per_hour', true);
        $futureEffectiveDate = now()->addMonth()->startOfDay();
        $futureRate = PayrollRateSetting::createNewVersion('overtime_per_hour', 2500, [
            'rate_name' => 'Tarif Lembur Bulan Depan',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => 'IDR/jam',
            'effective_date' => $futureEffectiveDate->toDateString(),
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($director)
            ->post(route('director-rate-settings.approve', $futureRate))
            ->assertRedirect(route('director-rate-settings.detail', $futureRate));

        $currentRate->refresh();
        $futureRate->refresh();

        $this->assertSame(PayrollRateSetting::STATUS_ACTIVE, $currentRate->status);
        $this->assertTrue((bool) $currentRate->is_active);
        $this->assertSame($futureEffectiveDate->copy()->subDay()->toDateString(), $currentRate->effective_until?->toDateString());
        $this->assertSame(PayrollRateSetting::STATUS_SCHEDULED, $futureRate->status);
        $this->assertFalse((bool) $futureRate->is_active);
        $this->assertNull($futureRate->active_rate_key);
        $this->assertSame($currentRate->rate_setting_id, PayrollRateSetting::currentForKey('overtime_per_hour', now())->rate_setting_id);
        $this->assertSame(
            $futureRate->rate_setting_id,
            PayrollRateSetting::currentForKey('overtime_per_hour', $futureEffectiveDate)->rate_setting_id
        );
    }

    public function test_hrd_and_director_approved_stats_count_every_approved_version(): void
    {
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('director');
        $firstApprovedVersion = $this->createRateSetting('overtime_per_hour', false);
        $firstApprovedVersion->update([
            'status' => PayrollRateSetting::STATUS_SUPERSEDED,
        ]);

        PayrollRateSetting::createNewVersion('overtime_per_hour', 1500, [
            'rate_name' => 'Rate overtime_per_hour v2',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => 'IDR/jam',
            'effective_date' => now()->subDay()->toDateString(),
            'approval_status' => PayrollRateSetting::APPROVAL_APPROVED,
            'status' => PayrollRateSetting::STATUS_INACTIVE,
        ]);

        PayrollRateSetting::createNewVersion('overtime_per_hour', 2000, [
            'rate_name' => 'Rate overtime_per_hour v3',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => 'IDR/jam',
            'effective_date' => now()->toDateString(),
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings'))
            ->assertOk()
            ->assertSeeText('Versi Tarif Approved')
            ->assertViewHas('summary', static function (array $summary): bool {
                return (int) ($summary['approved'] ?? 0) === 2;
            });

        $this->actingAs($director)
            ->get(route('director-rate-settings'))
            ->assertOk()
            ->assertSeeText('Versi Tarif Approved')
            ->assertViewHas('summary', static function (array $summary): bool {
                return (int) ($summary['approved'] ?? 0) === 2;
            });
    }

    public function test_draft_rate_detail_shows_submit_action_and_submission_sets_pending(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('overtime_per_hour', false);
        $rateSetting->update([
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
            'submitted_by' => null,
            'submitted_at' => null,
        ]);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $rateSetting->fresh()))
            ->assertOk()
            ->assertSee('<span class="status-pill status-approved">Earning</span>', false)
            ->assertSeeText('Edit')
            ->assertSeeText('Ajukan ke Direktur');

        $this->actingAs($hrd)
            ->post(route('hrd.rate-settings.submit', $rateSetting->fresh()))
            ->assertRedirect(route('hrd.rate-settings.detail', $rateSetting));

        $this->assertDatabaseHas('payroll_rate_settings', [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'submitted_by' => $hrd->id,
        ]);
        $this->assertNotNull($rateSetting->fresh()->submitted_at);
    }

    public function test_draft_version_for_used_rate_key_also_shows_submit_action(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('overtime_per_hour', false);
        $rateSetting->update([
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);
        $this->createRuleReferencingRateKey('overtime_per_hour');

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $rateSetting->fresh()))
            ->assertOk()
            ->assertSeeText('Edit')
            ->assertSeeText('Ajukan ke Direktur')
            ->assertDontSeeText('Buat Versi Baru')
            ->assertDontSeeText('Nonaktifkan');

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.edit', $rateSetting->fresh()))
            ->assertOk();
    }

    public function test_pending_rate_setting_cannot_be_edited(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('performance_bonus_amount', false);
        $rateSetting->update([
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'status' => PayrollRateSetting::STATUS_DRAFT,
            'submitted_by' => $hrd->id,
            'submitted_at' => now(),
        ]);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $rateSetting->fresh()))
            ->assertOk()
            ->assertDontSeeText('Edit');

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.edit', $rateSetting->fresh()))
            ->assertRedirect(route('hrd.rate-settings.detail', $rateSetting))
            ->assertSessionHas('error', 'Tarif sedang menunggu approval direktur dan tidak dapat diedit.');

        $this->actingAs($hrd)
            ->putJson(route('hrd.rate-settings.update', $rateSetting->fresh()), [
                'rate_key' => $rateSetting->rate_key,
                'rate_name' => 'Nama yang tidak boleh tersimpan',
                'rate_value' => 99999,
                'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
                'unit' => 'IDR',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Tarif sedang menunggu approval direktur dan tidak dapat diedit.');

        $this->assertDatabaseMissing('payroll_rate_settings', [
            'rate_setting_id' => $rateSetting->rate_setting_id,
            'rate_name' => 'Nama yang tidak boleh tersimpan',
        ]);
    }

    public function test_edit_rate_setting_hides_redundant_decimal_zeroes(): void
    {
        $hrd = $this->createUser('hrd');
        $rateSetting = $this->createRateSetting('performance_bonus_amount', false);
        $rateSetting->update([
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.edit', $rateSetting->fresh()))
            ->assertOk()
            ->assertSeeText('Identitas Tarif')
            ->assertSeeText('Nilai dan Periode Berlaku')
            ->assertSee('class="form-control select2 js-rate-key-select"', false)
            ->assertSee('id="rate_type_display"', false)
            ->assertSee('name="rate_type" id="rate_type"', false)
            ->assertSee('id="unit_display"', false)
            ->assertSee('name="unit" id="unit"', false)
            ->assertSee('name="rate_value"', false)
            ->assertSee('value="1000"', false)
            ->assertDontSee('value="1000.0000"', false);

        $rateSetting->update(['rate_value' => '3000.2500']);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.edit', $rateSetting->fresh()))
            ->assertOk()
            ->assertSee('value="3000.25"', false)
            ->assertDontSee('value="3000.2500"', false);
    }

    public function test_rule_builder_receives_active_system_and_custom_rate_variables(): void
    {
        $hrd = $this->createUser('hrd');

        $systemRate = $this->createRateSetting('overtime_per_hour', true);
        $systemRate->update(['rate_name' => 'Tarif Lembur Sistem']);

        $customRate = $this->createRateSetting('freelancer_weekend_bonus', true);
        $customRate->update(['rate_name' => 'Bonus Weekend Freelancer']);

        $inactiveRate = $this->createRateSetting('inactive_custom_rate', false);
        $inactiveRate->update(['rate_name' => 'Tarif Custom Nonaktif']);

        $this->actingAs($hrd)
            ->get(route('hrd.rules.create'))
            ->assertOk()
            ->assertSee('"value":"rates.overtime_per_hour"', false)
            ->assertSee('"label":"Tarif Lembur Sistem"', false)
            ->assertSee('"value":"rates.freelancer_weekend_bonus"', false)
            ->assertSee('"label":"Bonus Weekend Freelancer"', false)
            ->assertDontSee('rates.inactive_custom_rate', false)
            ->assertDontSee('Tarif Custom Nonaktif', false);
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' User',
            'email' => uniqid($role . '.', true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    private function createRateSetting(string $rateKey, bool $isActive): PayrollRateSetting
    {
        $payload = [
            'rate_key' => $rateKey,
            'rate_name' => 'Rate ' . $rateKey,
            'rate_value' => 1000,
            'unit' => 'IDR/jam',
            'effective_date' => now()->subDay()->toDateString(),
            'end_date' => null,
            'description' => 'Test rate setting',
            'is_active' => $isActive,
            'approval_status' => PayrollRateSetting::APPROVAL_APPROVED,
        ];

        if (Schema::hasColumn('payroll_rate_settings', 'status')) {
            $payload['status'] = $isActive ? PayrollRateSetting::STATUS_ACTIVE : PayrollRateSetting::STATUS_INACTIVE;
        }

        return PayrollRateSetting::create($payload);
    }

    private function createRuleReferencingRateKey(string $rateKey): void
    {
        $rule = Rule::create([
            'name' => 'Rule ' . $rateKey,
        ]);

        RuleVersion::create([
            'rule_id' => $rule->id,
            'version' => 1,
            'status' => RuleVersion::STATUS_ACTIVE,
            'approval_status' => RuleVersion::APPROVAL_APPROVED,
            'definition' => [
                'conditions' => [
                    [
                        'field' => 'employee.status',
                        'operator' => '==',
                        'value' => 'active',
                    ],
                ],
                'action' => [
                    'type' => 'ADD_COMPONENT',
                    'code' => 'CMP_TEST',
                    'formula' => "attendance.overtime_hours * rates.{$rateKey}",
                ],
            ],
        ]);
    }

    private function guardRequiredTables(): void
    {
        if (!app()->environment('testing')) {
            $this->markTestSkipped('Test ini hanya boleh dijalankan pada APP_ENV=testing.');
        }

        $requiredTables = ['users', 'rules', 'rule_versions', 'payroll_rate_settings'];
        foreach ($requiredTables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                $this->markTestSkipped("Table '{$tableName}' belum tersedia pada database test.");
            }
        }
    }
}
