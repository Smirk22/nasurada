<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function user(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Andrew Mapa',
            'username' => 'andrew',
            'email' => 'andrew@ieti.edu.ph',
            'password' => 'OldPassword!123',
            'role' => 'Registrar',
        ], $overrides));
    }

    private function attemptLogin(string $email, string $password, string $captcha = '7'): TestResponse
    {
        return $this->withSession(['login.captcha' => 7])->post('/login', [
            'email' => $email,
            'password' => $password,
            'captcha' => $captcha,
        ]);
    }

    public function test_wrong_username_password_and_captcha_all_count_toward_the_same_lock(): void
    {
        $user = $this->user();

        // 1) Unknown email (wrong username).
        $this->attemptLogin('nobody@ieti.edu.ph', 'whatever')
            ->assertSessionHasErrors('email');

        // 2) Wrong password for the real account.
        $this->attemptLogin($user->email, 'wrong-password')
            ->assertSessionHasErrors('email');

        // 3) Wrong verification answer. This is the 3rd failure, so it locks.
        $this->attemptLogin($user->email, 'OldPassword!123', '99')
            ->assertSessionHasErrors('email');

        $this->assertSame(
            'Too many failed attempts. Try again in 30 seconds.',
            session('errors')->first('email')
        );

        // Even the correct credentials are blocked while the client is locked.
        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // After the 30-second lock, the old password still works.
        $this->travel(31)->seconds();

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertRedirect('/rdashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->temporary_password);
    }

    public function test_malformed_username_also_counts_toward_the_lockout(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 3; $i++) {
            $this->attemptLogin('not-an-email', 'whatever')
                ->assertSessionHasErrors('email');
        }

        // The client is now locked even though none of the entries matched an account.
        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(31)->seconds();

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertRedirect('/rdashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_eighth_attempt_locks_for_a_minute_then_old_password_works(): void
    {
        $user = $this->user();

        for ($i = 1; $i <= 8; $i++) {
            $this->attemptLogin($user->email, 'wrong-password')->assertRedirect();

            if ($i === 3) {
                $this->travel(31)->seconds();
            }
        }

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertRedirect('/rdashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->temporary_password);
        $this->assertTrue(Hash::check('OldPassword!123', $user->fresh()->password));
    }

    public function test_tenth_attempt_disables_old_password_and_issues_temporary_password(): void
    {
        $user = $this->user();

        for ($i = 1; $i <= 10; $i++) {
            $response = $this->attemptLogin($user->email, 'wrong-password');

            if ($i === 3) {
                $this->travel(31)->seconds();
            }

            if ($i === 8) {
                $this->travel(61)->seconds();
            }
        }

        $response->assertSessionHasErrors('email');
        $this->assertSame(
            'Too many failed attempts. Your old password is no longer accepted. Sign in with the temporary password from the administrator.',
            session('errors')->first('email')
        );

        $user->refresh();
        $temporaryPassword = $user->temporary_password;

        $this->assertNotNull($temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, $user->password));
        $this->assertFalse((bool) $user->must_reset_password);
        $this->assertNull($user->locked_until);

        // The old password no longer works.
        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // The temporary password works and forces a new password.
        $this->attemptLogin($user->email, $temporaryPassword)
            ->assertRedirect(route('password.force-change'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('password.force-change.update'), [
            'password' => 'BrandNewPass!456',
            'password_confirmation' => 'BrandNewPass!456',
        ])->assertRedirect('/rdashboard');

        $user->refresh();
        $this->assertNull($user->temporary_password);
        $this->assertNull($user->locked_until);
        $this->assertSame(0, $user->failed_login_attempts);
        $this->assertTrue(Hash::check('BrandNewPass!456', $user->password));
    }

    public function test_ten_attempts_with_unknown_usernames_lock_the_client_for_an_hour(): void
    {
        $user = $this->user();

        for ($i = 1; $i <= 10; $i++) {
            $response = $this->attemptLogin('unknown@ieti.edu.ph', 'wrong-password');

            if ($i === 3) {
                $this->travel(31)->seconds();
            }

            if ($i === 8) {
                $this->travel(61)->seconds();
            }
        }

        $response->assertSessionHasErrors('email');
        $this->assertSame(
            'Too many failed attempts. Try again in 1 hour.',
            session('errors')->first('email')
        );

        // The real account was never targeted, so its password is unchanged.
        $user->refresh();
        $this->assertNull($user->temporary_password);
        $this->assertTrue(Hash::check('OldPassword!123', $user->password));

        // The locked client cannot sign in even with valid credentials.
        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(3601)->seconds();

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertRedirect('/rdashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_lockout_is_tied_to_the_client_not_the_account(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 3; $i++) {
            $this->attemptLogin($user->email, 'wrong-password')->assertRedirect();
        }

        // Locked client is refused.
        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // A different client can still sign in to the same account.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.50']);

        $this->attemptLogin($user->email, 'OldPassword!123')
            ->assertRedirect('/rdashboard');
        $this->assertAuthenticatedAs($user);
    }
}
