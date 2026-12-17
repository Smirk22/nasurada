<?php

namespace Tests\Feature;

use App\Models\SimLoad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SuperAdminLoadHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username = 'super-loads', string $email = 'super-loads@example.com'): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'username' => $username,
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => $role,
        ]);
    }

    public function test_super_admin_dashboard_shows_load_history_tab_with_records(): void
    {
        $superAdmin = $this->user('SuperAdmin');

        SimLoad::create([
            'loaded_at' => '2026-12-17 14:30:00',
            'carrier' => 'Globe',
            'amount' => 100,
            'description' => 'Regular load',
            'recorded_by' => 'super-loads',
        ]);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('data-sa-tab="loads"', false)
            ->assertSee('Load History')
            ->assertSee('SIM Card Load History')
            ->assertSee('Globe')
            ->assertSee('100.00')
            ->assertSee('Regular load')
            ->assertSee('Dec 17, 2026 2:30 PM');
    }

    public function test_super_admin_can_record_a_sim_load(): void
    {
        $superAdmin = $this->user('SuperAdmin');

        $this->actingAs($superAdmin)
            ->post(route('superadmin.loads.store'), [
                'loaded_at' => '2026-12-17T14:30',
                'carrier' => 'Smart',
                'amount' => '55.50',
                'description' => 'Magic Data 50',
                'expires_at' => '2027-01-15',
            ])
            ->assertRedirect(route('superadmin.dashboard').'#loads')
            ->assertSessionHasNoErrors();

        $load = SimLoad::sole();
        $this->assertSame('Smart', $load->carrier);
        $this->assertSame('55.50', number_format((float) $load->amount, 2, '.', ''));
        $this->assertSame('2026-12-17 14:30:00', $load->loaded_at->format('Y-m-d H:i:s'));
        $this->assertSame('Magic Data 50', $load->description);
        $this->assertSame('2027-01-15', $load->expires_at->toDateString());
        $this->assertSame('super-loads', $load->recorded_by);

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'super-loads',
            'action' => 'Recorded SIM Load',
        ]);
    }

    public function test_sim_load_record_requires_valid_fields(): void
    {
        $superAdmin = $this->user('SuperAdmin');

        $this->actingAs($superAdmin)
            ->post(route('superadmin.loads.store'), [])
            ->assertSessionHasErrors(['loaded_at', 'carrier', 'amount']);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.loads.store'), [
                'loaded_at' => 'not-a-date',
                'carrier' => 'Unknown Carrier',
                'amount' => 0,
            ])
            ->assertSessionHasErrors(['loaded_at', 'carrier', 'amount']);

        $this->assertSame(0, SimLoad::count());
    }

    public function test_super_admin_can_delete_a_sim_load_record(): void
    {
        $superAdmin = $this->user('SuperAdmin');

        $load = SimLoad::create([
            'loaded_at' => '2026-12-17 10:00:00',
            'carrier' => 'DITO',
            'amount' => 50,
            'recorded_by' => 'super-loads',
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('superadmin.loads.destroy', $load))
            ->assertRedirect(route('superadmin.dashboard').'#loads');

        $this->assertDatabaseMissing('sim_loads', ['id' => $load->id]);

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'super-loads',
            'action' => 'Deleted SIM Load Record',
        ]);
    }

    public function test_load_expiry_view_shows_days_left_and_expired_status(): void
    {
        try {
            Carbon::setTestNow('2026-12-17 10:00:00');

            $superAdmin = $this->user('SuperAdmin');

            SimLoad::create([
                'loaded_at' => '2026-12-17 08:00:00',
                'carrier' => 'Globe',
                'amount' => 100,
                'description' => 'Regular load',
                'expires_at' => '2026-12-20',
                'recorded_by' => 'super-loads',
            ]);

            $this->actingAs($superAdmin)
                ->get(route('superadmin.dashboard'))
                ->assertOk()
                ->assertSee('SIM Load Expiry')
                ->assertSee('Expiry Date')
                ->assertSee('Dec 20, 2026')
                ->assertSee('Expires in 3 days');

            Carbon::setTestNow('2026-12-21 10:00:00');

            $this->actingAs($superAdmin)
                ->get(route('superadmin.dashboard'))
                ->assertOk()
                ->assertSee('Expired')
                ->assertSee('1 day ago')
                ->assertSee('The latest SIM load has expired.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_super_admin_can_update_a_load_expiry_date(): void
    {
        $superAdmin = $this->user('SuperAdmin');

        $load = SimLoad::create([
            'loaded_at' => '2026-12-17 10:00:00',
            'carrier' => 'Globe',
            'amount' => 50,
            'recorded_by' => 'super-loads',
        ]);

        $this->actingAs($superAdmin)
            ->patch(route('superadmin.loads.expiry', $load), ['expires_at' => '2027-03-01'])
            ->assertRedirect(route('superadmin.dashboard').'#loads')
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-03-01', $load->fresh()->expires_at->toDateString());

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'super-loads',
            'action' => 'Updated SIM Load Expiry',
        ]);

        $this->actingAs($superAdmin)
            ->patch(route('superadmin.loads.expiry', $load), ['expires_at' => 'not-a-date'])
            ->assertSessionHasErrors('expires_at');

        $this->actingAs($superAdmin)
            ->patch(route('superadmin.loads.expiry', $load), ['expires_at' => ''])
            ->assertRedirect(route('superadmin.dashboard').'#loads')
            ->assertSessionHasNoErrors();

        $this->assertNull($load->fresh()->expires_at);
    }

    public function test_non_super_admin_cannot_record_loads(): void
    {
        $admin = $this->user('Admin', 'admin-loads', 'admin-loads@example.com');

        $this->actingAs($admin)
            ->post(route('superadmin.loads.store'), [
                'loaded_at' => '2026-12-17T14:30',
                'carrier' => 'Globe',
                'amount' => '100',
            ])
            ->assertRedirect(route('adashboard'));

        $this->assertSame(0, SimLoad::count());
    }
}
