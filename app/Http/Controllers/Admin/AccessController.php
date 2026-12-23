<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use App\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Team & roles page (Employer only, "roles.manage"): create roles from the permission list,
 * give each team member a role, a station and the person they report to, and switch people off.
 *
 * Safety rules (also in the demo's LocalApi):
 *  - the Employer role always has every permission and cannot be renamed away or deleted;
 *  - system roles (Employer, Manager, Employee) cannot be deleted;
 *  - a role still given to someone cannot be deleted;
 *  - the last person with "roles.manage" cannot be moved to a role without it (no lock-out);
 *  - nobody reports to themselves or to someone below them (no loops in the team tree);
 *  - you cannot deactivate yourself; a deactivated person's open tasks go to the others.
 * Every change goes into the transaction log.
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
        Audit::record('role.created', "Role {$role->role_name} created", subject: $role, after: $this->roleFacts($role));

        return response()->json(['message' => "Role \"{$role->role_name}\" created.", ...$this->snapshot()], 201);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $fields = $this->validateRole($request, $role);
        $permissions = Permissions::clean($fields['permissions'] ?? []);
        $before = $this->roleFacts($role);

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

        [$changedBefore, $changedAfter] = Audit::diff($before, $this->roleFacts($role->fresh()));
        if ($changedAfter !== []) {
            Audit::record('role.updated', "Role {$role->role_name} changed", subject: $role, before: $changedBefore, after: $changedAfter);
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
        Audit::record('role.deleted', "Role {$name} deleted", subject: $role, before: $this->roleFacts($role));
        $role->delete();

        return response()->json(['message' => "Role \"{$name}\" deleted.", ...$this->snapshot()]);
    }

    /** Role, station, reports-to and active, each only when sent. One log line per kind of change. */
    public function updateUser(Request $request, User $user, WorkflowService $workflow): JsonResponse
    {
        $fields = $request->validate([
            'role_id' => ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')],
            'station' => ['sometimes', 'nullable', Rule::in(array_keys(Permissions::stations()))],
            'reports_to' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')],
            'active' => ['sometimes', 'boolean'],
        ]);
        $me = $request->user();

        if (array_key_exists('role_id', $fields)) {
            $newRole = Role::findOrFail($fields['role_id']);
            if ($user->isOwner() && ! $newRole->allows('roles.manage') && $this->wouldLeaveNoManager(user: $user)) {
                return $this->refuse("{$user->name} is the last person who can manage roles, so their role cannot change.");
            }
        }
        if (array_key_exists('reports_to', $fields) && $fields['reports_to'] !== null) {
            if ((int) $fields['reports_to'] === $user->id) {
                return $this->refuse("{$user->name} cannot report to themselves.");
            }
            if (in_array((int) $fields['reports_to'], $user->teamIds(), true)) {
                return $this->refuse("{$user->name} cannot report to someone who reports to them.");
            }
        }
        if (array_key_exists('active', $fields) && ! $fields['active']) {
            if ($user->is($me)) {
                return $this->refuse('You cannot deactivate yourself.');
            }
            if ($user->isOwner() && $this->wouldLeaveNoManager(user: $user)) {
                return $this->refuse("{$user->name} is the last active person who can manage roles.");
            }
        }

        $messages = [];
        DB::transaction(function () use ($user, $fields, $workflow, &$messages) {
            $before = ['role' => $user->role?->role_name, 'station' => $user->station, 'reports_to' => $user->manager?->name, 'active' => $user->active];
            if (array_key_exists('role_id', $fields)) {
                $user->role_id = (int) $fields['role_id'];
            }
            if (array_key_exists('station', $fields)) {
                $user->station = $fields['station'];
            }
            if (array_key_exists('reports_to', $fields)) {
                $user->reports_to = $fields['reports_to'];
            }
            if (array_key_exists('active', $fields)) {
                $user->active = (bool) $fields['active'];
            }
            $user->save();
            $user->load('role', 'manager');
            $after = ['role' => $user->role?->role_name, 'station' => $user->station, 'reports_to' => $user->manager?->name, 'active' => $user->active];

            $events = [
                'role' => ['user.role', "{$user->name} is now {$after['role']} ({$user->stationLabel()})."],
                'station' => ['user.station', "{$user->name} moved to {$user->stationLabel()}."],
                'reports_to' => ['user.reports_to', $after['reports_to'] ? "{$user->name} now reports to {$after['reports_to']}." : "{$user->name} reports to nobody."],
            ];
            foreach ($events as $key => [$event, $text]) {
                if ($before[$key] !== $after[$key]) {
                    Audit::record($event, $text, subject: $user, before: [$key => $before[$key]], after: [$key => $after[$key]]);
                    // A role change already names the station, so the station line is not repeated.
                    if (! ($key === 'station' && $before['role'] !== $after['role'])) {
                        $messages[] = $text;
                    }
                }
            }
            if ($before['active'] !== $after['active']) {
                if ($after['active']) {
                    Audit::record('user.activated', "{$user->name} turned back on", subject: $user, before: ['active' => false], after: ['active' => true]);
                    $messages[] = "{$user->name} can sign in again.";
                } else {
                    Audit::record('user.deactivated', "{$user->name} deactivated", subject: $user, before: ['active' => true], after: ['active' => false]);
                    $workflow->userDeactivated($user);
                    $messages[] = "{$user->name} is deactivated. Their open tasks went to the others who can act.";
                }
            }
        });

        return response()->json(['message' => $messages ? implode(' ', $messages) : 'Nothing changed.', ...$this->snapshot()]);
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
            'users' => User::with('role', 'manager')->withCount('staff')->orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'role' => $user->role?->role_name,
                'station' => $user->station,
                'station_label' => $user->stationLabel(),
                'reports_to' => $user->reports_to,
                'reports_to_name' => $user->manager?->name,
                'staff_count' => $user->staff_count,
                'active' => $user->active,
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
            return $candidate->active && $candidate->isOwner();
        });

        return $managers->isEmpty();
    }

    private function roleFacts(Role $role): array
    {
        return ['name' => $role->role_name, 'description' => $role->description, 'permissions' => $role->permissionCodes()];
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
