<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a request's history: who did what, as which role, with which remark. */
class WorkflowAction extends Model
{
    protected $fillable = ['workflow_request_id', 'step', 'decision', 'user_id', 'user_name', 'role_name', 'remark', 'fields'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WorkflowRequest::class, 'workflow_request_id');
    }
}
