<?php

namespace Tests\Unit;

use App\Models\MasterSalary;
use App\Services\PayrollRuleEngineService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollBuildFactsAttendanceSourceUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payroll.work_start', '08:00');
        config()->set('payroll.work_end', '17:00');

        $this->guardMySqlTestingDatabase();

        DB::purge(config('database.default'));
        DB::reconnect(config('database.default'));

        $this->createMinimalTables();
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_build_facts_uses_database_attendance_when_records_exist(): void
    {
        $masterSalary = $this->createMasterSalary('user-db');

        DB::table('presence')->insert([
            'id_user' => 'user-db',
            'date' => '2026-05-06',
            'check_in' => '08:30:00',
            'check_out' => '17:00:00',
            'work_time' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('overtime')->insert([
            'id_overtime' => 'ot-db-1',
            'id_user' => 'user-db',
            'date' => '2026-05-06',
            'total_overtime' => 120,
            'status' => 'approved',
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'attendance' => [
                    'work_hours' => 99,
                    'work_minutes' => 999,
                    'late_minutes' => 999,
                    'unpaid_leave_days' => 9,
                    'overtime_minutes' => 999,
                ],
                'rates' => [
                    'overtime_per_minute' => 100,
                    'tax_flat_amount' => 50000,
                ],
                'prefer_manual_attendance' => false,
            ]
        );

        $this->assertSame('database', (string) data_get($facts, 'source.attendance_source'));
        $this->assertSame(510, (int) data_get($facts, 'attendance.work_minutes'));
        $this->assertSame(8.5, (float) data_get($facts, 'attendance.work_hours'));
        $this->assertSame(30, (int) data_get($facts, 'attendance.late_minutes'));
        $this->assertSame(120, (int) data_get($facts, 'attendance.overtime_minutes'));
        $this->assertSame(12000.0, (float) data_get($facts, 'components.OVERTIME_PAY'));
        $this->assertSame(1, (int) data_get($facts, 'source.db_summary.presence_records'));
        $this->assertSame(1, (int) data_get($facts, 'source.db_summary.approved_overtime_records'));
    }

    public function test_build_facts_uses_manual_override_when_prefer_manual_attendance_true(): void
    {
        $masterSalary = $this->createMasterSalary('user-manual-override');

        DB::table('presence')->insert([
            'id_user' => 'user-manual-override',
            'date' => '2026-05-06',
            'check_in' => '08:45:00',
            'check_out' => '17:00:00',
            'work_time' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('overtime')->insert([
            'id_overtime' => 'ot-manual-override-1',
            'id_user' => 'user-manual-override',
            'date' => '2026-05-06',
            'total_overtime' => 180,
            'status' => 'approved',
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'attendance' => [
                    'days_present' => 4,
                    'days_absent' => 1,
                    'work_hours' => 5.5,
                    'work_minutes' => 300,
                    'late_minutes' => 7,
                    'unpaid_leave_days' => 3,
                    'overtime_minutes' => 125,
                ],
                'rates' => [
                    'overtime_per_minute' => 200,
                    'tax_flat_amount' => 40000,
                ],
                'prefer_manual_attendance' => true,
            ]
        );

        $this->assertSame('manual_override', (string) data_get($facts, 'source.attendance_source'));
        $this->assertSame(4, (int) data_get($facts, 'attendance.days_present'));
        $this->assertSame(1, (int) data_get($facts, 'attendance.days_absent'));
        $this->assertSame(300, (int) data_get($facts, 'attendance.work_minutes'));
        $this->assertSame(5.5, (float) data_get($facts, 'attendance.work_hours'));
        $this->assertSame(7, (int) data_get($facts, 'attendance.late_minutes'));
        $this->assertSame(125, (int) data_get($facts, 'attendance.overtime_minutes'));
        $this->assertEqualsWithDelta(125 / 60, (float) data_get($facts, 'attendance.overtime_hours'), 0.000001);
        $this->assertSame(25000.0, (float) data_get($facts, 'components.OVERTIME_PAY'));
        $this->assertSame(1, (int) data_get($facts, 'source.db_summary.presence_records'));
    }

    public function test_build_facts_uses_overtime_per_hour_override_for_system_component(): void
    {
        $masterSalary = $this->createMasterSalary('user-hour-override');

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'attendance' => [
                    'overtime_minutes' => 60,
                ],
                'rates' => [
                    'overtime_per_hour' => 2500,
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame(2500.0, (float) data_get($facts, 'components.OVERTIME_PAY'));
        $this->assertSame(2500.0, (float) data_get($facts, 'rates.overtime_per_hour'));
    }

    public function test_build_facts_uses_manual_fallback_when_database_has_no_attendance_records(): void
    {
        $masterSalary = $this->createMasterSalary('user-manual-fallback');

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'attendance' => [
                    'days_present' => 1,
                    'days_absent' => 0,
                    'work_hours' => 8,
                    'work_minutes' => 480,
                    'late_minutes' => 11,
                    'unpaid_leave_days' => 2,
                    'overtime_minutes' => 60,
                ],
                'rates' => [
                    'overtime_per_minute' => 150,
                    'tax_flat_amount' => 30000,
                ],
                'prefer_manual_attendance' => false,
            ]
        );

        $this->assertSame('manual_fallback', (string) data_get($facts, 'source.attendance_source'));
        $this->assertSame(480, (int) data_get($facts, 'attendance.work_minutes'));
        $this->assertSame(8.0, (float) data_get($facts, 'attendance.work_hours'));
        $this->assertSame(11, (int) data_get($facts, 'attendance.late_minutes'));
        $this->assertSame(60, (int) data_get($facts, 'attendance.overtime_minutes'));
        $this->assertSame(1, (int) data_get($facts, 'attendance.overtime_hours'));
        $this->assertSame(9000.0, (float) data_get($facts, 'components.OVERTIME_PAY'));
        $this->assertSame(0, (int) data_get($facts, 'source.db_summary.presence_records'));
        $this->assertSame(0, (int) data_get($facts, 'source.db_summary.approved_overtime_records'));
        $this->assertSame(0, (int) data_get($facts, 'source.db_summary.approved_leave_records'));
    }

    public function test_build_facts_ignores_overtime_pending_director_approval(): void
    {
        $masterSalary = $this->createMasterSalary('user-director-pending');

        DB::table('overtime')->insert([
            'id_overtime' => 'ot-director-pending-1',
            'id_user' => 'user-director-pending',
            'date' => '2026-05-06',
            'total_overtime' => 120,
            'status' => 'approved',
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'rates' => [
                    'overtime_per_minute' => 100,
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame(0, (int) data_get($facts, 'attendance.overtime_minutes'));
        $this->assertSame(0.0, (float) data_get($facts, 'components.OVERTIME_PAY'));
        $this->assertSame(0, (int) data_get($facts, 'source.db_summary.approved_overtime_records'));
    }

    public function test_build_facts_sets_performance_score_from_master_salary_and_override(): void
    {
        $masterSalary = $this->createMasterSalary('user-score', 87.5);

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'rates' => [
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame(87.5, (float) data_get($facts, 'employee.performance_score'));

        $factsWithOverride = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'employee' => [
                    'performance_score' => 92,
                ],
                'rates' => [
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame(92, (int) data_get($factsWithOverride, 'employee.performance_score'));
    }

    public function test_build_facts_uses_requested_salary_date_as_payroll_effective_date(): void
    {
        $masterSalary = $this->createMasterSalary('user-effective-date');
        $masterSalary->period_start = '2026-06-01';
        $masterSalary->period_end = '2026-06-30';
        $masterSalary->save();

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-06-25'),
            [
                'rates' => [
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame('2026-06-25', (string) data_get($facts, 'salary_date'));
        $this->assertSame('2026-06-25', (string) data_get($facts, 'source.payroll_effective_date'));
        $this->assertSame('2026-06-30', (string) data_get($facts, 'source.period_end'));
    }

    public function test_build_facts_counts_approved_leave_overlap_using_weekdays_only(): void
    {
        $masterSalary = $this->createMasterSalary('user-leave-weekday');
        $masterSalary->period_start = '2026-05-08';
        $masterSalary->period_end = '2026-05-12';
        $masterSalary->save();

        DB::table('leave')->insert([
            'id_user' => 'user-leave-weekday',
            'leave_type' => 'Cuti Tahunan',
            'start_of_leave' => '2026-05-09',
            'end_of_leave' => '2026-05-10',
            'status_pm' => 'approved',
            'status_hrd' => 'approved',
            'status_director' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $facts = app(PayrollRuleEngineService::class)->buildFactsFromDatabase(
            $masterSalary,
            Carbon::parse('2026-05-31'),
            [
                'rates' => [
                    'tax_flat_amount' => 0,
                ],
            ]
        );

        $this->assertSame(3, (int) data_get($facts, 'source.db_summary.period_workdays'));
        $this->assertSame(3, (int) data_get($facts, 'attendance.days_absent'));
        $this->assertSame(0, (int) data_get($facts, 'attendance.unpaid_leave_days'));
        $this->assertSame(1, (int) data_get($facts, 'source.db_summary.approved_leave_records'));
    }

    private function createMasterSalary(string $userId, ?float $evaluationScore = null): MasterSalary
    {
        return MasterSalary::query()->create([
            'id_user' => $userId,
            'employee_category' => 'permanent',
            'salary_amount' => 2200000,
            'pph21' => 0,
            'net_salary' => 2200000,
            'tier_grade' => 'A1',
            'status' => 'active',
            'period_start' => '2026-05-06',
            'period_end' => '2026-05-06',
            'evaluation_score' => $evaluationScore,
        ]);
    }

    private function createMinimalTables(): void
    {
        Schema::dropAllTables();

        Schema::create('master_salary', function (Blueprint $table) {
            $table->bigIncrements('id_master_salary');
            $table->string('id_user')->nullable();
            $table->string('employee_category')->nullable();
            $table->decimal('salary_amount', 15, 2)->default(0);
            $table->decimal('pph21', 15, 2)->default(0);
            $table->decimal('net_salary', 15, 2)->default(0);
            $table->string('tier_grade', 50)->nullable();
            $table->decimal('evaluation_score', 5, 2)->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->text('assessment_notes')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('presence', function (Blueprint $table) {
            $table->bigIncrements('id_presence');
            $table->string('id_user');
            $table->date('date')->nullable();
            $table->string('check_in')->nullable();
            $table->string('check_out')->nullable();
            $table->integer('work_time')->default(0);
            $table->timestamps();
        });

        Schema::create('overtime', function (Blueprint $table) {
            $table->string('id_overtime')->primary();
            $table->string('id_user');
            $table->date('date')->nullable();
            $table->integer('total_overtime')->default(0);
            $table->string('status')->default('pending');
            $table->string('status_pm')->default('pending');
            $table->string('status_hrd')->default('pending');
            $table->string('status_director')->default('pending');
            $table->timestamps();
        });

        Schema::create('leave', function (Blueprint $table) {
            $table->bigIncrements('id_leave');
            $table->string('id_user');
            $table->string('leave_type')->nullable();
            $table->date('start_of_leave')->nullable();
            $table->date('end_of_leave')->nullable();
            $table->string('status_pm')->default('pending');
            $table->string('status_hrd')->default('pending');
            $table->string('status_director')->default('pending');
            $table->timestamps();
        });
    }

    private function guardMySqlTestingDatabase(): void
    {
        if (!app()->environment('testing')) {
            $this->markTestSkipped('Test ini hanya boleh dijalankan pada APP_ENV=testing.');
        }

        $defaultConnection = (string) config('database.default');
        if (strtolower($defaultConnection) !== 'mysql') {
            $this->markTestSkipped(
                "Test ini ditujukan untuk MySQL. Koneksi aktif saat ini: {$defaultConnection}."
            );
        }

        $databaseName = (string) config("database.connections.{$defaultConnection}.database");
        $normalizedDatabaseName = strtolower($databaseName);

        if (
            $databaseName === ''
            || (!str_contains($normalizedDatabaseName, 'test') && !str_contains($normalizedDatabaseName, 'testing'))
        ) {
            $this->markTestSkipped(
                "Nama database untuk test harus mengandung 'test' atau 'testing'. Saat ini: '{$databaseName}'."
            );
        }
    }
}
