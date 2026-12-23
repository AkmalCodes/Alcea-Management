<?php

namespace App\Models;

use App\Workflow\Rules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task: one receiver's turn on one step of a request.
 * open -> done (this receiver acted) or closed (someone else acted, or the request ended).
 * step null = the requester's task to fix and resubmit a returned request.
 */
class WorkflowTask extends Model
{
    public const OPEN = 'open';
    public const DONE = 'done';
    public const CLOSED = 'closed';

    protected $fillable = ['workflow_request_id', 'step', 'user_id', 'status', 'due_at', 'acted_at', 'closed_reason'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'acted_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WorkflowRequest::class, 'workflow_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }

    public function isOverdue(): bool
    {
        return Rules::isOverdue(['status' => $this->status, 'due_at' => $this->due_at?->toIso8601ZuluString()], now()->toIso8601ZuluString());
    }

    /** Whole days since the task was given. */
    public function ageDays(): int
    {
        return (int) $this->created_at->diffInDays(now());
    }
}
