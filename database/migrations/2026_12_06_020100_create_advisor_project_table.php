<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which advisors attend each project. Projects are never deleted
     * (restrict); deleting an advisor profile removes its assignments.
     */
    public function up(): void
    {
        Schema::create('advisor_project', function (Blueprint $table) {
            $table->foreignId('advisor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();

            $table->primary(['advisor_id', 'project_id']);
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_project');
    }
};
