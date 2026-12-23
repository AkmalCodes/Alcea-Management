<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One line of the transaction log. Rows are only ever added. */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'before' => 'array', 'after' => 'array'];
    }

    protected static function booted(): void
    {
        // Append-only: an edit or delete through the model is a bug, so it fails loudly.
        static::updating(fn () => throw new LogicException('The transaction log cannot be edited.'));
        static::deleting(fn () => throw new LogicException('The transaction log cannot be deleted from.'));
    }
}
