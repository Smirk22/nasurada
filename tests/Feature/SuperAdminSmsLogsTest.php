<?php

namespace Tests\Feature;

use App\Models\GsmStatus;
use App\Models\SentMessage;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminSmsLogsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'username' => 'super-sms',
            'email' => 'super-sms@example.com',
            'password' => bcrypt('password'),
            'role' => 'SuperAdmin',
        ]);
    }

    private function student(string $number = 'SMS-0001', string $first = 'Ana', string $last = 'Reyes'): Student
    {
        return Student::create([
            'student_number' => $number,
            'first_name' => $first,
            'last_name' => $last,
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
            'phone_number' => '09171234567',
        ]);
    }

    private function log(Student $student, array $overrides = []): SentMessage
    {
        return SentMessage::create(array_merge([
            'student_id' => $student->id,
            'recipient' => '+639171234567',
            'message' => 'Hi Ana, entry message',
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_SENT,
            'event' => SentMessage::EVENT_ENTRY,
            'sent_at' => now(),
            'dispatched_at' => now(),
        ], $overrides));
    }

    public function test_dashboard_shows_sms_logs_tab_with_records_and_filters(): void
    {
        $superAdmin = $this->superAdmin();
        $ana = $this->student();
        $bob = $this->student('SMS-0002', 'Bob', 'Cruz');

        $this->log($ana, ['message' => 'Ana entry sent message', 'status' => SentMessage::STATUS_SENT]);
        $this->log($ana, ['message' => 'Ana exit failed message', 'status' => SentMessage::STATUS_FAILED, 'event' => SentMessage::EVENT_EXIT, 'error' => 'No load']);
        $this->log($bob, ['message' => 'Bob api message', 'channel' => SentMessage::CHANNEL_API, 'status' => SentMessage::STATUS_QUEUED, 'recipient' => '+639991112222']);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('data-sa-tab="sms-logs"', false)
            ->assertSee('SMS Logs')
            ->assertSee('Ana entry sent message')
            ->assertSee('Ana exit failed message')
            ->assertSee('No load')
            ->assertSee('Bob api message');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard', ['sms_status' => 'failed']))
            ->assertOk()
            ->assertSee('Ana exit failed message')
            ->assertDontSee('Ana entry sent message')
            ->assertDontSee('Bob api message');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard', ['sms_q' => 'Bob']))
            ->assertOk()
            ->assertSee('Bob api message')
            ->assertDontSee('Ana exit failed message');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard', ['sms_channel' => 'api']))
            ->assertOk()
            ->assertSee('Bob api message')
            ->assertDontSee('Ana entry sent message');
    }

    public function test_super_admin_can_resend_an_sms_which_queues_it_for_the_outbox(): void
    {
        $superAdmin = $this->superAdmin();
        $student = $this->student();
        $original = $this->log($student, ['status' => SentMessage::STATUS_FAILED, 'message' => 'Please resend me']);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.sms-logs.resend', $original))
            ->assertRedirect(route('superadmin.dashboard').'#sms-logs');

        $copy = SentMessage::where('id', '!=', $original->id)->sole();
        $this->assertSame(SentMessage::CHANNEL_GSM, $copy->channel);
        $this->assertSame(SentMessage::STATUS_QUEUED, $copy->status);
        $this->assertNull($copy->dispatched_at);
        $this->assertNull($copy->error);
        $this->assertSame($student->id, $copy->student_id);
        $this->assertSame($original->recipient, $copy->recipient);
        $this->assertSame('Please resend me', $copy->message);

        $this->assertDatabaseHas('activity_logs', [
            'user_name' => 'super-sms',
            'action' => 'Resent SMS',
        ]);

        $this->getJson('/api/gsm/outbox')
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.log_id', $copy->id)
            ->assertJsonPath('messages.0.message', 'Please resend me');
    }

    public function test_sms_logs_export_is_excel_and_respects_filters(): void
    {
        $superAdmin = $this->superAdmin();
        $ana = $this->student();
        $bob = $this->student('SMS-0002', 'Bob', 'Cruz');

        $this->log($ana, ['message' => 'Ana sent message']);
        $this->log($bob, ['message' => 'Bob failed message', 'status' => SentMessage::STATUS_FAILED, 'error' => 'Modem timeout']);

        $response = $this->actingAs($superAdmin)
            ->get(route('superadmin.sms-logs.export', ['sms_status' => 'failed']));

        $response->assertOk();

        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('sms_logs_', $disposition);
        $this->assertStringContainsString('.xls', $disposition);
        $this->assertStringContainsString('application/vnd.ms-excel', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('<table border="1"><thead><tr>', $content);
        $this->assertStringContainsString('<th>Date &amp; Time</th>', $content);
        $this->assertStringContainsString('Bob failed message', $content);
        $this->assertStringContainsString('Modem timeout', $content);
        $this->assertStringNotContainsString('Ana sent message', $content);
    }

    public function test_gsm_module_health_card_is_removed_from_the_dashboard(): void
    {
        $superAdmin = $this->superAdmin();

        GsmStatus::create([
            'device' => GsmStatus::DEVICE,
            'modem_ready' => true,
            'sim_status' => 'READY',
            'signal' => 22,
            'carrier' => 'Globe',
            'balance' => 10,
            'balance_checked_at' => now(),
            'last_sms_at' => now(),
            'last_sms_status' => 'sent',
            'last_seen_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk()
            ->assertSee('SIM Card Load History')
            ->assertDontSee('GSM Module Health')
            ->assertDontSee('Low Balance Warning at')
            ->assertDontSee('Low balance — reload GSM SIM soon');

        // The low-balance threshold endpoint still accepts updates for the API.
        $this->actingAs($superAdmin)
            ->post(route('superadmin.gsm.threshold'), ['low_balance_threshold' => '5'])
            ->assertRedirect(route('superadmin.dashboard').'#loads')
            ->assertSessionHasNoErrors();

        $this->assertSame('5', (string) Setting::value('gsm_low_balance_threshold'));
    }
}
