<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_execution_manifests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('execution_uuid')->unique();
            $table->unsignedBigInteger('salary_id')->unique();
            $table->uuid('employee_id');
            $table->string('payroll_period', 7);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('manifest_version', 16);
            $table->string('tpr_ir_schema_version', 16);
            $table->string('translator_version', 80);
            $table->string('engine_version', 80);
            $table->longText('facts_snapshot');
            $table->char('facts_sha256', 64);
            $table->longText('ruleset_snapshot');
            $table->char('ruleset_sha256', 64);
            $table->json('component_types_snapshot');
            $table->json('rule_version_ids');
            $table->json('rate_version_ids');
            $table->json('tax_version_ids');
            $table->json('version_binding_status');
            $table->json('rounding_policy');
            $table->string('hit_policy', 32);
            $table->longText('generated_grl');
            $table->char('generated_grl_sha256', 64);
            $table->char('original_output_sha256', 64);
            $table->char('manifest_sha256', 64)->nullable();
            $table->dateTimeTz('executed_at');
            $table->dateTimeTz('locked_at')->nullable();
            $table->timestampsTz();

            $table->foreign('salary_id')->references('ID_salary')->on('salary')->restrictOnDelete();
            $table->foreign('employee_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['employee_id', 'payroll_period'], 'payroll_manifest_employee_period_idx');
            $table->index('ruleset_sha256');
            $table->index('original_output_sha256');
            $table->index('executed_at');
        });

        Schema::create('payroll_execution_outputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manifest_id')->unique()->constrained('payroll_execution_manifests')->cascadeOnDelete();
            $table->json('components_snapshot');
            $table->json('summary_snapshot');
            $table->json('provenance_snapshot');
            $table->json('engine_response_snapshot');
            $table->char('output_sha256', 64);
            $table->timestampsTz();
            $table->index('output_sha256');
        });

        Schema::create('payroll_replay_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('replay_uuid')->unique();
            $table->foreignId('manifest_id')->constrained('payroll_execution_manifests')->restrictOnDelete();
            $table->string('mode', 32);
            $table->uuid('requested_by')->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 32);
            $table->char('original_output_sha256', 64);
            $table->char('replay_output_sha256', 64)->nullable();
            $table->unsignedInteger('difference_count')->default(0);
            $table->dateTimeTz('started_at');
            $table->dateTimeTz('finished_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->text('failure_message')->nullable();
            $table->unsignedBigInteger('latency_microseconds')->nullable();
            $table->unsignedBigInteger('snapshot_bytes')->nullable();
            $table->unsignedInteger('query_count')->default(0);
            $table->timestampsTz();

            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['manifest_id', 'started_at']);
            $table->index(['status', 'failure_code']);
        });

        Schema::create('payroll_replay_differences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('replay_run_id')->constrained('payroll_replay_runs')->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('difference_type', 80);
            $table->json('original_value')->nullable();
            $table->json('replayed_value')->nullable();
            $table->string('severity', 16)->default('ERROR');
            $table->timestampsTz();
            $table->index(['replay_run_id', 'difference_type'], 'replay_difference_run_type_idx');
        });

        Schema::create('payroll_replay_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('replay_run_id')->constrained('payroll_replay_runs')->cascadeOnDelete();
            $table->uuid('actor_id')->nullable();
            $table->string('action', 80);
            $table->json('metadata');
            $table->dateTimeTz('occurred_at');
            $table->timestampsTz();
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['replay_run_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_replay_audit_logs');
        Schema::dropIfExists('payroll_replay_differences');
        Schema::dropIfExists('payroll_replay_runs');
        Schema::dropIfExists('payroll_execution_outputs');
        Schema::dropIfExists('payroll_execution_manifests');
    }
};
