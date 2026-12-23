<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Roles are sets of permissions from config/workflows.json. Only the Employer (roles.manage)
 * may change them, and the safety rules stop anyone locking the café out of its own settings.
 */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'owner@alcea.test')->firstOrFail();
    }

    private function member(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_seeded_roles_and_team_have_the_expected_permissions(): void
    {
        $this->assertSame(['employer', 'employee', 'manager', 'inspector'], Role::orderBy('id')->pluck('slug')->all());

        // The owner has every permission, also ones added to the list later.
        $this->assertSame(array_keys(config('workflows.permissions')), $this->owner->permissionCodes());
        $this->assertTrue($this->owner->isOwner());

        $manager = $this->member('manager@alcea.test');
        $this->assertTrue($manager->hasPermission('stock.verify'));
        $this->assertFalse($manager->hasPermission('stock.approve'));
        $this->assertSame('bar', $manager->station);
        $this->assertTrue($manager->coversStation('bar'));
        $this->assertFalse($manager->coversStation('kitchen'));

        $barista = $this->member('barista@alcea.test');
        $this->assertSame(['stock.request', 'asset.damage.report'], $barista->permissionCodes());

        $this->assertTrue($this->member('inspector@alcea.test')->coversStation('kitchen'));
    }

    public function test_signed_in_user_sees_role_and_permissions_on_the_page(): void
    {
        $this->actingAs($this->member('barista@alcea.test'))->get('/dashboard')
            ->assertOk()
            ->assertSee('"role":"Employee"', false)
            ->assertSee('"station":"bar"', false)
            ->assertSee('"permissions":["stock.request","asset.damage.report"]', false);
    }

    public function test_only_role_managers_reach_team_and_roles(): void
    {
        $this->actingAs($this->member('manager@alcea.test'))->get('/admin/access')->assertForbidden();
        $this->actingAs($this->member('barista@alcea.test'))->getJson('/admin/access/data')->assertForbidden();
        $this->actingAs($this->member('barista@alcea.test'))->postJson('/admin/roles', ['name' => 'Boss', 'permissions' => ['roles.manage']])->assertForbidden();
        $this->assertDatabaseMissing('roles', ['role_name' => 'Boss']);

        $this->actingAs($this->owner)->get('/admin/access')->assertOk()->assertSee('Team &amp; roles', false);
        $this->actingAs($this->owner)->getJson('/admin/access/data')
            ->assertOk()
            ->assertJsonCount(4, 'roles')
            ->assertJsonCount(6, 'users')
            ->assertJsonPath('approval_limit', 100);
    }

    public function test_employer_creates_a_role_and_gives_it_to_someone(): void
    {
        $response = $this->actingAs($this->owner)->postJson('/admin/roles', [
            'name' => 'Supervisor',
            'description' => 'Night shift lead',
            'permissions' => ['stock.verify', 'stock.request', 'stock.verify'],
        ]);
        $response->assertCreated()->assertJsonPath('message', 'Role "Supervisor" created.');

        $role = Role::where('role_name', 'Supervisor')->firstOrFail();
        $this->assertSame('supervisor', $role->slug);
        $this->assertFalse($role->is_system);
        // No duplicates, and the list keeps the order of config/workflows.json.
        $this->assertSame(['stock.request', 'stock.verify'], $role->permissions);

        $chef = $this->member('chef@alcea.test');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$chef->id}", ['role_id' => $role->id, 'station' => 'kitchen'])
            ->assertOk()
            ->assertJsonPath('message', 'Ravi Kumar is now Supervisor (Kitchen).');
        $this->assertTrue($chef->fresh()->hasPermission('stock.verify'));

        // Unknown permissions and the same name twice are refused.
        $this->actingAs($this->owner)->postJson('/admin/roles', ['name' => 'Odd', 'permissions' => ['not.a.permission']])
            ->assertUnprocessable()->assertJsonPath('message', 'Unknown permission: not.a.permission.');
        $this->actingAs($this->owner)->postJson('/admin/roles', ['name' => 'supervisor'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_role_edits_follow_the_safety_rules(): void
    {
        $employer = Role::where('slug', 'employer')->first();
        $manager = Role::where('slug', 'manager')->first();
        $inspector = Role::where('slug', 'inspector')->first();

        // The Employer keeps every permission, whatever is sent.
        $this->actingAs($this->owner)->patchJson("/admin/roles/{$employer->id}", ['name' => 'Employer', 'description' => 'Owner', 'permissions' => []])->assertOk();
        $this->assertTrue($this->owner->fresh()->isOwner());

        // A built-in role keeps its name but its permissions can change.
        $this->actingAs($this->owner)->patchJson("/admin/roles/{$manager->id}", ['name' => 'Chief', 'permissions' => ['stock.request']])->assertOk();
        $this->assertSame('Manager', $manager->fresh()->role_name);
        $this->assertSame(['stock.request'], $manager->fresh()->permissions);

        // Built-in roles and roles still in use cannot be deleted.
        $this->actingAs($this->owner)->deleteJson("/admin/roles/{$manager->id}")->assertUnprocessable()
            ->assertJsonPath('message', '"Manager" is a built-in role and cannot be deleted.');
        $this->actingAs($this->owner)->deleteJson("/admin/roles/{$inspector->id}")->assertUnprocessable()
            ->assertJsonPath('message', 'Move the 1 person with this role to another role first.');

        $hafiz = $this->member('inspector@alcea.test');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$hafiz->id}", ['role_id' => Role::employee()->id, 'station' => null])->assertOk();
        $this->actingAs($this->owner)->deleteJson("/admin/roles/{$inspector->id}")->assertOk();
        $this->assertDatabaseMissing('roles', ['slug' => 'inspector']);
    }

    public function test_the_last_role_manager_cannot_lose_the_permission(): void
    {
        $employee = Role::employee();
        $this->actingAs($this->owner)->patchJson("/admin/users/{$this->owner->id}", ['role_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Aisyah Rahman is the last person who can manage roles, so their role cannot change.');
        $this->assertTrue($this->owner->fresh()->isOwner());

        // With a second manager of roles (a custom role that has roles.manage) the move is allowed,
        // but that custom role then cannot drop roles.manage while it is the only one left.
        $this->actingAs($this->owner)->postJson('/admin/roles', ['name' => 'Partner', 'permissions' => ['roles.manage']])->assertCreated();
        $partner = Role::where('role_name', 'Partner')->first();
        $daniel = $this->member('manager@alcea.test');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$daniel->id}", ['role_id' => $partner->id])->assertOk();
        $this->actingAs($this->owner)->patchJson("/admin/users/{$this->owner->id}", ['role_id' => $employee->id])->assertOk();

        $this->actingAs($daniel->fresh())->patchJson("/admin/roles/{$partner->id}", ['name' => 'Partner', 'permissions' => []])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Someone must keep "Manage roles". Give it to another role first.');
    }

    public function test_station_and_approval_limit_are_checked(): void
    {
        $barista = $this->member('barista@alcea.test');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$barista->id}", ['role_id' => $barista->role_id, 'station' => 'garden'])
            ->assertUnprocessable()->assertJsonValidationErrors('station');

        $this->actingAs($this->owner)->patchJson('/admin/workflows/limit', ['approval_limit' => -5])
            ->assertUnprocessable()->assertJsonValidationErrors('approval_limit');
        $this->actingAs($this->owner)->patchJson('/admin/workflows/limit', ['approval_limit' => 250.555])
            ->assertOk()->assertJsonPath('approval_limit', 250.56);
        $this->assertSame(250.56, Setting::approvalLimit());
    }

    public function test_new_sign_ups_start_as_employees_and_cannot_pick_their_role(): void
    {
        $this->postJson('/logout');
        $this->postJson('/register', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.test',
            'password' => 'long-enough-1',
            'password_confirmation' => 'long-enough-1',
            'role_id' => 1,
            'station' => 'bar',
        ])->assertSuccessful();

        $user = User::where('email', 'sneaky@example.test')->firstOrFail();
        $this->assertSame(Role::employee()->id, $user->role_id);
        $this->assertNull($user->station);
        $this->assertFalse($user->isOwner());
    }
}
