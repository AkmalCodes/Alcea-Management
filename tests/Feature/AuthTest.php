<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesTableSeeder::class);
    }

    public function test_home_page_is_public(): void
    {
        $this->get('/')->assertOk()->assertSee('Alcea Management')->assertSee('owner@alcea.test');
    }

    public function test_guests_are_sent_to_the_login_pop_up(): void
    {
        $this->get('/dashboard')->assertRedirect('/?login=1');
        $this->get('/inventory')->assertRedirect('/?login=1');
    }

    public function test_guests_cannot_change_stock(): void
    {
        // Before: only the list was protected, so these crashed on auth()->user()->name.
        $this->postJson('/inventory', [])->assertUnauthorized();
        $this->patchJson('/inventory/1', [])->assertUnauthorized();
        $this->deleteJson('/inventory/1')->assertUnauthorized();
        $this->postJson('/inventory/1/adjust', ['change' => 1])->assertUnauthorized();
    }

    public function test_login_and_register_pages_open_the_pop_ups(): void
    {
        $this->get('/login')->assertRedirect('/?login=1');
        $this->get('/register')->assertRedirect('/?register=1');
    }

    public function test_user_can_log_in_with_json(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJson(['redirect' => '/dashboard']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_refused(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest();
    }

    public function test_register_signs_the_new_user_in(): void
    {
        $this->postJson('/register', [
            'name' => 'Aina',
            'email' => 'aina@example.test',
            'password' => 'long-enough',
            'password_confirmation' => 'long-enough',
        ])->assertCreated()->assertJson(['redirect' => '/dashboard']);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'aina@example.test', 'role_id' => 2]);
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/register', ['name' => '', 'email' => 'nope', 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_logout(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/logout')->assertNoContent();
        $this->assertGuest();
    }
}
