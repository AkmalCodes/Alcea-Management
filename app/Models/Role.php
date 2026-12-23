<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role is a name plus a set of permissions. The three system roles (Employer, Manager,
 * Employee) cannot be deleted; the Employer always has every permission.
 */
class Role extends Model
{
    public const EMPLOYER = 'employer';
    public const EMPLOYEE = 'employee';

    protected $fillable = ['role_name', 'slug', 'description', 'permissions', 'is_system'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isEmployer(): bool
    {
        return $this->slug === self::EMPLOYER;
    }

    /** The Employer's list is never stored: it is always the full list, also after new permissions are added. */
    public function permissionCodes(): array
    {
        return $this->isEmployer() ? Permissions::codes() : Permissions::clean($this->permissions ?? []);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissionCodes(), true);
    }

    public static function employee(): ?self
    {
        return static::where('slug', self::EMPLOYEE)->first();
    }
}
