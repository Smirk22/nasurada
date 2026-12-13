<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitorLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guard_dashboard_shows_visitor_list_link_and_no_pass_duration(): void
    {
        $user = User::create([
            'username' => 'guard2',
            'email' => 'guard2@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($user)
            ->get('/Security/dashboard')
            ->assertOk()
            ->assertSee('Student Temporary Pass', false)
            ->assertSee("Visitor's Temporary Pass", false)
            ->assertDontSee('Pass Valid For');
    }

    public function test_visitor_temporary_pass_form_lives_on_its_own_tab(): void
    {
        $user = User::create([
            'username' => 'guard-visitor-tab',
            'email' => 'guard-visitor-tab@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($user)
            ->get('/Security/dashboard')
            ->assertOk()
            ->assertDontSee('Register Temporary Pass')
            ->assertDontSee('/Security/visitor-logs', false);

        $this->actingAs($user)
            ->get('/Security/visitor-temporary-pass')
            ->assertOk()
            ->assertSee("Visitor's Temporary Pass", false)
            ->assertSee('Register Temporary Pass')
            ->assertSee('Visitor Temporary Pass List')
            ->assertSee('action="'.route('guard.visitor.store').'"', false);
    }

    public function test_visitor_temporary_pass_list_is_not_reset_daily(): void
    {
        $user = User::create([
            'username' => 'guard-visitor-list',
            'email' => 'guard-visitor-list@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        Visitor::create([
            'visitor_name' => 'Past Visitor',
            'id_type' => 'passport',
            'id_number' => 'P0000001',
            'visiting_department' => 'registrar',
            'rfid_tag' => 'PAST-TAG',
        ]);

        EntryLog::create([
            'card_uid' => 'PAST-TAG',
            'pass_type' => EntryLog::PASS_VISITOR,
            'date' => today()->subDay()->toDateString(),
            'time_in' => '08:00:00',
            'time_out' => '09:00:00',
            'status' => 'granted',
        ]);

        $this->actingAs($user)
            ->get('/Security/visitor-temporary-pass')
            ->assertOk()
            ->assertSee('Past Visitor')
            ->assertSee(today()->subDay()->format('M d, Y'));
    }

    public function test_visitor_can_be_registered_listed_removed_and_then_reassigned(): void
    {
        $user = User::create([
            'username' => 'guard1',
            'email' => 'guard1@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($user)
            ->post('/Security/visitor', [
                'visitor_name' => 'Visitor One',
                'id_type' => 'passport',
                'id_number' => 'P1234567',
                'visiting_department' => 'registrar',
                'rfid_tag' => 'test-1',
            ])
            ->assertRedirect();

        $visitor = Visitor::firstOrFail();

        $this->assertSame('TEST-1', $visitor->rfid_tag);
        $this->assertNull($visitor->removed_at);

        $this->postJson('/api/rfid-scan', ['uid' => 'test-1'])
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('entry_logs', [
            'card_uid' => 'TEST-1',
            'pass_type' => EntryLog::PASS_VISITOR,
            'status' => 'granted',
        ]);

        $this->actingAs($user)
            ->get('/Security/visitor-temporary-pass')
            ->assertOk()
            ->assertSee('Visitor One');

        $this->actingAs($user)
            ->delete("/Security/visitors/{$visitor->id}")
            ->assertRedirect();

        $this->assertNotNull($visitor->fresh()->removed_at);

        $this->postJson('/api/rfid-scan', ['uid' => 'test-1'])
            ->assertNotFound()
            ->assertJson(['reason' => 'unknown_card']);

        $this->assertDatabaseHas('entry_logs', [
            'card_uid' => 'TEST-1',
            'status' => 'unknown',
            'reason' => 'unknown_card',
        ]);

        $this->actingAs($user)
            ->get('/Security/dashboard')
            ->assertOk()
            ->assertSee('Unregistered Tag');

        $this->actingAs($user)
            ->getJson('/Security/kiosk/latest')
            ->assertOk()
            ->assertJsonPath('scan.action', 'UNKNOWN')
            ->assertJsonPath('scan.is_visitor', false)
            ->assertJsonPath('scan.reason', 'unknown_card');

        $this->actingAs($user)
            ->post('/Security/visitor', [
                'visitor_name' => 'Visitor Two',
                'id_type' => 'passport',
                'id_number' => 'P7654321',
                'visiting_department' => 'admin',
                'rfid_tag' => 'test-1',
            ])
            ->assertRedirect();

        $visitor->refresh();

        $this->assertSame('Visitor Two', $visitor->visitor_name);
        $this->assertNull($visitor->removed_at);
        $this->assertSame(1, Visitor::count());
    }

    public function test_guard_cannot_register_the_same_visitor_credentials_twice_with_a_different_rfid_tag(): void
    {
        $guard = User::create([
            'username' => 'guard-duplicate',
            'email' => 'guard-duplicate@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Juan Cruz',
                'id_type' => 'registration_card',
                'id_number' => '2026-00123',
                'visiting_department' => 'loss_of_rfid_id',
                'rfid_tag' => 'PASS-ONE',
            ])
            ->assertRedirect();

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Juan Cruz',
                'id_type' => 'registration_card',
                'id_number' => '2026-00123',
                'visiting_department' => 'loss_of_rfid_id',
                'rfid_tag' => 'PASS-TWO',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('visitor_name');

        $this->assertSame(1, Visitor::count());
        $this->assertDatabaseMissing('visitors', ['rfid_tag' => 'PASS-TWO']);
    }

    public function test_guard_cannot_register_the_same_student_pass_credentials_twice_with_a_different_rfid_tag(): void
    {
        $guard = User::create([
            'username' => 'guard-duplicate-student-pass',
            'email' => 'guard-duplicate-student-pass@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $student = Student::create([
            'student_number' => 'ANA90000001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'course' => 'BSIT',
            'year_level' => 1,
            'section' => 'S1A1',
            'photo' => 'student-photos/ana-reyes.jpg',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'card_type' => 'student',
        ]);

        $this->actingAs($guard)
            ->post('/Security/student-temporary-pass', [
                'student_id' => $student->id,
                'visiting_department' => 'registrar',
                'reason' => 'loss_of_rfid',
                'rfid_tag' => 'STUDENT-PASS-ONE',
                'photo_verified' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($guard)
            ->post('/Security/student-temporary-pass', [
                'student_id' => $student->id,
                'visiting_department' => 'registrar',
                'reason' => 'loss_of_rfid',
                'rfid_tag' => 'STUDENT-PASS-TWO',
                'photo_verified' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('student_id');

        $this->assertSame(1, StudentTemporaryPass::count());
        $this->assertSame(0, Visitor::count());
        $this->assertDatabaseMissing('student_temporary_passes', ['rfid_tag' => 'STUDENT-PASS-TWO']);
    }

    public function test_name_variations_and_id_numbers_are_treated_as_duplicate_credentials(): void
    {
        $guard = User::create([
            'username' => 'guard-duplicate-variants',
            'email' => 'guard-duplicate-variants@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Maria Santos',
                'id_type' => 'passport',
                'id_number' => 'P1234567',
                'visiting_department' => 'registrar',
                'rfid_tag' => 'MARIA-1',
            ])
            ->assertRedirect();

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => '  maria   santos  ',
                'id_type' => 'passport',
                'id_number' => 'P9999999',
                'visiting_department' => 'registrar',
                'rfid_tag' => 'MARIA-2',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('visitor_name');

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Someone Else',
                'id_type' => 'passport',
                'id_number' => 'p1234567',
                'visiting_department' => 'registrar',
                'rfid_tag' => 'MARIA-3',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('visitor_name');

        $this->assertSame(1, Visitor::count());
    }

    public function test_student_temporary_pass_uses_its_own_table_and_is_released_when_the_student_taps_out(): void
    {
        $guard = User::create([
            'username' => 'guard-tapout',
            'email' => 'guard-tapout@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $student = Student::create([
            'student_number' => 'TAP90000001',
            'first_name' => 'Student',
            'last_name' => 'Tapout',
            'course' => 'BSIT',
            'year_level' => 1,
            'section' => 'S1A1',
            'photo' => 'student-photos/student-tapout.jpg',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'card_type' => 'student',
        ]);

        $this->actingAs($guard)
            ->post('/Security/student-temporary-pass', [
                'student_id' => $student->id,
                'visiting_department' => 'registrar',
                'reason' => 'loss_of_rfid',
                'rfid_tag' => 'TAPOUT-TAG',
                'photo_verified' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $studentPass = StudentTemporaryPass::firstOrFail();

        $this->assertSame(0, Visitor::count());
        $this->assertNull($studentPass->removed_at);

        // First tap is a time-in.
        $this->postJson('/api/rfid-scan', ['uid' => 'TAPOUT-TAG'])
            ->assertOk()
            ->assertJson(['status' => 'success', 'action' => 'time_in']);

        // Second tap is a time-out, which ends the temporary pass.
        $this->postJson('/api/rfid-scan', ['uid' => 'TAPOUT-TAG'])
            ->assertOk()
            ->assertJson(['status' => 'success', 'action' => 'time_out']);

        $studentPass->refresh();

        $this->assertNotNull($studentPass->removed_at);
        $this->assertSame(0, StudentTemporaryPass::active()->count());

        // The released RFID tag is no longer linked to the student.
        $this->postJson('/api/rfid-scan', ['uid' => 'TAPOUT-TAG'])
            ->assertNotFound()
            ->assertJson(['reason' => 'unknown_card']);

        // Another student can now reuse the same RFID tag.
        $nextStudent = Student::create([
            'student_number' => 'NXT90000001',
            'first_name' => 'Next',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'section' => 'S1A1',
            'photo' => 'student-photos/next-student.jpg',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'card_type' => 'student',
        ]);

        $this->actingAs($guard)
            ->post('/Security/student-temporary-pass', [
                'student_id' => $nextStudent->id,
                'visiting_department' => 'registrar',
                'reason' => 'enrolling',
                'rfid_tag' => 'TAPOUT-TAG',
                'photo_verified' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('student_temporary_passes', [
            'student_name' => 'Next Student',
            'rfid_tag' => 'TAPOUT-TAG',
            'removed_at' => null,
        ]);

        $this->assertDatabaseMissing('visitors', [
            'rfid_tag' => 'TAPOUT-TAG',
        ]);
    }

    public function test_student_temporary_pass_list_is_paginated(): void
    {
        $guard = User::create([
            'username' => 'guard-pagination',
            'email' => 'guard-pagination@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        foreach (range(1, 12) as $index) {
            $studentPass = StudentTemporaryPass::create([
                'student_name' => 'Student '.$index,
                'id_type' => 'registration_card',
                'id_number' => '2026-'.str_pad((string) $index, 5, '0', STR_PAD_LEFT),
                'visiting_department' => 'registrar',
                'reason' => 'enrolling',
                'rfid_tag' => 'PAGE-TAG-'.$index,
            ]);

            $studentPass->timestamps = false;
            $studentPass->forceFill([
                'created_at' => now()->subMinutes($index),
            ])->saveQuietly();
        }

        $this->actingAs($guard)
            ->get('/Security/visitors')
            ->assertOk()
            ->assertSee('Showing')
            ->assertSee('temporary pass')
            ->assertSee('page=2')
            ->assertViewHas('visitors', function ($visitors) {
                return $visitors->count() === 10 && $visitors->total() === 12;
            });

        $this->actingAs($guard)
            ->get('/Security/visitors?page=2')
            ->assertOk()
            ->assertViewHas('visitors', function ($visitors) {
                return $visitors->count() === 2 && $visitors->currentPage() === 2;
            });
    }

    public function test_visitor_credentials_can_be_reused_after_the_pass_is_removed(): void
    {
        $guard = User::create([
            'username' => 'guard-reuse',
            'email' => 'guard-reuse@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Juan Cruz',
                'id_type' => 'registration_card',
                'id_number' => '2026-00123',
                'visiting_department' => 'loss_of_rfid_id',
                'rfid_tag' => 'OLD-TAG',
            ])
            ->assertRedirect();

        $visitor = Visitor::firstOrFail();

        $this->actingAs($guard)
            ->delete("/Security/visitors/{$visitor->id}")
            ->assertRedirect();

        $this->actingAs($guard)
            ->post('/Security/visitor', [
                'visitor_name' => 'Juan Cruz',
                'id_type' => 'registration_card',
                'id_number' => '2026-00123',
                'visiting_department' => 'loss_of_rfid_id',
                'rfid_tag' => 'NEW-TAG',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // The removed pass stays in history; a fresh active pass is created.
        $this->assertSame(2, Visitor::count());
        $this->assertNotNull($visitor->fresh()->removed_at);
        $this->assertDatabaseHas('visitors', [
            'rfid_tag' => 'NEW-TAG',
            'visitor_name' => 'Juan Cruz',
            'removed_at' => null,
        ]);
    }
}
