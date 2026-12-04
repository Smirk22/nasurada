<?php

namespace Tests\Feature;

use App\Models\EntryLog;
use App\Models\Student;
use App\Services\UniSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceRfidScanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'student_number' => 'DEV-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'year_level' => 1,
            'section' => 'S1A',
            'rfid_tag' => 'DEVICE1',
            'phone_number' => '09171234567',
            'status' => 'Enrolled',
            'enrollment_confirmed' => true,
            'school_year' => Student::currentSchoolYear(),
        ], $overrides));
    }

    public function test_gsm_channel_returns_the_sms_payload_without_calling_unisms(): void
    {
        $student = $this->student();

        $uniSms = new RecordingUniSmsService;
        $this->app->instance(UniSmsService::class, $uniSms);

        $response = $this->postJson('/api/rfid-scan', [
            'uid' => ' device1 ',
            'sms_channel' => 'gsm',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('action', 'time_in')
            ->assertJsonPath('beep', false)
            ->assertJsonPath('sms.phone', '+639171234567')
            ->assertJsonPath('sms.to', '+639171234567')
            ->assertJsonPath('sms.student_id', $student->id);

        $this->assertStringContainsString('Ana', $response->json('sms.message'));
        $this->assertSame(0, $uniSms->apiEntrySends);
        $this->assertDatabaseCount('sent_messages', 0);
    }

    public function test_unknown_card_tells_the_device_to_beep(): void
    {
        $this->postJson('/api/rfid-scan', ['uid' => 'NO-SUCH-TAG', 'sms_channel' => 'gsm'])
            ->assertNotFound()
            ->assertJsonPath('reason', 'unknown_card')
            ->assertJsonPath('beep', true);
    }

    public function test_denied_student_tells_the_device_to_beep(): void
    {
        $this->student(['status' => 'Unenrolled']);

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertForbidden()
            ->assertJsonPath('reason', 'enrollment_not_confirmed')
            ->assertJsonPath('beep', true);
    }

    public function test_time_out_scan_returns_an_exit_sms_payload(): void
    {
        $student = $this->student();

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertOk()
            ->assertJsonPath('action', 'time_in');

        $response = $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertOk()
            ->assertJsonPath('action', 'time_out')
            ->assertJsonPath('beep', false)
            ->assertJsonPath('sms.phone', '+639171234567')
            ->assertJsonPath('sms.to', '+639171234567')
            ->assertJsonPath('sms.student_id', $student->id);

        $this->assertStringContainsString('Exit recorded', $response->json('sms.message'));
    }

    public function test_valid_card_is_limited_to_one_time_in_and_one_time_out_per_day(): void
    {
        $student = $this->student();

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertOk()
            ->assertJsonPath('action', 'time_in');

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertOk()
            ->assertJsonPath('action', 'time_out');

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'gsm'])
            ->assertStatus(429)
            ->assertJsonPath('reason', 'daily_limit_reached')
            ->assertJsonPath('beep', true);

        $granted = EntryLog::where('student_id', $student->id)
            ->where('date', today()->toDateString())
            ->where('status', 'granted')
            ->get();

        $this->assertCount(1, $granted);
        $this->assertNotNull($granted->first()->time_in);
        $this->assertNotNull($granted->first()->time_out);

        // The repeat tap is shown on the kiosk/live feed only; it must not be
        // written to the entry logs.
        $this->assertSame(1, EntryLog::where('student_id', $student->id)
            ->where('date', today()->toDateString())
            ->count());

        $this->assertDatabaseMissing('entry_logs', [
            'student_id' => $student->id,
            'status' => 'denied',
            'reason' => 'daily_limit_reached',
        ]);

        $this->assertCount(1, EntryLog::ephemeralScans());
    }

    public function test_default_channel_still_uses_the_unisms_api(): void
    {
        $this->student();

        $uniSms = new RecordingUniSmsService;
        $this->app->instance(UniSmsService::class, $uniSms);

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1'])
            ->assertOk()
            ->assertJsonPath('beep', false)
            ->assertJsonMissingPath('sms');

        $this->assertSame(1, $uniSms->apiEntrySends);
        $this->assertSame(0, $uniSms->apiExitSends);
    }

    public function test_api_channel_sends_an_exit_sms_on_time_out(): void
    {
        $this->student();

        $uniSms = new RecordingUniSmsService;
        $this->app->instance(UniSmsService::class, $uniSms);

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1'])
            ->assertOk()
            ->assertJsonPath('action', 'time_in');

        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1'])
            ->assertOk()
            ->assertJsonPath('action', 'time_out');

        $this->assertSame(1, $uniSms->apiEntrySends);
        $this->assertSame(1, $uniSms->apiExitSends);
    }

    public function test_a_retried_scan_id_replays_the_first_decision(): void
    {
        $this->student();

        $payload = [
            'uid' => 'DEVICE1',
            'sms_channel' => 'gsm',
            'scan_id' => 'retry-123',
        ];

        $first = $this->postJson('/api/rfid-scan', $payload);
        $second = $this->postJson('/api/rfid-scan', $payload);

        $first->assertOk()->assertJsonPath('action', 'time_in');
        $second->assertOk()
            ->assertJsonPath('action', 'time_in')
            ->assertJsonPath('beep', false);

        $this->assertDatabaseCount('entry_logs', 1);
    }

    public function test_invalid_sms_channel_is_rejected(): void
    {
        $this->postJson('/api/rfid-scan', ['uid' => 'DEVICE1', 'sms_channel' => 'carrier-pigeon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sms_channel');
    }
}

class RecordingUniSmsService extends UniSmsService
{
    public int $apiEntrySends = 0;

    public int $apiExitSends = 0;

    public function sendEntryNotification(Student $student): bool
    {
        $this->apiEntrySends++;

        return true;
    }

    public function sendExitNotification(Student $student): bool
    {
        $this->apiExitSends++;

        return true;
    }
}
