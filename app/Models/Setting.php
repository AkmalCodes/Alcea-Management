<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small key/value settings the Employer can change (for now: the approval limit). */
class Setting extends Model
{
    public const APPROVAL_LIMIT = 'approval_limit';

    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    public static function value(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => (string) $value]);
    }

    /** Requests worth more than this (RM) go up to the Employer. */
    public static function approvalLimit(): float
    {
        return (float) static::value(self::APPROVAL_LIMIT, config('alcea.approval_limit_default', 100));
    }
}
