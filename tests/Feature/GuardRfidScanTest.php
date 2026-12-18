<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuardRfidScanTest extends TestCase
{
    use RefreshDatabase;

    private function guard(): User
    {
        return User::create([
            'username' => 'guard-rfid',
            'email' => 'guard-rfid@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);
    }

    private function admin(): User
    {
        return User::create([
            'username' => 'admin-rfid',
            'email' => 'admin-rfid@example.com',
            'password' => bcrypt('password'),
            'role' => 'Admin',
        ]);
    }

    public function test_a_scan_during_visitor_registration_is_captured_instead_of_logged(): void
    {
        $guard = $this->guard();

        $this->actingAs($guard)
            ->postJson('/Security/rfid/scan-mode')
            ->assertOk()
            ->assertJsonPath('context', 'visitor');

        $this->postJson('/api/rfid-scan', ['uid' => 'abc 123'])
            ->assertOk()
            ->assertJsonPath('status', 'registration')
            ->assertJsonPath('uid', 'ABC123');

        $this->assertDatabaseCount('entry_logs', 0);

        $this->actingAs($guard)
            ->getJson('/Security/rfid/scan-latest')
            ->assertOk()
            ->assertJsonPath('uid', 'ABC123');

        // Once the scan has been handed to the form, the next tap is a normal
        // gate scan and should reach the live feed again.
        $this->postJson('/api/rfid-scan', ['uid' => 'ABC123'])
            ->assertNotFound()
            ->assertJsonPath('reason', 'unknown_card');

        $this->assertDatabaseCount('entry_logs', 1);
    }

    public function test_visitor_scan_mode_reports_the_owner_of_an_active_visitor_tag(): void
    {
        Visitor::create([
            'visitor_name' => 'Visitor One',
            'id_type' => 'passport',
            'id_number' => 'P1234567',
            'visiting_department' => 'registrar',
            'rfid_tag' => 'DUPTAG',
        ]);

        $this->actingAs($this->guard())
            ->postJson('/Security/rfid/scan-mode')
            ->assertOk();

        $this->postJson('/api/rfid-scan', ['uid' => 'duptag'])
            ->assertOk()
            ->assertJsonPath('status', 'registration')
            ->assertJsonPath('owner', 'Visitor One');

        $this->assertDatabaseCount('entry_logs', 0);
    }

    public function test_registrar_and_guard_scan_modes_do_not_read_each_others_scans(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson('/Security/rfid/scan-mode')
            ->assertOk();

        $this->postJson('/api/rfid-scan', ['uid' => 'GUARD1'])
            ->assertOk()
            ->assertJsonPath('context', 'visitor');

        $this->actingAs($admin)
            ->getJson('/registrar/rfid/scan-latest')
            ->assertOk()
            ->assertJsonPath('uid', null);

        $this->actingAs($admin)
            ->getJson('/Security/rfid/scan-latest')
            ->assertOk()
            ->assertJsonPath('uid', 'GUARD1');
    }

    public function test_future_updated_log_does_not_hide_new_kiosk_scans(): void
    {
        $student = Student::create([
            'student_number' => 'TST00000100',
            'first_name' => 'Current',
            'last_name' => 'Student',
            'year_level' => 1,
            'section' => 'S1A',
            'rfid_tag' => 'CURRENT1',
            'phone_number' => '09171234567',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'school_year' => Student::currentSchoolYear(),
        ]);

        // Simulate an old log whose updated_at is in the future (clock skew /
        // automatic timeout data) so it would sort ahead of real new scans.
        \App\Models\EntryLog::create([
            'card_uid' => 'OLD-CARD',
            'date' => today()->toDateString(),
            'time_in' => '00:20:57',
            'time_out' => '22:00:00',
            'status' => 'unknown',
            'reason' => 'unknown_card',
        ])->forceFill(['updated_at' => now()->addHours(15)])->save();

        $this->postJson('/api/rfid-scan', ['uid' => 'CURRENT1', 'sms_channel' => 'gsm'])
            ->assertOk();

        $this->actingAs($this->guard())
            ->getJson('/Security/kiosk/latest')
            ->assertOk()
            ->assertJsonPath('scan.name', 'Current Student')
            ->assertJsonPath('scan.action', 'IN');
    }

    public function test_future_updated_log_does_not_stay_at_top_of_live_entry_feed(): void
    {
        $futureStudent = Student::create([
            'student_number' => 'TST00000101',
            'first_name' => 'Future',
            'last_name' => 'Student',
            'year_level' => 1,
            'section' => 'S1A',
            'status' => 'Enrolled',
        ]);

        \App\Models\EntryLog::create([
            'student_id' => $futureStudent->id,
            'card_uid' => 'FUTURE1',
            'date' => today()->toDateString(),
            'time_in' => '00:20:57',
            'time_out' => '22:00:00',
            'status' => 'granted',
        ])->forceFill(['updated_at' => now()->addHours(15)])->save();

        Student::create([
            'student_number' => 'TST00000102',
            'first_name' => 'Current',
            'last_name' => 'Student',
            'year_level' => 1,
            'section' => 'S1A',
            'rfid_tag' => 'CURRENT2',
            'phone_number' => '09171234567',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'school_year' => Student::currentSchoolYear(),
        ]);

        $this->postJson('/api/rfid-scan', ['uid' => 'CURRENT2', 'sms_channel' => 'gsm'])
            ->assertOk();

        $this->actingAs($this->guard())
            ->get('/Security/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Current Student', 'Future Student']);
    }

    public function test_kiosk_shows_time_out_timestamp_for_time_out_scans(): void
    {
        $student = Student::create([
            'student_number' => 'TST00000103',
            'first_name' => 'Timed',
            'last_name' => 'Out',
            'year_level' => 1,
            'section' => 'S1A',
            'status' => 'Enrolled',
        ]);

        \App\Models\EntryLog::create([
            'student_id' => $student->id,
            'card_uid' => 'TIMEOUT1',
            'date' => today()->toDateString(),
            'time_in' => '08:09:02',
            'time_out' => '08:15:30',
            'status' => 'granted',
        ]);

        $this->actingAs($this->guard())
            ->getJson('/Security/kiosk/latest')
            ->assertOk()
            ->assertJsonPath('scan.action', 'OUT')
            ->assertJsonPath('scan.time', '08:15:30 AM');
    }

    public function test_repeat_tap_limit_reached_shows_on_kiosk_without_adding_an_entry_log(): void
    {
        Student::create([
            'student_number' => 'LIMIT-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'year_level' => 1,
            'section' => 'S1A',
            'rfid_tag' => 'LIMIT1',
            'phone_number' => '09171234567',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'school_year' => Student::currentSchoolYear(),
        ]);

        $this->postJson('/api/rfid-scan', ['uid' => 'LIMIT1', 'sms_channel' => 'gsm'])->assertOk();
        $this->postJson('/api/rfid-scan', ['uid' => 'LIMIT1', 'sms_channel' => 'gsm'])->assertOk();

        $this->postJson('/api/rfid-scan', ['uid' => 'LIMIT1', 'sms_channel' => 'gsm'])
            ->assertStatus(429)
            ->assertJsonPath('reason', 'daily_limit_reached');

        // The repeat tap is not persisted, so only the time-in/time-out row remains.
        $this->assertDatabaseCount('entry_logs', 1);

        $guard = $this->guard();

        $this->actingAs($guard)
            ->getJson('/Security/kiosk/latest')
            ->assertOk()
            ->assertJsonPath('scan.reason', 'daily_limit_reached')
            ->assertJsonPath('scan.result', 'denied')
            ->assertJsonPath('scan.name', 'Ana Reyes');

        $this->actingAs($guard)
            ->get('/Security/dashboard')
            ->assertOk()
            ->assertSee('Ana Reyes')
            ->assertSee('Tap Limit Reached');
    }
}
