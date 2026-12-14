<?php

namespace App\Http\Controllers;

use App\Models\EntryLog;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\Visitor;
use App\Services\UniSmsService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RfidController extends Controller
{
    private const REGISTRATION_CONTEXT_KEY = 'rfid.registration.context';

    private const REGISTRATION_UNTIL_KEY = 'rfid.registration.until';

    private const REGISTRATION_LAST_KEY = 'rfid.registration.last';

    private const CONTEXT_REGISTRAR = 'registrar';

    private const CONTEXT_VISITOR = 'visitor';

    public function __construct(private readonly UniSmsService $uniSms) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'uid' => 'required|string|max:32',
            // Devices with their own GSM modem send "gsm" so Laravel hands back
            // the recipient/message instead of calling the UniSMS API itself.
            'sms_channel' => 'sometimes|string|in:api,gsm',
            // Lets a device retry the same tap over Ethernet without logging it twice.
            'scan_id' => 'sometimes|string|max:64',
        ]);

        $uid = strtoupper(preg_replace('/\s+/', '', $request->uid));
        $smsChannel = $request->input('sms_channel', 'api');

        if ($request->filled('scan_id')) {
            $cached = $this->cachedScanResponse($request);

            if ($cached !== null) {
                return $cached;
            }
        }

        $student = Student::notArchived()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->first();

        // A card tapped while a staff member is registering a student or a
        // temporary pass is not a gate entry, so hand it to that form instead of
        // the guard's live entry feed.
        $registrationContext = $this->registrationContextActive();

        if ($registrationContext !== null) {
            return $this->rememberScanResponse(
                $request,
                $this->captureRegistrationScan($registrationContext, $uid, $student)
            );
        }

        $now = now();
        $today = $now->toDateString();

        if (! $student) {
            $temporaryPass = $this->findActiveTemporaryPass($uid);

            if ($temporaryPass) {
                return $this->rememberScanResponse(
                    $request,
                    $this->handleTemporaryPassScan($temporaryPass, $uid, $now, $today)
                );
            }

            $archivedStudent = Student::archived()
                ->where(function ($query) use ($uid) {
                    $query->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
                        ->orWhereRaw("UPPER(REPLACE(archived_rfid_tag, ' ', '')) = ?", [$uid]);
                })
                ->orderByDesc('archived_at')
                ->first();

            if ($archivedStudent) {
                return $this->rememberScanResponse(
                    $request,
                    $this->reject(
                        $uid,
                        'archived_student',
                        'This student record is archived',
                        403,
                        $now,
                        $today,
                        $archivedStudent,
                        'denied'
                    )
                );
            }

            return $this->rememberScanResponse(
                $request,
                $this->reject($uid, 'unknown_card', 'Unregistered RFID tag detected', 404, $now, $today, null, 'unknown')
            );
        }

        if ($student->status !== 'Enrolled') {
            return $this->rememberScanResponse(
                $request,
                $this->reject($uid, 'enrollment_not_confirmed', 'Student is not enrolled for the current school year', 403, $now, $today, $student, 'denied')
            );
        }

        if (! $student->enrollment_confirmed || $student->school_year !== Student::currentSchoolYear()) {
            return $this->rememberScanResponse(
                $request,
                $this->reject($uid, 'enrollment_not_confirmed', 'Enrollment is not confirmed for the current school year', 403, $now, $today, $student, 'denied')
            );
        }

        if ($student->valid_until && Carbon::parse($student->valid_until)->lt(today())) {
            return $this->rememberScanResponse(
                $request,
                $this->reject($uid, 'expired_card', 'This temporary/visitor card has expired', 403, $now, $today, $student, 'expired')
            );
        }

        $todayLog = EntryLog::where('student_id', $student->id)
            ->where('date', $today)
            ->where('status', 'granted')
            ->latest('id')
            ->first();

        if ($todayLog) {
            if (is_null($todayLog->time_out)) {
                $todayLog->update([
                    'time_out' => $now->format('H:i:s'),
                ]);
                $action = 'time_out';
            } else {
                // A valid card is allowed one time-in and one time-out per day.
                // Once both are recorded, any further tap is rejected.
                return $this->rememberScanResponse(
                    $request,
                    $this->reject(
                        $uid,
                        'daily_limit_reached',
                        'This RFID tag already has a time-in and time-out today',
                        429,
                        $now,
                        $today,
                        $student,
                        'denied',
                        false
                    )
                );
            }
        } else {
            EntryLog::create([
                'student_id' => $student->id,
                'card_uid' => $uid,
                'date' => $today,
                'time_in' => $now->format('H:i:s'),
                'time_out' => null,
                'status' => 'granted',
            ]);
            $action = 'time_in';
        }

        $sms = null;

        if ($action === 'time_in') {
            if ($smsChannel === 'gsm') {
                $sms = $this->uniSms->buildDeviceEntryNotification($student);
            } else {
                $this->uniSms->sendEntryNotification($student);
            }
        } elseif ($action === 'time_out') {
            if ($smsChannel === 'gsm') {
                $sms = $this->uniSms->buildDeviceExitNotification($student);
            } else {
                $this->uniSms->sendExitNotification($student);
            }
        }

        $response = [
            'status' => 'success',
            'action' => $action,
            'student' => $student->first_name.' '.$student->last_name,
            'beep' => false,
        ];

        if ($smsChannel === 'gsm') {
            $response['sms'] = $sms;
        }

        return $this->rememberScanResponse($request, response()->json($response));
    }

    public function latest(): JsonResponse
    {
        $log = EntryLog::whereDate('date', today())
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        if (! $log) {
            return response()->json(['uid' => null, 'nonce' => null, 'at' => null]);
        }

        $owner = null;

        if ($log->pass_holder_name) {
            $owner = $log->pass_holder_name;
        } elseif ($log->card_uid) {
            $cardUid = strtoupper(preg_replace('/\s+/', '', $log->card_uid));
            $student = Student::whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$cardUid])->first();

            if ($student) {
                $owner = trim($student->first_name.' '.$student->last_name);
            } else {
                $owner = $this->temporaryPassOwnerName($cardUid);
            }
        }

        return response()->json([
            'uid' => $log->card_uid,
            'nonce' => $log->id.'-'.$log->updated_at->timestamp,
            'at' => $log->updated_at->toIso8601String(),
            'owner' => $owner,
        ]);
    }

    public function beginRegistration(): JsonResponse
    {
        return $this->beginRegistrationScan(self::CONTEXT_REGISTRAR);
    }

    public function endRegistration(): JsonResponse
    {
        return $this->endRegistrationScan(self::CONTEXT_REGISTRAR);
    }

    public function latestRegistrationScan(): JsonResponse
    {
        return $this->latestRegistrationScanFor(self::CONTEXT_REGISTRAR);
    }

    public function beginVisitorRegistration(): JsonResponse
    {
        return $this->beginRegistrationScan(self::CONTEXT_VISITOR);
    }

    public function endVisitorRegistration(): JsonResponse
    {
        return $this->endRegistrationScan(self::CONTEXT_VISITOR);
    }

    public function latestVisitorRegistrationScan(): JsonResponse
    {
        return $this->latestRegistrationScanFor(self::CONTEXT_VISITOR);
    }

    private function handleTemporaryPassScan(
        StudentTemporaryPass|Visitor $temporaryPass,
        string $uid,
        CarbonInterface $now,
        string $today
    ): JsonResponse {
        $passType = $temporaryPass instanceof Visitor
            ? EntryLog::PASS_VISITOR
            : EntryLog::PASS_STUDENT_TEMPORARY;

        $isVisitor = $temporaryPass instanceof Visitor;
        $holderName = $isVisitor ? null : $temporaryPass->student_name;
        $holderKey = $isVisitor ? null : $temporaryPass->holderKey();

        $todayLogQuery = EntryLog::whereRaw("UPPER(REPLACE(card_uid, ' ', '')) = ?", [$uid])
            ->where('pass_type', $passType)
            ->where('date', $today)
            ->where('status', 'granted');

        // A recycled tag can have logs from a previous holder on the same
        // day. Match the pass holder so the new holder starts their own log
        // instead of reopening the previous student's entry.
        if (! $isVisitor && $holderKey) {
            $todayLogQuery->where('pass_holder_key', $holderKey);
        }

        $todayLog = $todayLogQuery->latest('id')->first();

        if ($todayLog) {
            if (is_null($todayLog->time_out)) {
                $todayLog->update([
                    'time_out' => $now->format('H:i:s'),
                    'pass_holder_name' => $holderName,
                    'pass_holder_key' => $holderKey,
                ]);

                // A temporary pass ends when the holder taps out, so release the
                // RFID tag for another pass to use.
                $temporaryPass->update(['removed_at' => $now]);

                $action = 'time_out';
            } else {
                $todayLog->update([
                    'time_in' => $now->format('H:i:s'),
                    'time_out' => null,
                    'pass_holder_name' => $holderName,
                    'pass_holder_key' => $holderKey,
                ]);
                $action = 'time_in';
            }
        } else {
            EntryLog::create([
                'card_uid' => $uid,
                'pass_type' => $passType,
                'pass_holder_name' => $holderName,
                'pass_holder_key' => $holderKey,
                'date' => $today,
                'time_in' => $now->format('H:i:s'),
                'time_out' => null,
                'status' => 'granted',
            ]);
            $action = 'time_in';
        }

        return response()->json([
            'status' => 'success',
            'action' => $action,
            'student' => $isVisitor ? $temporaryPass->visitor_name : $temporaryPass->student_name,
            'visitor' => $isVisitor,
            'temporary_pass' => ! $isVisitor,
            'beep' => false,
        ]);
    }

    private function findActiveTemporaryPass(string $uid): StudentTemporaryPass|Visitor|null
    {
        $studentPass = StudentTemporaryPass::active()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->first();

        if ($studentPass) {
            return $studentPass;
        }

        return Visitor::active()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->first();
    }

    private function temporaryPassOwnerName(string $uid): ?string
    {
        // Prefer the active pass; otherwise show the most recent holder of
        // this recycled tag.
        $studentPass = StudentTemporaryPass::query()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->orderByRaw('case when removed_at is null then 0 else 1 end')
            ->orderByDesc('id')
            ->first();

        if ($studentPass) {
            return $studentPass->student_name;
        }

        return Visitor::query()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->value('visitor_name');
    }

    private function beginRegistrationScan(string $context): JsonResponse
    {
        $until = now()->addSeconds(120);

        Cache::put(self::REGISTRATION_CONTEXT_KEY, $context, $until);
        Cache::put(self::REGISTRATION_UNTIL_KEY, $until->timestamp, $until);
        Cache::forget(self::REGISTRATION_LAST_KEY);

        return response()->json([
            'context' => $context,
            'active_until' => $until->toIso8601String(),
        ]);
    }

    private function endRegistrationScan(string $context): JsonResponse
    {
        if ($this->registrationContextActive() === $context) {
            Cache::forget(self::REGISTRATION_UNTIL_KEY);
            Cache::forget(self::REGISTRATION_CONTEXT_KEY);
        }

        return response()->json(['ok' => true]);
    }

    private function latestRegistrationScanFor(string $context): JsonResponse
    {
        $scan = Cache::get(self::REGISTRATION_LAST_KEY);

        if (! is_array($scan) || ($scan['context'] ?? null) !== $context) {
            return response()->json(['uid' => null, 'nonce' => null, 'at' => null, 'owner' => null]);
        }

        return response()->json($scan);
    }

    private function registrationContextActive(): ?string
    {
        $until = Cache::get(self::REGISTRATION_UNTIL_KEY);

        if (! is_numeric($until) || now()->timestamp >= (int) $until) {
            return null;
        }

        $context = Cache::get(self::REGISTRATION_CONTEXT_KEY);

        return is_string($context) ? $context : null;
    }

    private function captureRegistrationScan(string $context, string $uid, ?Student $student): JsonResponse
    {
        Cache::forget(self::REGISTRATION_UNTIL_KEY);
        Cache::forget(self::REGISTRATION_CONTEXT_KEY);

        $owner = $student ? trim($student->first_name.' '.$student->last_name) : null;

        if ($owner === null && $context === self::CONTEXT_VISITOR) {
            $temporaryPass = $this->findActiveTemporaryPass($uid);

            $owner = $temporaryPass instanceof Visitor
                ? $temporaryPass->visitor_name
                : $temporaryPass?->student_name;
        }

        $scan = [
            'uid' => $uid,
            'nonce' => $uid.'-'.Str::random(10),
            'at' => now()->toIso8601String(),
            'owner' => $owner,
            'context' => $context,
        ];

        Cache::put(self::REGISTRATION_LAST_KEY, $scan, now()->addMinutes(2));

        return response()->json([
            'status' => 'registration',
            'uid' => $uid,
            'owner' => $scan['owner'],
            'nonce' => $scan['nonce'],
            'context' => $context,
            'beep' => false,
        ]);
    }

    private function cachedScanResponse(Request $request): ?JsonResponse
    {
        $cached = Cache::get($this->scanCacheKey($request));

        if (! is_array($cached) || ! isset($cached['response'], $cached['status'])) {
            return null;
        }

        return response()->json($cached['response'], $cached['status']);
    }

    private function rememberScanResponse(Request $request, JsonResponse $response): JsonResponse
    {
        if (! $request->filled('scan_id')) {
            return $response;
        }

        Cache::put($this->scanCacheKey($request), [
            'response' => $response->getData(true),
            'status' => $response->getStatusCode(),
        ], now()->addSeconds(60));

        return $response;
    }

    private function scanCacheKey(Request $request): string
    {
        return 'rfid.scan.'.sha1((string) $request->input('scan_id'));
    }

    private function reject(
        string $uid,
        string $reason,
        string $message,
        int $httpStatus,
        CarbonInterface $now,
        string $today,
        ?Student $student = null,
        string $logStatus = 'denied',
        bool $persist = true
    ): JsonResponse {
        $attributes = [
            'student_id' => $student?->id,
            'card_uid' => $uid,
            'date' => $today,
            'time_in' => $now->format('H:i:s'),
            'status' => $logStatus,
            'reason' => $reason,
        ];

        if ($persist) {
            EntryLog::create($attributes);
        } else {
            // Repeat taps are shown on the kiosk/live feed only; they must not
            // add another row to the entry logs.
            EntryLog::rememberEphemeralScan($attributes);
        }

        $name = $student
            ? $student->first_name.' '.$student->last_name
            : null;

        return response()->json([
            'status' => $reason,
            'reason' => $reason,
            'message' => $message,
            'uid' => $uid,
            'student' => $name,
            'visitor' => false,
            'beep' => true,
        ], $httpStatus);
    }
}
