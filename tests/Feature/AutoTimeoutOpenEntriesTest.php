<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\SentMessage;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AutoTimeoutOpenEntriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'student_number' => 'AUT-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
            'phone_number' => '09171234567',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function openLog(Student $student, array $overrides = []): EntryLog
    {
        return EntryLog::create(array_merge([
            'student_id' => $student->id,
            'date' => '2026-12-17',
            'time_in' => '08:00:00',
            'time_out' => null,
            'status' => 'granted',
        ], $overrides));
    }

    public function test_auto_timeout_queues_parent_sms_and_outbox_message(): void
    {
        try {
            Carbon::setTestNow('2026-12-17 22:00:00');

            $student = $this->student();
            $log = $this->openLog($student);

            $this->artisan('entry-logs:auto-timeout', [
                '--date' => '2026-12-17',
                '--time' => '22:00:00',
            ])->assertSuccessful();

            $this->assertSame('22:00:00', $log->fresh()->time_out);

            $sms = SentMessage::sole();
            $this->assertSame($student->id, $sms->student_id);
            $this->assertSame('+639171234567', $sms->recipient);
            $this->assertSame(SentMessage::CHANNEL_GSM, $sms->channel);
            $this->assertSame(SentMessage::STATUS_QUEUED, $sms->status);
            $this->assertSame(SentMessage::EVENT_AUTO_TIMEOUT, $sms->event);
            $this->assertNull($sms->dispatched_at);
            $this->assertSame(
                'Good pm, your child has not timed out so he was automatically timed out at closing hours.',
                $sms->message
            );

            $this->assertDatabaseHas('activity_logs', [
                'action' => 'Auto Timed Out Open Entries',
                'user_name' => 'System',
            ]);

            $this->getJson('/api/gsm/outbox')
                ->assertOk()
                ->assertJsonCount(1, 'messages')
                ->assertJsonPath('messages.0.log_id', $sms->id)
                ->assertJsonPath('messages.0.message', $sms->message);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_auto_timeout_skips_sms_without_phone_and_leaves_closed_logs_alone(): void
    {
        try {
            Carbon::setTestNow('2026-12-17 22:00:00');

            $noPhone = $this->student([
                'student_number' => 'AUT-0002',
                'phone_number' => null,
            ]);
            $noPhoneLog = $this->openLog($noPhone);

            $closed = $this->student([
                'student_number' => 'AUT-0003',
            ]);
            $closedLog = $this->openLog($closed, ['time_out' => '17:00:00']);

            $this->artisan('entry-logs:auto-timeout', [
                '--date' => '2026-12-17',
                '--time' => '22:00:00',
            ])->assertSuccessful();

            $this->assertSame('22:00:00', $noPhoneLog->fresh()->time_out);
            $this->assertSame('17:00:00', $closedLog->fresh()->time_out);
            $this->assertSame(0, SentMessage::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_auto_timeout_uses_good_am_greeting_before_noon(): void
    {
        try {
            Carbon::setTestNow('2026-12-17 09:00:00');

            $student = $this->student();
            $this->openLog($student);

            $this->artisan('entry-logs:auto-timeout', [
                '--date' => '2026-12-17',
                '--time' => '09:00:00',
            ])->assertSuccessful();

            $this->assertSame(
                'Good am, your child has not timed out so he was automatically timed out at closing hours.',
                SentMessage::sole()->message
            );
        } finally {
            Carbon::setTestNow();
        }
    }
}
