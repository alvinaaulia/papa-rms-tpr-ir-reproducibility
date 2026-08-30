<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_replay_runs', function (Blueprint $table): void {
            $table->uuid('request_id')->nullable()->unique()->after('replay_uuid');
            $table->uuid('laravel_correlation_id')->nullable()->unique()->after('request_id');
            $table->uuid('go_request_id')->nullable()->after('laravel_correlation_id');
            $table->uuid('translator_trace_id')->nullable()->after('go_request_id');
            $table->uuid('grule_execution_id')->nullable()->after('translator_trace_id');
            $table->string('correlation_status', 40)->nullable()->after('grule_execution_id');
            $table->json('runtime_correlation_events')->nullable()->after('correlation_status');
            $table->json('forbidden_lookup_trace')->nullable()->after('runtime_correlation_events');
            $table->json('rounding_trace')->nullable()->after('forbidden_lookup_trace');
        });

        Schema::table('payroll_replay_audit_logs', function (Blueprint $table): void {
            $table->uuid('correlation_id')->nullable()->after('actor_id');
            $table->index(['correlation_id', 'occurred_at'], 'replay_audit_correlation_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_replay_audit_logs', function (Blueprint $table): void {
            $table->dropIndex('replay_audit_correlation_idx');
            $table->dropColumn('correlation_id');
        });

        Schema::table('payroll_replay_runs', function (Blueprint $table): void {
            $table->dropUnique(['request_id']);
            $table->dropUnique(['laravel_correlation_id']);
            $table->dropColumn([
                'request_id', 'laravel_correlation_id', 'go_request_id', 'translator_trace_id',
                'grule_execution_id', 'correlation_status', 'runtime_correlation_events',
                'forbidden_lookup_trace', 'rounding_trace',
            ]);
        });
    }
};
