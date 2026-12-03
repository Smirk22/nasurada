<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrarTemporaryPassLogsTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): User
    {
        return User::create([
            'username' => 'registrar-temp-pass',
            'email' => 'registrar-temp-pass@example.com',
            'password' => bcrypt('password'),
            'role' => 'Registrar',
        ]);
    }

    public function test_registrar_sees_separate_student_and_visitor_temporary_pass_tables(): void
    {
        StudentTemporaryPass::create([
            'student_name' => 'Student Pass Holder',
            'id_type' => 'registration_card',
            'id_number' => '2026-11111',
            'visiting_department' => 'registrar',
            'reason' => 'loss_of_rfid',
            'rfid_tag' => 'STUDENT-PASS-TAG',
        ]);

        Visitor::create([
            'visitor_name' => 'Visitor Pass Holder',
            'id_type' => 'passport',
            'id_number' => 'P2222222',
            'visiting_department' => 'admin',
            'rfid_tag' => 'VISITOR-PASS-TAG',
        ]);

        EntryLog::create([
            'card_uid' => 'STUDENT-PASS-TAG',
            'pass_type' => EntryLog::PASS_STUDENT_TEMPORARY,
            'date' => today()->toDateString(),
            'time_in' => '08:00:00',
            'time_out' => null,
            'status' => 'granted',
        ]);

        EntryLog::create([
            'card_uid' => 'VISITOR-PASS-TAG',
            'pass_type' => EntryLog::PASS_VISITOR,
            'date' => today()->subDay()->toDateString(),
            'time_in' => '09:00:00',
            'time_out' => '10:00:00',
            'status' => 'granted',
        ]);

        $this->actingAs($this->registrar())
            ->get('/registrar/temporary-pass-logs')
            ->assertOk()
            ->assertSee('Student Temporary Pass Logs')
            ->assertSee('Visitor Temporary Pass Logs')
            ->assertSee('Student Pass Holder')
            ->assertSee('Visitor Pass Holder')
            ->assertViewHas('studentPasses', fn ($passes) => $passes->total() === 1)
            ->assertViewHas('visitorPasses', fn ($passes) => $passes->total() === 1);
    }

    public function test_temporary_pass_logs_can_be_filtered_by_name_and_date(): void
    {
        StudentTemporaryPass::create([
            'student_name' => 'Filtered Student',
            'id_type' => 'registration_card',
            'id_number' => '2026-33333',
            'visiting_department' => 'registrar',
            'reason' => 'enrolling',
            'rfid_tag' => 'FILTER-STUDENT',
        ]);

        Visitor::create([
            'visitor_name' => 'Filtered Visitor',
            'id_type' => 'passport',
            'id_number' => 'P4444444',
            'visiting_department' => 'faculty',
            'rfid_tag' => 'FILTER-VISITOR',
        ]);

        EntryLog::create([
            'card_uid' => 'FILTER-STUDENT',
            'pass_type' => EntryLog::PASS_STUDENT_TEMPORARY,
            'date' => today()->toDateString(),
            'time_in' => '08:30:00',
            'status' => 'granted',
        ]);

        EntryLog::create([
            'card_uid' => 'FILTER-VISITOR',
            'pass_type' => EntryLog::PASS_VISITOR,
            'date' => today()->subDay()->toDateString(),
            'time_in' => '09:30:00',
            'status' => 'granted',
        ]);

        $registrar = $this->registrar();

        $this->actingAs($registrar)
            ->get('/registrar/temporary-pass-logs?q=Filtered Visitor')
            ->assertOk()
            ->assertSee('Filtered Visitor')
            ->assertDontSee('Filtered Student');

        $this->actingAs($registrar)
            ->get('/registrar/temporary-pass-logs?date='.today()->toDateString())
            ->assertOk()
            ->assertSee('Filtered Student')
            ->assertDontSee('Filtered Visitor');
    }
}
