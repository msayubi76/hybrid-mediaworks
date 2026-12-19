<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders_for_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }

    public function test_guest_is_redirected_to_login_from_protected_pages(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_and_unknown_email_get_the_same_error(): void
    {
        $user = User::factory()->create();

        $wrongPassword = $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'not-the-password']);
        $unknownEmail = $this->from('/login')
            ->post('/login', ['email' => 'nobody@example.test', 'password' => 'whatever']);

        $wrongPassword->assertSessionHasErrors(['email' => __('auth.failed')]);
        $unknownEmail->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(429);
        $this->assertGuest();
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_is_admin_cannot_be_mass_assigned(): void
    {
        $this->assertNotContains('is_admin', (new User)->getFillable());
    }

    public function test_admin_gate_allows_only_admins(): void
    {
        $fan = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->assertFalse(Gate::forUser($fan)->allows('admin'));
        $this->assertTrue(Gate::forUser($admin)->allows('admin'));
    }

    public function test_shared_auth_props_expose_only_name_and_admin_flag(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->has('auth.user', fn (Assert $authUser) => $authUser
                    ->where('name', $user->name)
                    ->where('is_admin', false)
                    // `has()` with a closure fails if any other key (email, id...) is present.
                )
            );
    }
}
