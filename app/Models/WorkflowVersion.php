<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a process's steps. Only one version per process is published at a time;
 * requests keep the version they were raised on, so publishing never changes a request in flight.
 */
class WorkflowVersion extends Model
{
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const RETIRED = 'retired';

    protected $fillable = ['process', 'version', 'steps', 'status', 'note', 'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'version' => 'integer', 'published_at' => 'datetime'];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(WorkflowRequest::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
