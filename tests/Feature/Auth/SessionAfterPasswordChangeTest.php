<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A new password ends the other sessions of the user. A person who changes the
 * password after a theft must not leave the thief logged in.
 */
class SessionAfterPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_password_change_on_another_device_ends_this_session(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/confirm-password')->assertOk();

        $user->forceFill(['password' => Hash::make('a-new-password')])->save();
        Auth::forgetGuards();

        $this->get('/confirm-password')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_session_that_changes_the_password_stays_open(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->put('/password', [
            'current_password' => 'password',
            'password' => 'a-new-Passw0rd!',
            'password_confirmation' => 'a-new-Passw0rd!',
        ])->assertSessionHasNoErrors();
        Auth::forgetGuards();

        $this->get('/confirm-password')->assertOk();
        $this->assertAuthenticated();
    }
}
