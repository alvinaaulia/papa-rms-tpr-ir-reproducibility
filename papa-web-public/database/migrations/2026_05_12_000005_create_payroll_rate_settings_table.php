<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_rate_settings', function (Blueprint $table) {
            $table->bigIncrements('rate_setting_id');
            $table->string('rate_key', 80);
            $table->string('rate_name', 150);
            $table->decimal('rate_value', 15, 4)->nullable();
            $table->string('unit', 50)->nullable();
            $table->date('effective_date')->nullable();
            $table->date('end_date')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false);

            $table->string('approval_status', 20)->default('DRAFT');
            $table->uuid('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->uuid('rejected_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('decision_notes')->nullable();

            $table->timestamps();

            $table->index('rate_key');
            $table->index('approval_status');
            $table->index('effective_date');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_rate_settings');
    }
};
