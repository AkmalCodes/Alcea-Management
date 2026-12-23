<?php

namespace App\Models;

use App\Workflow\Definitions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One request going through an approval process (steps from its pinned workflow version):
 * a stock change, an item change, an asset registration, a damage report or a disposal.
 */
class WorkflowRequest extends Model
{
    public const PENDING = 'pending';
    public const RETURNED = 'returned';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    /** Still open: someone has to act (pending) or the requester has to resubmit (returned). */
    public const OPEN = [self::PENDING, self::RETURNED];

    protected $fillable = [
        'ref_no', 'process', 'workflow_version_id', 'status', 'station', 'subject_type', 'subject_id', 'summary',
        'value', 'payload', 'route', 'current_step', 'requested_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'route' => 'array',
            'value' => 'float',
            'decided_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(WorkflowAction::class)->orderBy('id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'workflow_version_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(WorkflowTask::class)->orderBy('id');
    }

    /** Config meta (label, prefix, raise) with the steps of the version this request was raised on. */
    public function processConfig(): array
    {
        return Definitions::process($this->process, $this->version);
    }

    /** The resolved steps (full step definitions), in order. */
    public function steps(): array
    {
        $byCode = collect($this->processConfig()['steps'])->keyBy('code');

        return array_values(array_map(fn ($code) => $byCode[$code], $this->route));
    }

    public function currentStepConfig(): ?array
    {
        return collect($this->steps())->firstWhere('code', $this->current_step);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
