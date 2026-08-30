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
        Schema::create('project_team', function (Blueprint $table) {
            $table->uuid('id_project_team')->primary();
            $table->foreignUuid('id_project')->references('id_project')->on('projects');
            $table->foreignUuid('id_user')->references('id')->on('users');
            $table->string('role_in_project', 100);
            $table->boolean('is_project_manager')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_teams');
    }
};
