<?php

namespace App\Models;

use Database\Factories\ToolExecutionLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int|null $chat_message_id
 * @property int|null $agent_step_id
 * @property string $loggable_type
 * @property int $loggable_id
 * @property string $tool_name
 * @property string $status
 * @property int|null $duration_ms
 * @property array<string, mixed>|null $input_summary
 * @property array<string, mixed>|null $result_summary
 * @property string|null $error_message
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property-read ChatMessage|null $chatMessage
 * @property-read AgentStep|null $agentStep
 * @property-read ChatMessage|AgentStep $loggable
 */
#[Fillable(['chat_message_id', 'agent_step_id', 'loggable_type', 'loggable_id', 'tool_name', 'status', 'duration_ms', 'input_summary', 'result_summary', 'error_message', 'started_at', 'completed_at'])]
class ToolExecutionLog extends Model
{
    /** @use HasFactory<ToolExecutionLogFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'running'];

    protected static function booted(): void
    {
        static::saving(function (ToolExecutionLog $log): void {
            if ($log->exists && ! $log->isDirty(['loggable_type', 'loggable_id', 'chat_message_id', 'agent_step_id'])) {
                return;
            }

            $targetType = Relation::getMorphedModel($log->loggable_type) ?? $log->loggable_type;
            if (! in_array($targetType, [ChatMessage::class, ResearchMessage::class, AgentStep::class], true)) {
                throw ValidationException::withMessages(['loggable_type' => 'Pemilik log alat tidak didukung.']);
            }

            $target = $log->loggable()->first();
            if ($target instanceof ChatMessage && $log->agent_step_id === null
                && ($log->chat_message_id === null || (int) $log->chat_message_id === (int) $target->id)) {
                $log->chat_message_id = $target->id;
                $log->loggable_type = (new ChatMessage)->getMorphClass();

                return;
            }
            if ($target instanceof AgentStep && $log->chat_message_id === null
                && ($log->agent_step_id === null || (int) $log->agent_step_id === (int) $target->id)) {
                $log->agent_step_id = $target->id;

                return;
            }

            throw ValidationException::withMessages(['loggable_id' => 'Log alat harus terikat ke pesan atau langkah agen yang sama.']);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'input_summary' => 'array',
            'result_summary' => 'array',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ChatMessage, $this> */
    public function chatMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class);
    }

    /** @return BelongsTo<AgentStep, $this> */
    public function agentStep(): BelongsTo
    {
        return $this->belongsTo(AgentStep::class);
    }

    /** @return MorphTo<Model, $this> */
    public function loggable(): MorphTo
    {
        return $this->morphTo();
    }
}
