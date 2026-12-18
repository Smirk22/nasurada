<?php

namespace App\Services;

use App\Models\SentMessage;
use App\Models\Student;
use Illuminate\Support\Facades\Log;
use Throwable;

class GsmSmsService
{
    /**
     * Queue an "entered premises" text for the GSM modem and return the SMS
     * payload the Arduino needs to send it.
     *
     * @return array{log_id: int|null, student_id: int, phone: string, to: string, message: string}|null
     */
    public function queueEntryNotification(Student $student): ?array
    {
        $now = now();

        $message = sprintf(
            'IETI SEVS: Your child, %s, entered the campus at %s on %s.',
            $student->full_name,
            $now->format('g:i:s A'),
            $now->format('F j, Y')
        );

        return $this->buildPayload($student, $message, SentMessage::EVENT_ENTRY, $now);
    }

    /**
     * Queue a "left premises" text for the GSM modem and return the SMS
     * payload the Arduino needs to send it.
     *
     * @return array{log_id: int|null, student_id: int, phone: string, to: string, message: string}|null
     */
    public function queueExitNotification(Student $student): ?array
    {
        $now = now();

        $message = sprintf(
            'IETI SEVS: Your child, %s, exited the campus at %s on %s.',
            $student->full_name,
            $now->format('g:i:s A'),
            $now->format('F j, Y')
        );

        return $this->buildPayload($student, $message, SentMessage::EVENT_EXIT, $now);
    }

    /**
     * Queue a closing-hours notice when a student was still timed in and got
     * automatically timed out. It waits in the GSM outbox for the modem.
     */
    public function queueAutoTimeoutNotification(Student $student, ?\Carbon\CarbonInterface $at = null): ?SentMessage
    {
        $at ??= now();

        $message = sprintf(
            'IETI SEVS: Your child, %s, did not time out and was automatically timed out at closing hours at %s on %s.',
            $student->full_name,
            $at->format('g:i:s A'),
            $at->format('F j, Y')
        );

        return $this->queueOutboxMessage($student, $message, SentMessage::EVENT_AUTO_TIMEOUT);
    }

    private function queueOutboxMessage(Student $student, string $message, string $event): ?SentMessage
    {
        $recipient = $this->normalizeRecipient((string) $student->phone_number);

        if ($recipient === '') {
            return null;
        }

        try {
            return SentMessage::create([
                'student_id' => $student->id,
                'recipient' => $recipient,
                'message' => $message,
                'channel' => SentMessage::CHANNEL_GSM,
                'status' => SentMessage::STATUS_QUEUED,
                'event' => $event,
                'sent_at' => now(),
                // Left null so the GSM modem claims it from the outbox endpoint.
                'dispatched_at' => null,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Could not queue the GSM SMS notification.', [
                'student_id' => $student->id,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array{log_id: int|null, student_id: int, phone: string, to: string, message: string}|null
     */
    private function buildPayload(Student $student, string $message, string $event, \Carbon\CarbonInterface $now): ?array
    {
        $recipient = $this->normalizeRecipient((string) $student->phone_number);

        if ($recipient === '') {
            return null;
        }

        $payload = [
            'log_id' => null,
            'student_id' => $student->id,
            'phone' => $recipient,
            // "to" keeps older gate-controller firmware compatible.
            'to' => $recipient,
            'message' => $message,
        ];

        try {
            $log = SentMessage::create([
                'student_id' => $student->id,
                'recipient' => $recipient,
                'message' => $message,
                'channel' => SentMessage::CHANNEL_GSM,
                'status' => SentMessage::STATUS_QUEUED,
                'event' => $event,
                'sent_at' => $now,
                // Handed directly to the device in the scan response.
                'dispatched_at' => $now,
            ]);

            $payload['log_id'] = $log->id;
        } catch (Throwable $exception) {
            // A logging failure must never block the RFID scan response.
            Log::warning('Could not log the queued GSM SMS notification.', [
                'student_id' => $student->id,
                'error' => $exception->getMessage(),
            ]);
        }

        return $payload;
    }

    /**
     * Convert a stored number to the +63 international format the modem expects.
     */
    public function normalizeRecipient(string $number): string
    {
        $number = preg_replace('/[^0-9+]/', '', trim($number)) ?? '';

        if ($number === '') {
            return '';
        }

        if (str_starts_with($number, '+63')) {
            return $number;
        }

        if (str_starts_with($number, '63') && strlen($number) === 12) {
            return '+'.$number;
        }

        if (str_starts_with($number, '0') && strlen($number) === 11) {
            return '+63'.substr($number, 1);
        }

        return $number;
    }
}
