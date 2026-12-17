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
            'Hi %s, your RFID was scanned at %s on %s. Entry granted.',
            $student->first_name,
            $student->last_name,
            $now->format('g:i A'),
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
            'Hi %s, your RFID was scanned at %s on %s. Exit recorded.',
            $student->first_name,
            $student->last_name,
            $now->format('g:i A'),
            $now->format('F j, Y')
        );

        return $this->buildPayload($student, $message, SentMessage::EVENT_EXIT, $now);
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
