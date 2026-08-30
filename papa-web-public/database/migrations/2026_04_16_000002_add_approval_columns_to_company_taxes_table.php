<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('DRAFT')->after('is_active');
            $table->uuid('submitted_by')->nullable()->after('approval_status');
            $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            $table->uuid('approved_by')->nullable()->after('submitted_at');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->uuid('rejected_by')->nullable()->after('approved_at');
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            $table->text('decision_notes')->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('company_taxes', function (Blueprint $table) {
            $table->dropColumn([
                'approval_status',
                'submitted_by',
                'submitted_at',
                'approved_by',
                'approved_at',
                'rejected_by',
                'rejected_at',
                'decision_notes',
            ]);
        });
    }
};
