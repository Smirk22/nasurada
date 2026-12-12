<?php

namespace Tests\Feature;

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
    private function registerPass(User $guard, array $overrides = []): TestResponse
    {
        return $this->actingAs($guard)->post('/Security/student-temporary-pass', array_merge([
            'student_name' => 'Student Limit',
            'id_type' => 'registration_card',
            'id_number' => '2026-90001',
            'visiting_department' => 'registrar',
            'reason' => 'loss_rfid',
            'rfid_tag' => 'TAP-DAY-TAG',
        ], $overrides));
    }

    public function test_tap_days_count_distinct_days_and_block_the_fourth_registration(): void
    {
        $guard = $this->guard();
        $start = Carbon::parse('2026-06-01 07:00:00');

        try {
            for ($day = 0; $day < 3; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard)
                    ->assertRedirect()
                    ->assertSessionHasNoErrors();

                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])
                    ->assertOk()
                    ->assertJsonPath('action', 'time_in');

                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])
                    ->assertOk()
                    ->assertJsonPath('action', 'time_out');
            }

            // Name casing and extra spacing must not let the student bypass the limit.
            $this->assertSame(3, StudentTemporaryPass::tapDayCount('  student   limit  '));
            $this->assertTrue(StudentTemporaryPass::hasReachedTapLimit('Student Limit'));

            Carbon::setTestNow($start->copy()->addDays(3));

            $this->registerPass($guard, ['rfid_tag' => 'TAP-DAY-TAG-2'])
                ->assertRedirect()
                ->assertSessionHasErrors('student_name');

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

        try {
            Carbon::setTestNow('2026-06-05 08:00:00');

            $this->registerPass($guard)->assertSessionHasNoErrors();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();

            Carbon::setTestNow('2026-06-05 13:00:00');

            $this->registerPass($guard)->assertSessionHasNoErrors();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();

            $this->assertSame(1, StudentTemporaryPass::tapDayCount('Student Limit'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_a_different_student_is_not_affected_by_another_students_tap_limit(): void
    {
        $guard = $this->guard();
        $start = Carbon::parse('2026-06-10 07:00:00');

        try {
            for ($day = 0; $day < 3; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard)->assertSessionHasNoErrors();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
                $this->postJson('/api/rfid-scan', ['uid' => 'TAP-DAY-TAG'])->assertOk();
            }

            $this->registerPass($guard, [
                'student_name' => 'Another Student',
                'id_number' => '2026-90002',
                'rfid_tag' => 'ANOTHER-TAG',
            ])->assertSessionHasNoErrors();

            $this->assertSame(0, StudentTemporaryPass::tapDayCount('Another Student'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_student_temporary_pass_list_shows_tap_days(): void
    {
        $guard = $this->guard();
        $start = Carbon::parse('2026-06-15 07:00:00');

        try {
            for ($day = 0; $day < 2; $day++) {
                Carbon::setTestNow($start->copy()->addDays($day));

                $this->registerPass($guard)->assertSessionHasNoErrors();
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
