<?php

namespace App\Models;

use Database\Factories\ChatSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $user_id
 * @property int $project_id
 * @property string $title
 * @property-read User $user
 * @property-read ResearchProject $project
 * @property-read Collection<int, ChatMessage> $messages
 */
#[Fillable(['user_id', 'project_id', 'title'])]
class ChatSession extends Model
{
    /** @use HasFactory<ChatSessionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (ChatSession $session): void {
            $project = ResearchProject::query()->findOrFail($session->project_id);
            $session->user_id ??= $project->user_id;

            if ((int) $session->user_id !== (int) $project->user_id
                || ($session->exists && $session->isDirty(['user_id', 'project_id']))) {
                throw ValidationException::withMessages(['chat_session_id' => 'Sesi harus tetap terikat ke proyek dan pemilik yang sama.']);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ResearchProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(ResearchProject::class, 'project_id');
    }

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }
}
