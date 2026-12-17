<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class AdminEntryLogsExportTest extends TestCase
{
    use DatabaseMigrations;

    private function admin(): User
    {
        return User::create([
            'username' => 'admin-export',
            'email' => 'admin-export@example.com',
            'password' => bcrypt('password'),
            'role' => 'Admin',
        ]);
    }

    private function security(): User
    {
        return User::create([
            'username' => 'guard-export',
            'email' => 'guard-export@example.com',
            'password' => bcrypt('password'),
            'role' => 'Security',
        ]);
    }

    private function createLogs(): void
    {
        $juan = Student::create([
            'student_number' => 'MAR87654321',
            'first_name' => 'Juan',
            'last_name' => 'Cruz',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        $maria = Student::create([
            'student_number' => 'ENG12345678',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'course' => 'BSIT',
            'year_level' => 2,
            'semester' => '2nd Semester',
            'section' => 'S3B1',
            'status' => 'Enrolled',
        ]);

        $visitor = Visitor::create([
            'visitor_name' => 'Pedro Pan',
            'id_type' => 'Student ID',
            'id_number' => 'PED999',
            'visiting_department' => 'Registrar',
            'rfid_tag' => 'VISITOR-999',
        ]);

        EntryLog::create([
            'student_id' => $juan->id,
            'date' => '2026-11-20',
            'time_in' => '08:00:00',
            'time_out' => '17:00:00',
            'status' => 'granted',
        ]);

        EntryLog::create([
            'student_id' => $maria->id,
            'date' => '2026-11-21',
            'time_in' => '09:30:00',
            'status' => 'denied',
            'reason' => 'Lost RFID',
        ]);

        EntryLog::create([
            'card_uid' => $visitor->rfid_tag,
            'pass_type' => EntryLog::PASS_VISITOR,
            'date' => '2026-11-22',
            'time_in' => '10:15:00',
            'status' => 'granted',
        ]);
    }

    public function test_exports_tab_exposes_the_export_form(): void
    {
        $this->actingAs($this->admin())
            ->get(route('adashboard'))
            ->assertOk()
            ->assertSee('id="admin-tab-reports"', false)
            ->assertSee(route('admin.reports.entry-logs.export'), false)
            ->assertSee('id="entry_logs_search"', false)
            ->assertSee('name="search"', false)
            ->assertSee('name="student_number"', false)
            ->assertSee('name="visitor_id"', false)
            ->assertSee('name="temporary_pass_key"', false)
            ->assertSee('name="year"', false)
            ->assertSee('name="section"', false)
            ->assertSee('value="All Years"', false)
            ->assertSee('value="S1A1"', false)
            ->assertSee('value="S7C4"', false)
            ->assertSee('const ENTRY_LOGS_SEARCH_URL =', false)
            ->assertDontSee('id="entry_logs_name"', false)
            ->assertDontSee('id="entry_logs_semester"', false)
            ->assertDontSee('id="entry_logs_type"', false)
            ->assertDontSee('id="entry_logs_from"', false)
            ->assertDontSee('id="entry_logs_to"', false)
            ->assertSee('Export Entry Logs (Excel)')
            ->assertSee(route('admin.reports.summary.export'), false)
            ->assertSee('Export Reports (Excel)');
    }

    public function test_admin_can_download_entry_logs_as_excel(): void
    {
        $this->createLogs();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.reports.entry-logs.export'));

        $response->assertOk();

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('entry_logs_', $disposition);
        $this->assertStringContainsString('.xls', $disposition);
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('<table border="1"><thead><tr>', $content);
        $this->assertStringContainsString(
            '<th>Student No</th><th>Name</th><th>Year</th><th>Section</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Date</th><th>Reason for access denied</th>',
            $content
        );
        $this->assertStringContainsString(
            '<tr><td style="mso-number-format:\@">MAR87654321</td><td>Juan Cruz</td><td>1</td><td>S1A1</td><td>8:00:00 AM</td><td>5:00:00 PM</td><td>granted</td><td>2026-11-20</td><td>N/A</td></tr>',
            $content
        );
        $this->assertStringContainsString(
            '<tr><td style="mso-number-format:\@">ENG12345678</td><td>Maria Santos</td><td>2</td><td>S3B1</td><td>9:30:00 AM</td><td></td><td>denied</td><td>2026-11-21</td><td>Lost RFID</td></tr>',
            $content
        );
        $this->assertStringContainsString(
            '<tr><td style="mso-number-format:\@"></td><td>Pedro Pan</td><td></td><td></td><td>10:15:00 AM</td><td></td><td>granted</td><td>2026-11-22</td><td>N/A</td></tr>',
            $content
        );
        $this->assertStringContainsString('</tbody></table>', $content);
    }

    public function test_export_accepts_all_years_and_all_sections_placeholders(): void
    {
        $this->createLogs();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.reports.entry-logs.export', [
                'search' => '',
                'student_number' => '',
                'year' => 'All Years',
                'section' => 'All Sections',
            ]));

        $response->assertOk()->assertSessionHasNoErrors();

        $content = $response->streamedContent();
        $this->assertStringContainsString('MAR87654321', $content);
        $this->assertStringContainsString('ENG12345678', $content);
        $this->assertStringContainsString('Pedro Pan', $content);
    }

    public function test_export_honors_search_student_number_year_and_section_filters(): void
    {
        $this->createLogs();
        $admin = $this->admin();

        $searchContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['search' => 'Maria']))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $searchContent);
        $this->assertStringNotContainsString('MAR87654321', $searchContent);
        $this->assertStringNotContainsString('Pedro Pan', $searchContent);

        $fullNameContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['search' => 'Maria Santos']))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $fullNameContent);
        $this->assertStringNotContainsString('MAR87654321', $fullNameContent);
        $this->assertStringNotContainsString('Pedro Pan', $fullNameContent);

        $studentNumberContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', [
                'search' => 'Maria',
                'student_number' => 'ENG12345678',
            ]))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $studentNumberContent);
        $this->assertStringNotContainsString('MAR87654321', $studentNumberContent);
        $this->assertStringNotContainsString('Pedro Pan', $studentNumberContent);

        $yearContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['year' => 2]))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $yearContent);
        $this->assertStringNotContainsString('MAR87654321', $yearContent);
        $this->assertStringNotContainsString('Pedro Pan', $yearContent);

        $sectionContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['section' => 'S3B1']))
            ->streamedContent();

        $this->assertStringContainsString('ENG12345678', $sectionContent);
        $this->assertStringNotContainsString('MAR87654321', $sectionContent);
        $this->assertStringNotContainsString('Pedro Pan', $sectionContent);
    }

    public function test_export_search_for_a_temp_pass_holder_ignores_students_who_shared_a_recycled_tag(): void
    {
        $admin = $this->admin();

        $carlos = Student::create([
            'student_number' => 'CAR12345678',
            'first_name' => 'Carlos Andrei',
            'last_name' => 'Reyes',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
        ]);

        $andrew = Student::create([
            'student_number' => 'AND12345678',
            'first_name' => 'Andrew',
            'last_name' => 'Mapa',
            'course' => 'BSIT',
            'year_level' => 2,
            'semester' => '1st Semester',
            'section' => 'S3B1',
            'status' => 'Enrolled',
        ]);

        // Both temporary passes used the same spare RFID tag at different times.
        StudentTemporaryPass::create([
            'student_id' => $carlos->id,
            'student_name' => 'Carlos Andrei Reyes',
            'id_type' => 'student_id',
            'id_number' => 'CAR12345678',
            'visiting_department' => 'registrar',
            'reason' => 'loss_of_id',
            'registered_at' => now()->subHour(),
            'rfid_tag' => 'RECYCLED-TAG',
            'removed_at' => now()->subMinutes(30),
        ]);

        StudentTemporaryPass::create([
            'student_id' => $andrew->id,
            'student_name' => 'Andrew Mapa',
            'id_type' => 'student_id',
            'id_number' => 'AND12345678',
            'visiting_department' => 'registrar',
            'reason' => 'loss_of_rfid',
            'registered_at' => now(),
            'rfid_tag' => 'RECYCLED-TAG',
            'removed_at' => null,
        ]);

        EntryLog::create([
            'card_uid' => 'RECYCLED-TAG',
            'pass_type' => EntryLog::PASS_STUDENT_TEMPORARY,
            'pass_holder_name' => 'Carlos Andrei Reyes',
            'pass_holder_key' => 'student:'.$carlos->id,
            'date' => '2026-12-13',
            'time_in' => '08:00:00',
            'time_out' => '08:05:00',
            'status' => 'granted',
        ]);

        EntryLog::create([
            'card_uid' => 'RECYCLED-TAG',
            'pass_type' => EntryLog::PASS_STUDENT_TEMPORARY,
            'pass_holder_name' => 'Andrew Mapa',
            'pass_holder_key' => 'student:'.$andrew->id,
            'date' => '2026-12-13',
            'time_in' => '09:00:00',
            'time_out' => '09:05:00',
            'status' => 'granted',
        ]);

        $content = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['search' => 'Carlos Andrei Reyes']))
            ->streamedContent();

        $this->assertStringContainsString('Carlos Andrei Reyes', $content);
        $this->assertStringNotContainsString('Andrew Mapa', $content);

        $yearContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['year' => 2]))
            ->streamedContent();

        $this->assertStringContainsString('Andrew Mapa', $yearContent);
        $this->assertStringNotContainsString('Carlos Andrei Reyes', $yearContent);
    }

    public function test_entry_log_picker_groups_students_visitors_temp_passes_and_includes_archived_students(): void
    {
        $this->createLogs();
        $admin = $this->admin();

        $archivedStudent = Student::create([
            'student_number' => 'MAR99999999',
            'first_name' => 'Archived',
            'last_name' => 'Student',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Unenrolled',
            'archived_at' => now(),
        ]);

        EntryLog::create([
            'student_id' => $archivedStudent->id,
            'date' => '2026-11-24',
            'time_in' => '08:30:00',
            'status' => 'granted',
        ]);

        $pass = StudentTemporaryPass::create([
            'student_name' => 'Temp Holder',
            'id_type' => 'school_id',
            'id_number' => 'TEMP-001',
            'visiting_department' => 'Registrar',
            'reason' => 'lost_rfid',
            'rfid_tag' => 'TEMP-RFID-1',
            'registered_at' => now(),
        ]);

        $holderKey = $pass->holderKey();

        EntryLog::create([
            'card_uid' => 'TEMP-RFID-1',
            'pass_type' => EntryLog::PASS_STUDENT_TEMPORARY,
            'pass_holder_name' => 'Temp Holder',
            'pass_holder_key' => $holderKey,
            'date' => '2026-11-23',
            'time_in' => '11:00:00',
            'status' => 'granted',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.reports.entry-logs.search', ['q' => 'Archived']))
            ->assertOk()
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.type', 'student')
            ->assertJsonPath('students.0.student_number', 'MAR99999999')
            ->assertJsonPath('students.0.name', 'Archived Student')
            ->assertJsonPath('students.0.details', 'MAR99999999 · BSIT · Year 1 · S1A1 · Archived')
            ->assertJsonCount(0, 'visitors')
            ->assertJsonCount(0, 'temporary_passes');

        $visitor = Visitor::where('visitor_name', 'Pedro Pan')->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('admin.reports.entry-logs.search', ['q' => 'Pedro']))
            ->assertOk()
            ->assertJsonCount(0, 'students')
            ->assertJsonCount(1, 'visitors')
            ->assertJsonPath('visitors.0.type', 'visitor')
            ->assertJsonPath('visitors.0.visitor_id', $visitor->id)
            ->assertJsonPath('visitors.0.name', 'Pedro Pan')
            ->assertJsonCount(0, 'temporary_passes');

        $this->actingAs($admin)
            ->getJson(route('admin.reports.entry-logs.search', ['q' => 'Temp']))
            ->assertOk()
            ->assertJsonCount(0, 'students')
            ->assertJsonCount(0, 'visitors')
            ->assertJsonCount(1, 'temporary_passes')
            ->assertJsonPath('temporary_passes.0.type', 'temporary_pass')
            ->assertJsonPath('temporary_passes.0.temporary_pass_key', $holderKey)
            ->assertJsonPath('temporary_passes.0.name', 'Temp Holder');

        $archivedContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['student_number' => 'MAR99999999']))
            ->streamedContent();

        $this->assertStringContainsString('MAR99999999', $archivedContent);
        $this->assertStringNotContainsString('ENG12345678', $archivedContent);

        $visitorContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['visitor_id' => $visitor->id]))
            ->streamedContent();

        $this->assertStringContainsString('Pedro Pan', $visitorContent);
        $this->assertStringNotContainsString('MAR87654321', $visitorContent);
        $this->assertStringNotContainsString('ENG12345678', $visitorContent);

        $tempPassContent = $this->actingAs($admin)
            ->get(route('admin.reports.entry-logs.export', ['temporary_pass_key' => $holderKey]))
            ->streamedContent();

        $this->assertStringContainsString('Temp Holder', $tempPassContent);
        $this->assertStringNotContainsString('MAR87654321', $tempPassContent);
        $this->assertStringNotContainsString('Pedro Pan', $tempPassContent);
    }

    public function test_export_is_recorded_in_the_activity_monitor(): void
    {
        $this->createLogs();

        $this->actingAs($this->admin())
            ->get(route('admin.reports.entry-logs.export'))
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'admin-export',
            'role' => 'Admin',
            'action' => 'Exported Entry Logs',
        ]);
    }

    public function test_admin_can_download_summary_report_as_excel(): void
    {
        $this->createLogs();

        $response = $this->actingAs($this->admin())
            ->get(route('admin.reports.summary.export'));

        $response->assertOk();

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('summary_report_', $disposition);
        $this->assertStringContainsString('.xls', $disposition);
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('<table border="1"><tbody>', $content);
        $this->assertStringContainsString('IETI SEVS - SUMMARY REPORT', $content);
        $this->assertStringContainsString('font-weight:bold;background-color:#e9f5ee;', $content);
        $this->assertStringContainsString('<td>Generated At</td>', $content);
        $this->assertMatchesRegularExpression('/<td>Generated At<\/td><td>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}<\/td>/', $content);
        $this->assertStringContainsString('<tr><td colspan="3" style="font-weight:bold;background-color:#e9f5ee;">Account Summary</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Account Type</td><td>Count</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Total Users</td><td>1</td></tr>', $content);
        $this->assertStringContainsString('<tr><td colspan="3" style="font-weight:bold;background-color:#e9f5ee;">Student RFID Registration</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Metric</td><td>Students</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Total Students</td><td>2</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>With Registered RFID</td><td>0</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Without Registered RFID</td><td>2</td></tr>', $content);
        $this->assertStringContainsString('<tr><td colspan="3" style="font-weight:bold;background-color:#e9f5ee;">Scan Summary (All Time)</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Valid Scans (Granted)</td><td>2</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Invalid Scans (Denied, Unknown or Expired)</td><td>1</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Date</td><td>Granted Scans</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Status</td><td>Scans</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Granted</td><td>0</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Denied</td><td>0</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Total Scans</td><td>0</td></tr>', $content);
        $this->assertStringContainsString('<tr><td>Invalid Scans (Denied, Unknown or Expired)</td><td>0</td></tr>', $content);
    }

    public function test_summary_report_is_recorded_in_the_activity_monitor(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.reports.summary.export'))
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'admin-export',
            'role' => 'Admin',
            'action' => 'Exported Summary Report',
        ]);
    }

    public function test_export_rejects_invalid_year(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.reports.entry-logs.export', ['year' => 5]))
            ->assertRedirect()
            ->assertSessionHasErrors('year');
    }

    public function test_security_cannot_export_entry_logs(): void
    {
        $this->actingAs($this->security())
            ->get(route('admin.reports.entry-logs.export'))
            ->assertRedirect(route('guard.dashboard'));
    }

    public function test_security_cannot_export_summary_reports(): void
    {
        $this->actingAs($this->security())
            ->get(route('admin.reports.summary.export'))
            ->assertRedirect(route('guard.dashboard'));
    }
}
