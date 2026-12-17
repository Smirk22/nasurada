<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentTemporaryPassTapLimitTest extends TestCase
{
    use RefreshDatabase;

    private function guard(): User
    {
        return User::create([
            'username' => 'guard-tap-days',
            'email' => 'guard-tap-days@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'student_number' => 'TST90000001',
            'first_name' => 'Student',
            'last_name' => 'Limit',
            'course' => 'BSIT',
            'year_level' => 1,
            'section' => 'S1A1',
            'photo' => 'student-photos/student-limit.jpg',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'card_type' => 'student',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function registerPass(User $guard, Student $student, array $overrides = []): TestResponse
    {
        return $this->actingAs($guard)->post('/Security/student-temporary-pass', array_merge([
            'student_id' => $student->id,
            'visiting_department' => 'registrar',
            'reason' => 'loss_rfid',
            'rfid_tag' => 'TAP-DAY-TAG',
            'photo_verified' => '1',
        ], $overrides));
    }

    public function test_tap_days_count_distinct_days_and_block_the_fourth_registration(): void
    {
        $guard = $this->guard();
        $student = $this->student();
        $start = Carbon::parse('2026-06-01 07:00:00');

        try {
            for ($day = 0; $day < 3; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard, $student)
                    ->assertRedirect()
                    ->assertSessionHasNoErrors();

                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])
                    ->assertOk()
                    ->assertJsonPath('action', 'time_in');

                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])
                    ->assertOk()
                    ->assertJsonPath('action', 'time_out');
            }

            $this->assertSame(3, StudentTemporaryPass::tapDayCountForStudent($student->id, ['Student Limit']));

            // Renaming the student record must not reset the student's limit.
            $student->update(['first_name' => 'Renamed']);

            Carbon::setTestNow($start->copy()->addDays(3));

            $this->registerPass($guard, $student, ['rfid_tag' => 'TAP-DAY-TAG-2'])
                ->assertRedirect()
                ->assertSessionHasErrors('student_id');

            $this->assertDatabaseMissing('student_temporary_passes', [
                'rfid_tag' => 'TAP-DAY-TAG-2',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_multiple_taps_on_the_same_day_count_as_one_tap_day(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        try {
            Carbon::setTestNow('2026-06-05 08:00:00');

            $this->registerPass($guard, $student)->assertSessionHasNoErrors();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();

            // The student already completed a time in and time out today, so
            // another registration the same day is refused.
            Carbon::setTestNow('2026-06-05 13:00:00');

            $this->registerPass($guard, $student)
                ->assertRedirect()
                ->assertSessionHasErrors('student_id');

            $this->assertSame(1, StudentTemporaryPass::tapDayCountForStudent($student->id, ['Student Limit']));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_registration_is_allowed_again_the_next_day(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        try {
            Carbon::setTestNow('2026-06-15 08:00:00');

            $this->registerPass($guard, $student)->assertSessionHasNoErrors();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertJsonPath('action', 'time_in');
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertJsonPath('action', 'time_out');

            $this->registerPass($guard, $student)->assertSessionHasErrors('student_id');

            Carbon::setTestNow('2026-06-16 08:00:00');

            $this->registerPass($guard, $student, ['rfid_tag' => 'NEXT-DAY-TAG'])
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_manual_removal_without_any_tap_allows_reregistration_the_same_day(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        $this->registerPass($guard, $student)->assertSessionHasNoErrors();

        $pass = StudentTemporaryPass::sole();

        $this->actingAs($guard)
            ->delete("/Security/student-temporary-passes/{$pass->id}")
            ->assertRedirect();

        // No time in / time out was recorded, so the student may be
        // registered again today with a different tag.
        $this->registerPass($guard, $student, ['rfid_tag' => 'REISSUED-TAG'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, StudentTemporaryPass::count());
        $this->assertNull($pass->fresh()->removed_at);
    }

    public function test_a_different_student_is_not_affected_by_another_students_tap_limit(): void
    {
        $guard = $this->guard();
        $student = $this->student();
        $otherStudent = $this->student([
            'student_number' => 'TST90000002',
            'first_name' => 'Another',
            'last_name' => 'Student',
        ]);
        $start = Carbon::parse('2026-06-10 07:00:00');

        try {
            for ($day = 0; $day < 3; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard, $student)->assertSessionHasNoErrors();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            }

            $this->registerPass($guard, $otherStudent, [
                'rfid_tag' => 'ANOTHER-TAG',
            ])->assertSessionHasNoErrors();

            $this->assertSame(0, StudentTemporaryPass::tapDayCountForStudent($otherStudent->id, ['Another Student']));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_reset_button_clears_tap_days_and_allows_the_student_to_scan_again(): void
    {
        $guard = $this->guard();
        $student = $this->student();
        $start = Carbon::parse('2026-06-20 07:00:00');

        try {
            for ($day = 0; $day < 3; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard, $student)->assertSessionHasNoErrors();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertJsonPath('action', 'time_in');
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertJsonPath('action', 'time_out');
            }

            $pass = StudentTemporaryPass::where('student_id', $student->id)->sole();
            $this->assertSame(3, $pass->tapDaysUsed());

            // Next day: the 3-day limit refuses another registration.
            Carbon::setTestNow($start->copy()->addDays(3));
            $this->registerPass($guard, $student)->assertSessionHasErrors('student_id');

            // The list shows the Reset button; pressing it clears the used days.
            $this->actingAs($guard)
                ->get('/Security/visitors')
                ->assertOk()
                ->assertSee('Reset');

            $this->actingAs($guard)
                ->post("/Security/student-temporary-passes/{$pass->id}/reset")
                ->assertRedirect();

            $this->assertSame(0, $pass->fresh()->tapDaysUsed());

            // The student can now be registered again and scanned.
            Carbon::setTestNow($start->copy()->addDays(3)->addMinute());

            $this->registerPass($guard, $student, ['rfid_tag' => 'AFTER-RESET-TAG'])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->postJson('/api/rfid-scan', ['uid' => 'AFTER-RESET-TAG'])->assertJsonPath('action', 'time_in');
            $this->postJson('/api/rfid-scan', ['uid' => 'AFTER-RESET-TAG'])->assertJsonPath('action', 'time_out');

            $this->assertSame(1, $pass->fresh()->tapDaysUsed());
            $this->assertSame(1, StudentTemporaryPass::tapDayCountForStudent($student->id, ['Student Limit']));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_student_temporary_pass_list_shows_tap_days(): void
    {
        $guard = $this->guard();
        $student = $this->student();
        $start = Carbon::parse('2026-06-15 07:00:00');

        try {
            for ($day = 0; $day < 2; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard, $student)->assertSessionHasNoErrors();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            }

            $this->actingAs($guard)
                ->get('/Security/visitors')
                ->assertOk()
                ->assertSee('Taps / Days')
                ->assertSee('2 / 3 days')
                ->assertSee('1 day left');
        } finally {
            Carbon::setTestNow();
        }
    }
}
