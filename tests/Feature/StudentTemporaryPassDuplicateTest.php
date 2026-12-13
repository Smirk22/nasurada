<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentTemporaryPassDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private function guard(): User
    {
        return User::create([
            'username' => 'guard-duplicate',
            'email' => 'guard-duplicate@example.com',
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

    public function test_second_registration_for_same_student_is_rejected_while_active(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        $this->registerPass($guard, $student)->assertSessionHasNoErrors();

        $this->registerPass($guard, $student, [
            'rfid_tag' => 'DIFFERENT-TAG',
        ])->assertSessionHasErrors('student_id');

        $this->assertSame(1, StudentTemporaryPass::count());
        $this->assertDatabaseMissing('student_temporary_passes', [
            'rfid_tag' => 'DIFFERENT-TAG',
        ]);
    }

    public function test_removed_pass_is_reused_when_the_same_student_returns(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        $this->registerPass($guard, $student)->assertSessionHasNoErrors();

        $original = StudentTemporaryPass::sole();

        $this->actingAs($guard)
            ->delete("/Security/student-temporary-passes/{$original->id}")
            ->assertRedirect();

        $this->assertNotNull($original->fresh()->removed_at);

        $this->registerPass($guard, $student, [
            'visiting_department' => 'library',
            'reason' => 'loss_of_id',
            'rfid_tag' => 'REUSE-TAG',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, StudentTemporaryPass::count());

        $reused = $original->fresh();
        $this->assertNull($reused->removed_at);
        $this->assertSame('REUSE-TAG', $reused->rfid_tag);
        $this->assertSame($student->id, $reused->student_id);
        $this->assertNotNull($reused->photo_verified_at);
    }

    public function test_legacy_pass_with_matching_student_number_is_reused(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        $legacy = StudentTemporaryPass::create([
            'student_id' => null,
            'student_name' => 'Student Limit',
            'id_type' => 'student_id',
            'id_number' => $student->student_number,
            'visiting_department' => 'registrar',
            'reason' => 'loss_rfid',
            'rfid_tag' => 'LEGACY-TAG',
            'removed_at' => now(),
        ]);

        $this->registerPass($guard, $student, [
            'rfid_tag' => 'NEW-TAG',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, StudentTemporaryPass::count());

        $reused = $legacy->fresh();
        $this->assertSame($student->id, $reused->student_id);
        $this->assertNull($reused->removed_at);
        $this->assertSame('NEW-TAG', $reused->rfid_tag);
    }

    public function test_two_different_students_with_the_same_name_can_each_get_a_pass(): void
    {
        $guard = $this->guard();
        $first = $this->student();
        $second = $this->student([
            'student_number' => 'TST90000002',
        ]);

        $this->registerPass($guard, $first)->assertSessionHasNoErrors();

        $this->registerPass($guard, $second, [
            'rfid_tag' => 'SECOND-TAG',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, StudentTemporaryPass::count());
        $this->assertDatabaseHas('student_temporary_passes', [
            'student_id' => $second->id,
            'rfid_tag' => 'SECOND-TAG',
        ]);
    }

    public function test_incomplete_student_record_cannot_get_a_pass(): void
    {
        $guard = $this->guard();
        $student = $this->student(['photo' => null]);

        $this->registerPass($guard, $student)->assertSessionHasErrors('student_id');

        $this->assertSame(0, StudentTemporaryPass::count());
    }

    public function test_photo_verification_is_required(): void
    {
        $guard = $this->guard();
        $student = $this->student();

        $this->registerPass($guard, $student, [
            'photo_verified' => null,
        ])->assertSessionHasErrors('photo_verified');

        $this->assertSame(0, StudentTemporaryPass::count());
    }
}
