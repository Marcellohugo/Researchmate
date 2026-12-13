<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->unique()->constrained('research_projects')->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();
        });

        Schema::table('research_messages', function (Blueprint $table): void {
            $table->foreignId('chat_session_id')->nullable()->constrained()->cascadeOnDelete();
        });

        // Salin hanya relasi; seluruh isi, ID, bukti, status, dan waktu pesan lama tetap utuh.
        DB::table('research_projects')->orderBy('id')->chunkById(200, function ($projects): void {
            foreach ($projects as $project) {
                $sessionId = DB::table('chat_sessions')->insertGetId([
                    'user_id' => $project->user_id,
                    'project_id' => $project->id,
                    'title' => $project->title,
                    'created_at' => $project->created_at,
                    'updated_at' => $project->updated_at,
                ]);
                DB::table('research_messages')->where('project_id', $project->id)->update(['chat_session_id' => $sessionId]);
            }
        });

        Schema::table('research_messages', function (Blueprint $table): void {
            $table->foreignId('chat_session_id')->nullable(false)->change();
        });

        Schema::create('tool_execution_logs', function (Blueprint $table): void {
            $table->id();
            // FK eksplisit memastikan cascade tetap bekerja untuk kedua jenis pemilik polimorfik.
            $table->foreignId('chat_message_id')->nullable()->constrained('research_messages')->cascadeOnDelete();
            $table->foreignId('agent_step_id')->nullable()->constrained()->cascadeOnDelete();
            $table->morphs('loggable');
            $table->string('tool_name');
            $table->string('status')->default('running')->index();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->jsonb('input_summary')->nullable();
            $table->jsonb('result_summary')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_execution_logs');
        Schema::table('research_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('chat_session_id');
        });
        Schema::dropIfExists('chat_sessions');
    }
};
