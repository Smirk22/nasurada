<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistrarStudentStoreTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): User
    {
        return User::firstOrCreate(
            ['email' => 'registrar-store@example.com'],
            [
                'username' => 'registrar-store',
                'password' => bcrypt('password'),
                'role' => 'Registrar',
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'student_number' => 'TST12345678',
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'phone_number' => '09171234567',
            'rfid_tag' => 'REGISTRAR-TEST-TAG',
        ], $overrides);
    }

    /**
     * A real 1x1 PNG, because this PHP build may not have GD enabled.
     */
    private function fakePng(string $name = 'student.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sevs_photo_');
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        file_put_contents($path, $png);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function test_phone_rfid_and_photo_are_required_to_register_a_student(): void
    {
        $this->actingAs($this->registrar())
            ->post('/registrar/students', $this->payload([
                'phone_number' => null,
                'rfid_tag' => null,
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors(['phone_number', 'rfid_tag', 'photo']);

        $this->assertSame(0, Student::count());
    }

    public function test_student_can_be_registered_with_a_required_photo(): void
    {
        Storage::fake('public');

        $this->actingAs($this->registrar())
            ->post('/registrar/students', $this->payload([
                'photo' => $this->fakePng(),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $student = Student::where('student_number', 'TST12345678')->sole();

        $this->assertSame('09171234567', $student->phone_number);
        $this->assertSame('REGISTRAR-TEST-TAG', $student->rfid_tag);
        $this->assertStringStartsWith('student-photos/', $student->photo);
        Storage::disk('public')->assertExists($student->photo);
    }

    public function test_duplicate_student_number_check_endpoint_reports_existing_numbers(): void
    {
        Student::create([
            'student_number' => 'TST12345678',
            'first_name' => 'Existing',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        $this->actingAs($this->registrar())
            ->getJson(route('registrar.students.check-number', ['student_number' => 'tst12345678']))
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'message' => 'This student number already exists in the system.',
            ]);

        $this->actingAs($this->registrar())
            ->getJson(route('registrar.students.check-number', ['student_number' => 'TST87654321']))
            ->assertOk()
            ->assertJson([
                'exists' => false,
                'message' => null,
            ]);
    }

    public function test_duplicate_photo_is_rejected(): void
    {
        Storage::fake('public');
        $registrar = $this->registrar();

        $this->actingAs($registrar)
            ->post('/registrar/students', $this->payload([
                'photo' => $this->fakePng(),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($registrar)
            ->from('/registrar/students')
            ->post('/registrar/students', $this->payload([
                'student_number' => 'TST87654321',
                'rfid_tag' => 'SECOND-PHOTO-TAG',
                'photo' => $this->fakePng(),
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors([
                'photo' => 'This photo is already used by another student record.',
            ]);

        $this->assertSame(1, Student::count());
    }

    public function test_duplicate_student_number_shows_an_error_in_the_add_student_modal(): void
    {
        Storage::fake('public');
        $registrar = $this->registrar();

        Student::create([
            'student_number' => 'TST12345678',
            'first_name' => 'Existing',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        $payload = $this->payload([
            'form_context' => 'add',
            'rfid_tag' => 'NEW-DUPLICATE-TAG',
            'photo' => $this->fakePng(),
        ]);

        $this->actingAs($registrar)
            ->from('/registrar/students')
            ->post('/registrar/students', $payload)
            ->assertRedirect()
            ->assertSessionHasErrors([
                'student_number' => 'This student number already exists in the system.',
            ]);

        $this->actingAs($registrar)
            ->from('/registrar/students')
            ->followingRedirects()
            ->post('/registrar/students', $payload)
            ->assertOk()
            ->assertSee('This student number already exists in the system.')
            ->assertSee('Add New Student')
            ->assertSee("openModal('addModal')", false);
    }

    public function test_registrar_can_add_a_course_and_register_a_student_in_it(): void
    {
        Storage::fake('public');
        $registrar = $this->registrar();

        $this->actingAs($registrar)
            ->postJson('/registrar/courses', ['course' => 'BSBA'])
            ->assertOk()
            ->assertJsonPath('course', 'BSBA')
            ->assertJsonPath('courses.BSBA', 'BSBA');

        $this->actingAs($registrar)
            ->get('/registrar/students')
            ->assertOk()
            ->assertSee('Add course')
            ->assertSee('BSBA');

        $this->actingAs($registrar)
            ->post('/registrar/students', $this->payload([
                'course' => 'BSBA',
                'photo' => $this->fakePng(),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('students', [
            'student_number' => 'TST12345678',
            'course' => 'BSBA',
        ]);
    }

    public function test_student_number_is_not_limited_to_eight_digits(): void
    {
        Storage::fake('public');

        $this->actingAs($this->registrar())
            ->post('/registrar/students', $this->payload([
                'student_number' => 'TST1234567890',
                'photo' => $this->fakePng(),
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('students', [
            'student_number' => 'TST1234567890',
        ]);
    }

    public function test_adding_a_duplicate_section_returns_an_error(): void
    {
        $this->actingAs($this->registrar())
            ->postJson('/registrar/sections', [
                'year_level' => 1,
                'semester' => '1st Semester',
                'section' => 'S1A1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'section' => 'Section S1A1 already exists for Year 1 (1st Semester).',
            ]);
    }

    public function test_student_records_can_be_filtered_by_the_semester_activator(): void
    {
        Student::create([
            'student_number' => 'TST11111111',
            'first_name' => 'First Semester',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        Student::create([
            'student_number' => 'TST22222222',
            'first_name' => 'Second Semester',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '2nd Semester',
            'section' => 'S2A2',
            'status' => 'Enrolled',
        ]);

        $this->actingAs($this->registrar())
            ->get(route('registrar.students', ['semester' => '1st Semester']))
            ->assertOk()
            ->assertSee('First Semester Student')
            ->assertDontSee('Second Semester Student');

        $this->actingAs($this->registrar())
            ->get(route('registrar.students', ['semester' => '2nd Semester']))
            ->assertOk()
            ->assertSee('Second Semester Student')
            ->assertDontSee('First Semester Student');
    }

    public function test_student_section_options_follow_the_bsit_year_and_semester_chart(): void
    {
        $this->actingAs($this->registrar())
            ->get('/registrar/students')
            ->assertOk()
            ->assertSee('S2A2')
            ->assertSee('S2B2')
            ->assertSee('S2C2')
            ->assertSee('S4B2')
            ->assertSee('S4C2')
            ->assertSee('S6B3')
            ->assertSee('S6C3')
            ->assertSee('S8C3')
            ->assertSee('S8C4');
    }

    public function test_non_image_photo_is_rejected(): void
    {
        Storage::fake('public');

        $this->actingAs($this->registrar())
            ->post('/registrar/students', $this->payload([
                'photo' => UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, Student::count());
    }
}
