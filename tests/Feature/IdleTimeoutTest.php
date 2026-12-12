<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class IdleTimeoutTest extends TestCase
{
    use DatabaseMigrations;

    private function admin(): User
    {
        return User::create([
            'username' => 'admin-idle',
            'email' => 'admin-idle@example.com',
            'password' => bcrypt('password'),
            'role' => 'Admin',
        ]);
    }

    public function test_active_session_is_allowed(): void
    {
        $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => time()])
            ->get(route('adashboard'))
            ->assertOk();
    }

    public function test_stale_session_is_signed_out(): void
    {
        $response = $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => time() - 1200])
            ->get(route('adashboard'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_kiosk_routes_are_exempt_and_keep_the_marker_fresh(): void
    {
        $response = $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => time() - 1200])
            ->get(route('guard.kiosk'));

        $response->assertOk();
        $this->assertAuthenticated();

        $this->assertGreaterThan(
            time(),
            (int) session('kiosk_active_until', 0),
            'The kiosk should keep the session marked as open.'
        );
    }

    public function test_activity_ping_refreshes_the_idle_timestamp(): void
    {
        $response = $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => time() - 1200])
            ->post(route('activity.ping'));

        $response->assertNoContent();
        $this->assertAuthenticated();
        $this->assertGreaterThanOrEqual(time(), (int) session('last_real_activity_at'));
    }

    public function test_background_polling_does_not_refresh_the_idle_timestamp(): void
    {
        $oldActivity = time() - 60;

        $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => $oldActivity])
            ->getJson(route('adashboard'))
            ->assertOk();

        $this->assertSame($oldActivity, session('last_real_activity_at'));
    }

    public function test_kiosk_polling_does_not_refresh_the_real_activity_timestamp(): void
    {
        $oldActivity = time() - 60;

        $this->actingAs($this->admin())
            ->withSession(['last_real_activity_at' => $oldActivity])
            ->getJson(route('guard.kiosk.latest'))
            ->assertOk();

        $this->assertSame($oldActivity, session('last_real_activity_at'));
        $this->assertAuthenticated();
    }

    public function test_temporary_password_user_can_report_activity(): void
    {
        $user = User::create([
            'username' => 'admin-idle-temp',
            'email' => 'admin-idle-temp@example.com',
            'password' => bcrypt('password'),
            'role' => 'Admin',
            'temporary_password' => 'temporary-pass',
        ]);

        $this->actingAs($user)
            ->withSession(['last_real_activity_at' => time() - 60])
            ->post(route('activity.ping'))
            ->assertNoContent();

        $this->assertGreaterThanOrEqual(time(), (int) session('last_real_activity_at'));
    }
}
