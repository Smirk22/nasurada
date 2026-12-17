<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class StudentRecordsExportTest extends TestCase
{
    use DatabaseMigrations;

    private function registrar(): User
    {
        return User::create([
            'username' => 'registrar-export',
            'email' => 'registrar-export@example.com',
            'password' => bcrypt('password'),
            'role' => 'Registrar',
        ]);
    }

    private function createStudents(): void
    {
        Student::create([
            'student_number' => 'MAR87654321',
            'first_name' => 'Juan',
            'last_name' => 'Cruz',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'phone_number' => '09171234567',
            'rfid_tag' => 'ABC123',
            'status' => 'Enrolled',
        ]);

        Student::create([
            'student_number' => 'ENG12345678',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'course' => 'BSIT',
            'year_level' => 2,
            'semester' => '2nd Semester',
            'section' => 'S3B1',
            'status' => 'Enrolled',
        ]);
    }

    public function test_sidebar_link_opens_the_export_records_tab(): void
    {
        $this->createStudents();

        $this->actingAs($this->registrar())
            ->get(route('rdashboard'))
            ->assertOk()
            ->assertSee('Export Records')
            ->assertSee('data-registrar-tab-link="export"', false)
            ->assertSee(route('rdashboard').'#export-records', false)
            ->assertDontSee('role="tablist"', false)
            ->assertDontSee('Manage Records')
            ->assertSee('Year Level')
            ->assertSee('id="export_search"', false)
            ->assertSee('id="export_year"', false)
            ->assertDontSee('id="export_semester"', false)
            ->assertSee('id="export_section"', false)
            ->assertSee('value="S1A1"', false)
            ->assertSee('value="S3B1"', false)
            ->assertSee('value="S7C4"', false)
            ->assertSee(route('registrar.students.export'), false)
            ->assertSee('Export Reports (Excel)')
            ->assertSee(route('registrar.reports.export'), false);
    }

    public function test_registrar_can_download_student_records(): void
    {
        $this->createStudents();

        $response = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export'));

        $response->assertOk();

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('student_records_', $disposition);
        $this->assertStringContainsString('.xls', $disposition);

        $content = $response->streamedContent();
        $this->assertStringContainsString('Student Number', $content);
        $this->assertStringContainsString('Full Name', $content);
        $this->assertStringContainsString('Course', $content);
        $this->assertStringContainsString('Year Level', $content);
        $this->assertStringContainsString('Semester', $content);
        $this->assertStringContainsString('Section', $content);
        $this->assertStringContainsString('RFID Tag', $content);
        $this->assertStringContainsString('Status', $content);
        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringContainsString('Juan Cruz', $content);
        $this->assertStringContainsString('ENG12345678', $content);
        $this->assertStringNotContainsString('First Name', $content);
        $this->assertStringNotContainsString('Last Name', $content);
        $this->assertStringNotContainsString('Phone Number', $content);
        $this->assertStringNotContainsString('School Year', $content);
        $this->assertStringNotContainsString('Enrollment Confirmed', $content);
        $this->assertStringNotContainsString('Card Type', $content);
        $this->assertStringNotContainsString('Valid Until', $content);
        $this->assertStringNotContainsString('Photo', $content);
        $this->assertStringNotContainsString('Registered', $content);
        $this->assertStringNotContainsString('Updated', $content);
    }

    public function test_registrar_can_download_reports_as_excel_summary(): void
    {
        $this->createStudents();

        $response = $this->actingAs($this->registrar())
            ->get(route('registrar.reports.export'));

        $response->assertOk();

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('student_reports_', $disposition);
        $this->assertStringContainsString('.xls', $disposition);
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        // The report keeps its own summary content.
        $this->assertStringContainsString('IETI SEVS - STUDENT REPORTS', $content);
        $this->assertStringContainsString('Enrollment Summary', $content);
        $this->assertStringContainsString('Students by Year and Section', $content);
        $this->assertStringContainsString('RFID and Access Card Summary', $content);
        $this->assertStringContainsString('Total Students', $content);
        $this->assertStringContainsString('With Registered RFID', $content);
        $this->assertStringContainsString('S1A1', $content);
        $this->assertStringContainsString('S3B1', $content);

        // It must not duplicate the per-student records export.
        $this->assertStringNotContainsString('<th>Student Number</th>', $content);
        $this->assertStringNotContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
        $this->assertStringNotContainsString('Juan', $content);
        $this->assertStringNotContainsString('Maria', $content);
    }

    public function test_report_honors_section_filter(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.reports.export', ['section' => 'S1A1']))
            ->streamedContent();

        $this->assertStringContainsString('Scope', $content);
        $this->assertStringContainsString('<td>1</td><td>S1A1</td><td>1</td>', $content);
        $this->assertStringNotContainsString('S3B1', $content);
        $this->assertStringNotContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
    }

    public function test_report_export_is_recorded_in_the_activity_monitor(): void
    {
        $this->createStudents();

        $this->actingAs($this->registrar())
            ->get(route('registrar.reports.export'))
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'registrar-export',
            'role' => 'Registrar',
            'action' => 'Exported Student Reports',
        ]);
    }

    public function test_export_honors_student_list_filters(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', ['search' => 'Juan']))
            ->streamedContent();

        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
    }

    public function test_export_student_picker_searches_current_student_records(): void
    {
        $this->createStudents();

        Student::create([
            'student_number' => 'ARC12345678',
            'first_name' => 'Archived',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Unenrolled',
            'archived_at' => now(),
        ]);

        $registrar = $this->registrar();

        $this->actingAs($registrar)
            ->get(route('rdashboard'))
            ->assertOk()
            ->assertSee('id="export_search"', false)
            ->assertSee('id="export_student_results"', false)
            ->assertSee('Search student name or student #...', false)
            ->assertSee('Click a student to select', false)
            ->assertSee('const EXPORT_STUDENT_SEARCH_URL =', false);

        $this->actingAs($registrar)
            ->getJson(route('registrar.students.search', ['q' => 'j']))
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.student_number', 'MAR87654321')
            ->assertJsonPath('students.0.name', 'Juan Cruz')
            ->assertJsonPath('students.0.course', 'BSIT')
            ->assertJsonPath('students.0.year_level', 1)
            ->assertJsonPath('students.0.section', 'S1A1')
            ->assertJsonPath('students.0.status', 'Enrolled');

        $this->actingAs($registrar)
            ->getJson(route('registrar.students.search', ['q' => 'Archived']))
            ->assertOk()
            ->assertJsonCount(0, 'students');

        $this->actingAs($registrar)
            ->getJson(route('registrar.students.search', [
                'year' => '2',
                'section' => 'S3B1',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.student_number', 'ENG12345678');
    }

    public function test_export_search_matches_full_name_including_middle_name_and_suffix(): void
    {
        $this->createStudents();

        Student::create([
            'student_number' => 'MAR55555555',
            'first_name' => 'Pedro',
            'middle_name' => 'Reyes',
            'last_name' => 'Bautista',
            'suffix' => 'Jr.',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', ['search' => 'Pedro Reyes Bautista Jr.']))
            ->streamedContent();

        $this->assertStringContainsString('MAR55555555', $content);
        $this->assertStringNotContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
    }

    public function test_export_honors_selected_student_number(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', ['student_number' => 'MAR87654321']))
            ->streamedContent();

        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
    }

    public function test_export_honors_section_filter(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', ['section' => 'S1A1']))
            ->streamedContent();

        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringNotContainsString('ENG12345678', $content);
    }

    public function test_export_honors_year_section_and_name_filters(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', [
                'search' => 'Maria',
                'year' => 2,
                'section' => 'S3B1',
            ]))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $content);
        $this->assertStringNotContainsString('MAR87654321', $content);
    }

    public function test_export_does_not_filter_by_semester(): void
    {
        $this->createStudents();

        $content = $this->actingAs($this->registrar())
            ->get(route('registrar.students.export', ['semester' => '2nd Semester']))
            ->streamedContent();

        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringContainsString('ENG12345678', $content);
    }

    public function test_security_cannot_export_student_records(): void
    {
        $guard = User::create([
            'username' => 'guard-export',
            'email' => 'guard-export@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($guard)
            ->get(route('registrar.students.export'))
            ->assertRedirect(route('guard.dashboard'));
    }

    public function test_security_cannot_export_reports(): void
    {
        $guard = User::create([
            'username' => 'guard-report-export',
            'email' => 'guard-report-export@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);

        $this->actingAs($guard)
            ->get(route('registrar.reports.export'))
            ->assertRedirect(route('guard.dashboard'));
    }
}
