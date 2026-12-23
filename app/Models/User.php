<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * role_id and station are not mass assignable on purpose: only the Employer changes them,
     * through the Team & roles page (Admin\AccessController), never through a sign-up form.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var array<int, string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'reports_to' => 'integer',
        ];
    }

    /** The person this user reports to (their manager in the team tree). */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reports_to');
    }

    /** People who report straight to this user. */
    public function staff(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'reports_to');
    }

    /** Ids of everyone below this user in the reports-to tree (staff, their staff, ...), not the user. */
    public function teamIds(): array
    {
        $bossOf = User::query()->pluck('reports_to', 'id')->all();
        $found = [];
        $frontier = [$this->id];
        while ($frontier !== []) {
            $next = [];
            foreach ($bossOf as $id => $boss) {
                if ($boss !== null && in_array((int) $boss, $frontier, true) && $id !== $this->id && ! in_array($id, $found, true)) {
                    $found[] = $id;
                    $next[] = $id;
                }
            }
            $frontier = $next;
        }

        return $found;
    }

    /**
     * Whose log entries this user may read: null = everyone (whoever manages roles),
     * otherwise themselves and everyone below them in the reports-to tree.
     */
    public function visibleUserIds(): ?array
    {
        return $this->isOwner() ? null : [$this->id, ...$this->teamIds()];
    }

    /** Open workflow tasks given to this user. */
    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkflowTask::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function permissionCodes(): array
    {
        return $this->role?->permissionCodes() ?? [];
    }

    public function hasPermission(string $permission): bool
    {
        return (bool) $this->role?->allows($permission);
    }

    /** The owner: may manage roles, and their own requests skip the "owner" approval steps. */
    public function isOwner(): bool
    {
        return $this->hasPermission('roles.manage');
    }

    /** No station means every station (owner, inspector). */
    public function coversStation(?string $station): bool
    {
        return $this->station === null || $this->station === '' || $this->station === $station;
    }

    public function stationLabel(): string
    {
        return $this->station ? (Permissions::stations()[$this->station] ?? ucfirst($this->station)) : 'All stations';
    }

    /** What the screens need to know about the signed-in user (same shape in the demo). */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->role_name,
            'role_slug' => $this->role?->slug,
            'station' => $this->station,
            'station_label' => $this->stationLabel(),
            'permissions' => $this->permissionCodes(),
        ];
    }
}
