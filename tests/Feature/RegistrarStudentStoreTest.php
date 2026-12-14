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
        return User::create([
            'username' => 'registrar-store',
            'email' => 'registrar-store@example.com',
            'password' => bcrypt('password'),
            'role' => 'Registrar',
        ]);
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
