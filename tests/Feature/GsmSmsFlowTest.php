<?php

namespace Tests\Feature;

use App\Models\GsmStatus;
use App\Models\SentMessage;
use App\Models\Setting;
use App\Models\SimLoad;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsmSmsFlowTest extends TestCase
{
    use RefreshDatabase;

    private function student(): Student
    {
        return Student::create([
            'student_number' => 'GSM-0001',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'course' => 'BSIT',
            'year_level' => 1,
            'semester' => '1st Semester',
            'section' => 'S1A1',
            'status' => 'Enrolled',
            'phone_number' => '09171234567',
        ]);
    }

    public function test_sms_status_callback_marks_messages_sent_or_failed_and_updates_gsm_status(): void
    {
        $student = $this->student();

        $first = SentMessage::create([
            'student_id' => $student->id,
            'recipient' => '+639171234567',
            'message' => 'Entry message',
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_QUEUED,
            'event' => SentMessage::EVENT_ENTRY,
            'sent_at' => now(),
            'dispatched_at' => now(),
        ]);

        $this->postJson('/api/gsm/sms-status', [
            'log_id' => $first->id,
            'status' => 'sent',
        ])->assertOk()->assertJsonPath('sms_status', 'sent');

        $first->refresh();
        $this->assertSame(SentMessage::STATUS_SENT, $first->status);
        $this->assertNull($first->error);

        $gsm = GsmStatus::where('device', GsmStatus::DEVICE)->sole();
        $this->assertSame('sent', $gsm->last_sms_status);
        $this->assertNotNull($gsm->last_sms_at);

        $second = SentMessage::create([
            'student_id' => $student->id,
            'recipient' => '+639171234567',
            'message' => 'Exit message',
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_QUEUED,
            'event' => SentMessage::EVENT_EXIT,
            'sent_at' => now(),
            'dispatched_at' => now(),
        ]);

        $this->postJson('/api/gsm/sms-status', [
            'log_id' => $second->id,
            'status' => 'failed',
            'error' => 'No SIM load',
        ])->assertOk()->assertJsonPath('sms_status', 'failed');

        $second->refresh();
        $this->assertSame(SentMessage::STATUS_FAILED, $second->status);
        $this->assertSame('No SIM load', $second->error);

        $gsm->refresh();
        $this->assertSame('failed', $gsm->last_sms_status);
        $this->assertSame('No SIM load', $gsm->last_sms_error);
    }

    public function test_gsm_status_endpoint_updates_health_and_reports_low_balance(): void
    {
        $this->postJson('/api/gsm/status', [
            'modem_ready' => true,
            'sim_status' => 'READY',
            'signal' => 22,
            'carrier' => 'Globe',
            'balance' => 15.5,
        ])
            ->assertOk()
            ->assertJsonPath('low_balance', true)
            ->assertJsonPath('balance', 15.5);

        $gsm = GsmStatus::where('device', GsmStatus::DEVICE)->sole();
        $this->assertTrue($gsm->modem_ready);
        $this->assertSame('READY', $gsm->sim_status);
        $this->assertSame(22, $gsm->signal);
        $this->assertSame('Globe', $gsm->carrier);
        $this->assertSame('15.50', number_format((float) $gsm->balance, 2, '.', ''));
        $this->assertNotNull($gsm->balance_checked_at);
        $this->assertNotNull($gsm->last_seen_at);

        // A higher balance clears the warning; omitted fields stay untouched.
        $this->postJson('/api/gsm/status', ['balance' => 120])
            ->assertOk()
            ->assertJsonPath('low_balance', false);

        $gsm->refresh();
        $this->assertSame('120.00', number_format((float) $gsm->balance, 2, '.', ''));
        $this->assertSame(22, $gsm->signal);
        $this->assertSame('READY', $gsm->sim_status);
        $this->assertSame('Globe', $gsm->carrier);

        $this->postJson('/api/gsm/status', ['modem_ready' => false])
            ->assertOk();

        $gsm->refresh();
        $this->assertFalse($gsm->modem_ready);
        $this->assertSame('120.00', number_format((float) $gsm->balance, 2, '.', ''));
    }

    public function test_gsm_modem_can_auto_record_a_sim_load_idempotently(): void
    {
        $response = $this->postJson('/api/gsm/load', [
            'amount' => 100,
            'carrier' => 'Globe',
            'description' => 'Regular load',
            'expires_at' => '2027-01-10',
            'source' => 'sms',
            'reference' => 'sms-12345',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $load = SimLoad::sole();
        $this->assertSame($load->id, $response->json('id'));
        $this->assertSame('Globe', $load->carrier);
        $this->assertSame('100.00', number_format((float) $load->amount, 2, '.', ''));
        $this->assertSame('Regular load', $load->description);
        $this->assertSame('2027-01-10', $load->expires_at->toDateString());
        $this->assertSame('GSM Modem', $load->recorded_by);
        $this->assertSame('sms', $load->source);
        $this->assertSame('sms-12345', $load->source_ref);
        $this->assertNotNull($load->loaded_at);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'Recorded SIM Load',
        ]);

        // The same carrier SMS read twice must not create a duplicate.
        $this->postJson('/api/gsm/load', [
            'amount' => 100,
            'carrier' => 'Globe',
            'reference' => 'sms-12345',
        ])
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('id', $load->id);

        $this->assertSame(1, SimLoad::count());
    }

    public function test_gsm_load_report_requires_valid_amount_and_carrier(): void
    {
        $this->postJson('/api/gsm/load', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'carrier']);

        $this->postJson('/api/gsm/load', [
            'amount' => 0,
            'carrier' => 'Unknown',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'carrier']);

        $this->assertSame(0, SimLoad::count());
    }

    public function test_outbox_returns_queued_undispatched_messages_once(): void
    {
        $student = $this->student();

        $queued = SentMessage::create([
            'student_id' => $student->id,
            'recipient' => '+639171234567',
            'message' => 'Resent message',
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_QUEUED,
            'event' => SentMessage::EVENT_ENTRY,
            'sent_at' => now(),
            'dispatched_at' => null,
        ]);

        // Already handed to the modem on a scan response: must not be resent.
        SentMessage::create([
            'student_id' => $student->id,
            'recipient' => '+639171234567',
            'message' => 'Scan response message',
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_QUEUED,
            'event' => SentMessage::EVENT_ENTRY,
            'sent_at' => now(),
            'dispatched_at' => now(),
        ]);

        $this->getJson('/api/gsm/outbox')
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.log_id', $queued->id)
            ->assertJsonPath('messages.0.to', '+639171234567')
            ->assertJsonPath('messages.0.message', 'Resent message');

        $this->assertNotNull($queued->fresh()->dispatched_at);

        $this->getJson('/api/gsm/outbox')
            ->assertOk()
            ->assertJsonCount(0, 'messages');
    }
}
