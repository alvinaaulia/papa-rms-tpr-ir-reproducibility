<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->uuid('id_task')->primary();
            $table->foreignUuid('id_project')->references('id_project')->on('projects')->onDelete('cascade');
            $table->uuid('id_source_task')->nullable();
            $table->uuid('id_employee')->nullable();
            $table->uuid('id_weight');
            $table->uuid('id_priority');
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('deadline')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_bug')->default(false);
            $table->enum('status', ['todo', 'progress', 'review', 'done'])->default('todo');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('id_employee')
                ->references('id_employee')
                ->on('employees')
                ->nullOnDelete();

            $table->foreign('id_weight')
                ->references('id_weight')
                ->on('weights')
                ->cascadeOnDelete();

            $table->foreign('id_priority')
                ->references('id_priority')
                ->on('priorities')
                ->cascadeOnDelete();

            });


    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
