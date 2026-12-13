<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draft_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('research_runs')->cascadeOnDelete();
            $table->string('reviewer', 80);
            $table->string('reviewer_key', 80);
            $table->json('claims');
            $table->json('ratings');
            $table->timestamps();
            $table->unique(['run_id', 'reviewer_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('draft_assessments');
    }
};
