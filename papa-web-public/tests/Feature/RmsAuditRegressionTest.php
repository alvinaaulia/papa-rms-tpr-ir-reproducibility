<?php

namespace Tests\Feature;

use App\Http\Controllers\Rules\RuleController;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\Rule;
use App\Models\Rules\RuleVersion;
use App\Models\User;
use App\Models\WorkScheduleSetting;
use Carbon\Carbon;
use Database\Seeders\WorkScheduleSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use Tests\TestCase;

class RmsAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_php_fallback_subtracts_deduction_with_decimal_precision(): void
    {
        $result = $this->invokePhpFallback('DEDUCTION', '23456.79');

        $this->assertSame('5000000.00', $result['summary']['gross_salary']);
        $this->assertSame('23456.79', $result['summary']['total_deductions']);
        $this->assertSame('4976543.21', $result['summary']['net_salary']);
    }

    public function test_php_fallback_adds_earning_with_decimal_precision(): void
    {
        $result = $this->invokePhpFallback('EARNING', '123456.78');

        $this->assertSame('5123456.78', $result['summary']['gross_salary']);
        $this->assertSame('0.00', $result['summary']['total_deductions']);
        $this->assertSame('5123456.78', $result['summary']['net_salary']);
    }

    public function test_same_business_day_rate_is_activated_even_while_app_clock_is_previous_utc_day(): void
    {
        config()->set('app.timezone', 'UTC');
        config()->set('payroll.business_timezone', 'Asia/Bangkok');
        Carbon::setTestNow(Carbon::parse('2026-08-22 20:32:00', 'UTC'));

        $director = $this->createUser('direktur');
        $rate = PayrollRateSetting::createNewVersion('overtime_per_hour', '25000.00', [
            'rate_name' => 'Tarif Hari Bisnis Bangkok',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            'effective_date' => '2026-08-23',
            'effective_from' => '2026-08-23',
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($director)
            ->post(route('director-rate-settings.approve', $rate))
            ->assertRedirect(route('director-rate-settings.detail', $rate));

        $rate->refresh();
        $this->assertSame(PayrollRateSetting::STATUS_ACTIVE, $rate->status);
        $this->assertTrue((bool) $rate->is_active);
        $this->assertSame('overtime_per_hour', $rate->active_rate_key);
    }

    public function test_rate_value_is_required_and_null_legacy_rate_cannot_be_submitted(): void
    {
        $hrd = $this->createUser('hrd');

        $this->actingAs($hrd)
            ->postJson(route('hrd.rate-settings.store'), [
                'rate_key' => 'overtime_per_hour',
                'rate_name' => 'Tarif Tanpa Nilai',
                'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
                'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rate_value');

        $legacyRate = PayrollRateSetting::createNewVersion('overtime_per_hour', null, [
            'rate_name' => 'Legacy Null Rate',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($hrd)
            ->post(route('hrd.rate-settings.submit', $legacyRate))
            ->assertSessionHasErrors('rate_value');
    }

    public function test_component_contract_is_enforced_by_backend(): void
    {
        $hrd = $this->createUser('hrd');
        $payload = [
            'component_code' => 'BAD-CODE',
            'component_name' => 'Komponen Tidak Valid',
            'component_type' => 'EARNING',
            'description' => 'Audit',
            'is_taxable' => false,
        ];

        $this->actingAs($hrd)
            ->postJson('/api/hrd/components', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('component_code');

        $payload['component_code'] = 'valid_component';
        $payload['description'] = str_repeat('x', 301);
        $this->actingAs($hrd)
            ->postJson('/api/hrd/components', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');

        $payload['description'] = 'Komponen valid yang dinormalisasi backend.';
        $this->actingAs($hrd)
            ->postJson('/api/hrd/components', $payload)
            ->assertCreated()
            ->assertJsonPath('data.component_code', 'VALID_COMPONENT');
    }

    public function test_director_dashboard_counts_pending_rates(): void
    {
        $director = $this->createUser('direktur');
        PayrollRateSetting::createNewVersion('overtime_per_hour', '25000.00', [
            'rate_name' => 'Tarif Menunggu Direktur',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            'approval_status' => PayrollRateSetting::APPROVAL_PENDING,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($director)
            ->get(route('dashboard-director'))
            ->assertOk()
            ->assertSeeText('Tarif: 1')
            ->assertViewHas('dashboardData', static fn (array $data): bool => (int) data_get($data, 'stats.rate_pending') === 1);
    }

    public function test_director_rule_list_reads_description_from_version_definition(): void
    {
        $director = $this->createUser('direktur');
        $rule = Rule::create(['name' => 'Aturan Dengan Deskripsi Audit']);
        RuleVersion::create([
            'rule_id' => $rule->id,
            'version' => 1,
            'status' => RuleVersion::STATUS_DRAFT,
            'approval_status' => RuleVersion::APPROVAL_PENDING,
            'definition' => [
                'conditions' => ['condition' => 'AND', 'rules' => []],
                'action' => ['type' => 'ADD_COMPONENT', 'code' => 'AUDIT_COMPONENT', 'formula' => '1000'],
                'meta' => ['description' => 'Deskripsi tersimpan di metadata versi.'],
            ],
        ]);

        $this->actingAs($director)
            ->get(route('rule-approval-director'))
            ->assertOk()
            ->assertSeeText('Deskripsi tersimpan di metadata versi.');
    }

    public function test_rate_history_preserves_each_version_name(): void
    {
        $hrd = $this->createUser('hrd');
        PayrollRateSetting::createNewVersion('overtime_per_hour', '1000.00', [
            'rate_name' => 'Nama Historis Versi Satu',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            'approval_status' => PayrollRateSetting::APPROVAL_APPROVED,
            'status' => PayrollRateSetting::STATUS_INACTIVE,
        ]);
        $latest = PayrollRateSetting::createNewVersion('overtime_per_hour', '2000.00', [
            'rate_name' => 'Nama Historis Versi Dua',
            'rate_type' => PayrollRateSetting::RATE_TYPE_EARNING,
            'unit' => PayrollRateSetting::UNIT_IDR_PER_HOUR,
            'approval_status' => PayrollRateSetting::APPROVAL_DRAFT,
            'status' => PayrollRateSetting::STATUS_DRAFT,
        ]);

        $this->actingAs($hrd)
            ->get(route('hrd.rate-settings.detail', $latest))
            ->assertOk()
            ->assertSeeText('Versi 1 - Nama Historis Versi Satu')
            ->assertSeeText('Versi 2 - Nama Historis Versi Dua');
    }

    public function test_default_work_schedule_seeder_is_complete_and_idempotent(): void
    {
        $this->seed(WorkScheduleSettingSeeder::class);
        $this->seed(WorkScheduleSettingSeeder::class);

        $this->assertSame(7, WorkScheduleSetting::query()->count());
        $this->assertSame(5, WorkScheduleSetting::query()->where('is_working_day', true)->count());
        $this->assertSame(2, WorkScheduleSetting::query()->where('is_working_day', false)->count());
    }

    private function invokePhpFallback(string $componentType, string $amount): array
    {
        $controller = app(RuleController::class);
        $method = new ReflectionMethod($controller, 'simulateWithPhpFallback');

        return $method->invoke($controller, [
            'conditions' => [
                'condition' => 'AND',
                'rules' => [
                    ['field' => 'employee.basic_salary', 'operator' => '>=', 'value' => 0],
                ],
            ],
            'action' => [
                'type' => 'ADD_COMPONENT',
                'code' => 'AUDIT_COMPONENT',
                'formula' => 'rates.audit_amount',
            ],
            'meta' => ['rule_version_id' => 99],
        ], [
            'employee' => ['basic_salary' => '5000000.00'],
            'rates' => ['audit_amount' => $amount],
        ], $componentType);
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' Audit User',
            'email' => uniqid($role . '.', true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }
}
