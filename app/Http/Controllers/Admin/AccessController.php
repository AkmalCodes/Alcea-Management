<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Team & roles page (Employer only, "roles.manage"): create roles from the permission list,
 * give each team member a role and a station, and set the approval limit.
 *
 * Safety rules (also in the demo's LocalApi):
 *  - the Employer role always has every permission and cannot be renamed away or deleted;
 *  - system roles (Employer, Manager, Employee) cannot be deleted;
 *  - a role still given to someone cannot be deleted;
 *  - the last person with "roles.manage" cannot be moved to a role without it (no lock-out).
 */
class AccessController extends Controller
{
    public function view(): View
    {
        return view('admin.access');
    }

    public function data(): JsonResponse
    {
        return response()->json($this->snapshot());
    }

    public function storeRole(Request $request): JsonResponse
    {
        $fields = $this->validateRole($request);
        $role = Role::create([
            'role_name' => $fields['name'],
            'slug' => $this->uniqueSlug($fields['name']),
            'description' => $fields['description'] ?? null,
            'permissions' => Permissions::clean($fields['permissions'] ?? []),
            'is_system' => false,
        ]);

        return response()->json(['message' => "Role \"{$role->role_name}\" created.", ...$this->snapshot()], 201);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $fields = $this->validateRole($request, $role);
        $permissions = Permissions::clean($fields['permissions'] ?? []);

        if ($role->isEmployer()) {
            // Only the description may change: the owner keeps every permission.
            $role->update(['description' => $fields['description'] ?? $role->description]);
        } else {
            if (! in_array('roles.manage', $permissions, true) && $role->allows('roles.manage') && $this->wouldLeaveNoManager(role: $role)) {
                return $this->refuse('Someone must keep "Manage roles". Give it to another role first.');
            }
            $role->update([
                'role_name' => $role->is_system ? $role->role_name : $fields['name'],
                'description' => $fields['description'] ?? null,
                'permissions' => $permissions,
            ]);
        }

        return response()->json(['message' => "Role \"{$role->role_name}\" saved.", ...$this->snapshot()]);
    }

    public function destroyRole(Role $role): JsonResponse
    {
        if ($role->is_system) {
            return $this->refuse("\"{$role->role_name}\" is a built-in role and cannot be deleted.");
        }
        $count = $role->users()->count();
        if ($count > 0) {
            return $this->refuse("Move the {$count} ".Str::plural('person', $count)." with this role to another role first.");
        }
        $name = $role->role_name;
        $role->delete();

        return response()->json(['message' => "Role \"{$name}\" deleted.", ...$this->snapshot()]);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $fields = $request->validate([
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'station' => ['nullable', Rule::in(array_keys(Permissions::stations()))],
        ]);
        $newRole = Role::findOrFail($fields['role_id']);

        if ($user->isOwner() && ! $newRole->allows('roles.manage') && $this->wouldLeaveNoManager(user: $user)) {
            return $this->refuse("{$user->name} is the last person who can manage roles, so their role cannot change.");
        }

        $user->forceFill(['role_id' => $newRole->id, 'station' => $fields['station'] ?? null])->save();

        return response()->json(['message' => "{$user->name} is now {$newRole->role_name} ({$user->stationLabel()}).", ...$this->snapshot()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'approval_limit' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ]);
        Setting::put(Setting::APPROVAL_LIMIT, round((float) $fields['approval_limit'], 2));

        return response()->json(['message' => 'Approval limit saved.', ...$this->snapshot()]);
    }

    // ------------------------------------------------------------------

    /** Same shape as LocalApi.accessData() in the demo. */
    private function snapshot(): array
    {
        return [
            'permissions' => collect(Permissions::all())->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'stations' => collect(Permissions::stations())->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'roles' => Role::withCount('users')->orderBy('id')->get()->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->role_name,
                'slug' => $role->slug,
                'description' => $role->description,
                'permissions' => $role->permissionCodes(),
                'is_system' => $role->is_system,
                'is_employer' => $role->isEmployer(),
                'users_count' => $role->users_count,
            ]),
            'users' => User::with('role')->orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'role' => $user->role?->role_name,
                'station' => $user->station,
                'station_label' => $user->stationLabel(),
            ]),
            'approval_limit' => Setting::approvalLimit(),
        ];
    }

    private function validateRole(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            // Compared without case, so "supervisor" and "Supervisor" cannot both exist (SQLite's unique check is case-sensitive).
            'name' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($role) {
                $taken = Role::whereRaw('LOWER(role_name) = ?', [mb_strtolower(trim((string) $value))])
                    ->when($role, fn ($query) => $query->whereKeyNot($role->id))
                    ->exists();
                if ($taken) {
                    $fail('There is already a role with that name.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permissions::codes())],
        ], [
            'permissions.*.in' => 'Unknown permission: :input.',
        ]);
    }

    /** True when the change would leave nobody able to manage roles. */
    private function wouldLeaveNoManager(?User $user = null, ?Role $role = null): bool
    {
        $managers = User::with('role')->get()->filter(function (User $candidate) use ($user, $role) {
            if ($user && $candidate->is($user)) {
                return false;
            }
            if ($role && $candidate->role_id === $role->id) {
                return false;
            }
            return $candidate->isOwner();
        });

        return $managers->isEmpty();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        for ($i = 2; Role::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        return $slug;
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => ['access' => [$message]]], 422);
    }
}
