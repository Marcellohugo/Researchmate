<?php

namespace App\Models;

use Database\Factories\ChatMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $project_id
 * @property int $chat_session_id
 * @property string $role
 * @property string $content
 * @property array<int|string, mixed>|null $source_references
 * @property string $status
 * @property string|null $evidence_status
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ResearchProject $project
 * @property-read ChatSession $chatSession
 * @property-read Collection<int, ToolExecutionLog> $toolExecutionLogs
 * @property-read Collection<int, ToolExecutionLog> $logs
 */
#[Fillable(['project_id', 'chat_session_id', 'role', 'content', 'source_references', 'status', 'evidence_status', 'error_message'])]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    // Pertahankan tabel dan ID pesan lama agar job antrean serta referensi tetap berlaku.
    protected $table = 'research_messages';

    protected $attributes = ['status' => 'pending'];

    protected static function booted(): void
    {
        static::saving(function (ChatMessage $message): void {
            if ($message->exists && ! $message->isDirty(['project_id', 'chat_session_id'])) {
                return;
            }

            $sessionId = $message->getAttribute('chat_session_id');
            $session = $sessionId === null
                ? null
                : ChatSession::query()->findOrFail((int) $sessionId);
            $project = ResearchProject::query()->findOrFail((int) ($message->getAttribute('project_id') ?? $session?->project_id));
            $message->project_id = $project->id;

            if ($session !== null && ((int) $session->project_id !== (int) $project->id || (int) $session->user_id !== (int) $project->user_id)) {
                throw ValidationException::withMessages(['chat_session_id' => 'Sesi percakapan bukan milik proyek ini.']);
            }

            $session ??= ChatSession::query()->firstOrCreate(
                ['project_id' => $project->id],
                ['user_id' => $project->user_id, 'title' => $project->title],
            );
            $message->chat_session_id = $session->id;
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['source_references' => 'array'];
    }

    /** @return BelongsTo<ResearchProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /** @return BelongsTo<ChatSession, $this> */
    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class);
    }

    /** @return HasMany<ToolExecutionLog, $this> */
    public function toolExecutionLogs(): HasMany
    {
        return $this->hasMany(ToolExecutionLog::class, 'chat_message_id');
    }

    /** @return MorphMany<ToolExecutionLog, $this> */
    public function logs(): MorphMany
    {
        return $this->morphMany(ToolExecutionLog::class, 'loggable');
    }
}
