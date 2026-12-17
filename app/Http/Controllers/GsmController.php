<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\GsmStatus;
use App\Models\SentMessage;
use App\Models\Setting;
use App\Models\SimLoad;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GsmController extends Controller
{
    /**
     * Delivery callback from the Arduino modem after it tries to send an SMS.
     */
    public function smsStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'log_id' => ['required', 'integer', 'exists:sms_logs,id'],
            'status' => ['required', 'string', Rule::in([SentMessage::STATUS_SENT, SentMessage::STATUS_FAILED])],
            'error' => ['nullable', 'string', 'max:500'],
        ]);

        $log = SentMessage::findOrFail($validated['log_id']);
        $error = $validated['status'] === SentMessage::STATUS_FAILED
            ? ($validated['error'] ?? 'SMS sending failed on the GSM modem.')
            : null;

        $log->update([
            'status' => $validated['status'],
            'error' => $error,
        ]);

        $gsm = GsmStatus::current();
        $gsm->fill([
            'last_sms_at' => now(),
            'last_sms_status' => $validated['status'],
            'last_sms_error' => $error,
            'last_seen_at' => now(),
        ])->save();

        return response()->json([
            'status' => 'success',
            'log_id' => $log->id,
            'sms_status' => $log->status,
        ]);
    }

    /**
     * Periodic health report from the GSM modem: modem/SIM readiness, signal
     * strength, carrier, and optionally the current SIM balance.
     */
    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'modem_ready' => ['sometimes', 'boolean'],
            'sim_status' => ['nullable', 'string', 'max:50'],
            'signal' => ['nullable', 'integer', 'min:0', 'max:99'],
            'carrier' => ['nullable', 'string', 'max:50'],
            'balance' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $gsm = GsmStatus::current();
        $gsm->last_seen_at = now();

        if ($request->exists('modem_ready')) {
            $gsm->modem_ready = $request->boolean('modem_ready');
        }

        if ($request->exists('sim_status')) {
            $gsm->sim_status = $validated['sim_status'] ?? null;
        }

        if ($request->exists('signal')) {
            $gsm->signal = $validated['signal'] ?? null;
        }

        if ($request->exists('carrier')) {
            $gsm->carrier = $validated['carrier'] ?? null;
        }

        if ($request->exists('balance')) {
            $gsm->balance = $validated['balance'] ?? null;
            $gsm->balance_checked_at = ($validated['balance'] ?? null) !== null ? now() : null;
        }

        $gsm->save();

        $threshold = (float) Setting::value('gsm_low_balance_threshold', 20);
        $lowBalance = $gsm->balance !== null ? ((float) $gsm->balance <= $threshold) : null;

        return response()->json([
            'status' => 'success',
            'low_balance' => $lowBalance,
            'low_balance_threshold' => $threshold,
            'balance' => $gsm->balance !== null ? (float) $gsm->balance : null,
        ]);
    }

    /**
     * Automatic SIM load record reported by the GSM modem after it reads a
     * carrier load-confirmation SMS (or detects a balance increase).
     */
    public function recordLoad(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:100000'],
            'carrier' => ['required', 'string', Rule::in(SimLoad::CARRIERS)],
            'loaded_at' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date'],
            'source' => ['nullable', 'string', Rule::in(['sms', 'ussd'])],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $reference = trim((string) ($validated['reference'] ?? ''));

        if ($reference !== '') {
            $existing = SimLoad::where('source_ref', $reference)->first();

            if ($existing) {
                return response()->json([
                    'status' => 'success',
                    'id' => $existing->id,
                    'duplicate' => true,
                ]);
            }
        }

        $loadedAt = isset($validated['loaded_at'])
            ? Carbon::parse($validated['loaded_at'])
            : now();

        $description = filled($validated['description'] ?? null)
            ? trim((string) $validated['description'])
            : null;

        try {
            $load = SimLoad::create([
                'loaded_at' => $loadedAt,
                'carrier' => $validated['carrier'],
                'amount' => $validated['amount'],
                'description' => $description,
                'expires_at' => filled($validated['expires_at'] ?? null)
                    ? Carbon::parse($validated['expires_at'])->toDateString()
                    : null,
                'recorded_by' => 'GSM Modem',
                'source' => $validated['source'] ?? 'sms',
                'source_ref' => $reference !== '' ? $reference : null,
            ]);
        } catch (QueryException $exception) {
            // Two duplicate reports raced; return the row created first.
            $existing = $reference !== '' ? SimLoad::where('source_ref', $reference)->first() : null;

            if ($existing) {
                return response()->json([
                    'status' => 'success',
                    'id' => $existing->id,
                    'duplicate' => true,
                ]);
            }

            throw $exception;
        }

        ActivityLog::log(
            'Recorded SIM Load',
            'Auto-recorded ₱'.number_format((float) $validated['amount'], 2).' '.$validated['carrier']
                .' SIM load from the GSM modem'.($description ? ' — '.$description : '').'.'
        );

        return response()->json([
            'status' => 'success',
            'id' => $load->id,
        ]);
    }

    /**
     * Queued messages waiting to be sent by the GSM modem (e.g. resent SMS
     * from the Super Admin SMS Logs page). Rows are claimed once.
     */
    public function outbox(): JsonResponse
    {
        $logs = SentMessage::query()
            ->where('channel', SentMessage::CHANNEL_GSM)
            ->where('status', SentMessage::STATUS_QUEUED)
            ->whereNull('dispatched_at')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $messages = [];

        foreach ($logs as $log) {
            $claimed = DB::table('sms_logs')
                ->where('id', $log->id)
                ->whereNull('dispatched_at')
                ->update(['dispatched_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            $messages[] = [
                'log_id' => $log->id,
                'student_id' => $log->student_id,
                'phone' => $log->recipient,
                'to' => $log->recipient,
                'message' => $log->message,
            ];
        }

        return response()->json([
            'status' => 'success',
            'messages' => $messages,
        ]);
    }
}
