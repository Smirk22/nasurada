<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): User
    {
        return User::firstOrCreate(
            ['email' => 'registrar-archive@example.com'],
            [
                'username' => 'registrar-archive',
                'password' => bcrypt('password'),
                'role' => 'Registrar',
            ]
        );
    }

    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'student_number' => 'TST12345678',
            'first_name' => 'Archived',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'rfid_tag' => 'ARCHIVE-TAG',
            'status' => 'Enrolled',
        ], $overrides));
    }

    public function test_archiving_moves_a_student_to_the_archive_tab(): void
    {
        $student = $this->student();

        $log = EntryLog::create([
            'student_id' => $student->id,
            'card_uid' => 'ARCHIVE-TAG',
            'date' => today()->toDateString(),
            'time_in' => '08:00:00',
            'time_out' => '17:00:00',
            'status' => 'granted',
        ]);

        $this->actingAs($this->registrar())
            ->from(route('registrar.students'))
            ->post(route('registrar.students.archive', $student))
            ->assertRedirect(route('registrar.students'));

        $student->refresh();

        $this->assertNotNull($student->archived_at);
        $this->assertSame('ARCHIVE-TAG', $student->rfid_tag);
        $this->assertNull($student->archived_rfid_tag);
        $this->assertDatabaseHas('entry_logs', ['id' => $log->id, 'student_id' => $student->id]);

        $this->actingAs($this->registrar())
            ->get(route('entry-logs.index'))
            ->assertOk()
            ->assertSee('S1A1');

        $this->actingAs($this->registrar())
            ->getJson(route('entry-logs.getByStudentNumber', ['student_number' => $student->student_number]))
            ->assertOk()
            ->assertJsonFragment(['id' => $log->id]);

        $this->actingAs($this->registrar())
            ->get(route('registrar.students'))
            ->assertOk()
            ->assertDontSee('TST12345678');

        $this->actingAs($this->registrar())
            ->get(route('rdashboard').'#archived-students')
            ->assertOk()
            ->assertSee('Archived Students')
            ->assertSee('TST12345678')
            ->assertSee('ARCHIVE-TAG')
            ->assertSee(route('registrar.students.restore', $student), false)
            ->assertSee(route('entry-logs.index', ['student_number' => $student->student_number]), false);
    }

    public function test_an_archived_student_can_be_restored(): void
    {
        $student = $this->student(['archived_at' => now()]);

        $this->actingAs($this->registrar())
            ->patch(route('registrar.students.restore', $student))
            ->assertRedirect(route('rdashboard').'#archived-students')
            ->assertSessionHas('success', 'Student restored to the active student records. Their RFID tag remains assigned.');

        $student->refresh();

        $this->assertNull($student->archived_at);
        $this->assertNull($student->archived_rfid_tag);
        $this->assertSame('ARCHIVE-TAG', $student->rfid_tag);

        $this->actingAs($this->registrar())
            ->get(route('registrar.students'))
            ->assertOk()
            ->assertSee('TST12345678');
    }

    public function test_restore_does_not_duplicate_an_archived_rfid_tag_that_was_reused(): void
    {
        $archived = $this->student([
            'student_number' => 'TST11111111',
            'archived_at' => now(),
            'archived_rfid_tag' => 'ARCHIVE-TAG',
            'rfid_tag' => null,
        ]);

        $this->student([
            'student_number' => 'TST22222222',
            'rfid_tag' => 'ARCHIVE-TAG',
        ]);

        $this->actingAs($this->registrar())
            ->patch(route('registrar.students.restore', $archived))
            ->assertRedirect(route('rdashboard').'#archived-students')
            ->assertSessionHas(
                'success',
                'Student restored to the active student records, but their archived RFID tag is already in use. Assign a new tag if needed.'
            );

        $archived->refresh();

        $this->assertNull($archived->archived_at);
        $this->assertNull($archived->rfid_tag);
        $this->assertNull($archived->archived_rfid_tag);
    }

    public function test_an_archived_student_cannot_scan_in(): void
    {
        $student = $this->student([
            'enrollment_confirmed' => true,
            'school_year' => Student::currentSchoolYear(),
        ]);

        $this->actingAs($this->registrar())
            ->from(route('registrar.students'))
            ->post(route('registrar.students.archive', $student))
            ->assertRedirect(route('registrar.students'));

        $this->postJson('/api/rfid-scan', ['uid' => 'ARCHIVE-TAG'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'archived_student');

        $this->assertDatabaseHas('entry_logs', [
            'card_uid' => 'ARCHIVE-TAG',
            'student_id' => $student->id,
            'status' => 'denied',
            'reason' => 'archived_student',
        ]);
    }
}
