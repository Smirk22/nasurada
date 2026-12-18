<?php

namespace App\Http\Controllers;

use App\Models\EntryLog;
use App\Models\SentMessage;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class GuardController extends Controller
{
    /**
     * Number of temporary passes shown per page.
     */
    private const VISITORS_PER_PAGE = 10;

    /**
     * Display Guard Dashboard
     */
    public function dashboard(Request $request)
    {
        $this->authorizeGuardAccess();

        $today = today();

        // Live feed: Show today's last scanned cards (unique per owner/log).
        // Ephemeral scans (e.g. repeat taps that hit the daily limit) are
        // shown here on the fly even though they are never written to the
        // entry_logs table.
        $feedPerPage = 10;
        $feedPage = max(1, (int) $request->query('feed_page', 1));
        $feedNow = now();

        $feedLogs = EntryLog::whereDate('date', $today)
            ->with(['student', 'visitor', 'studentTemporaryPass'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->concat(array_map(
                fn ($scan) => EntryLog::fromEphemeralScan($scan),
                EntryLog::ephemeralScans()
            ))
            ->sortByDesc(function ($item) use ($feedNow, $today) {
                if ($item->exists) {
                    $updatedAt = $item->updated_at;

                    if ($updatedAt && $updatedAt->greaterThan($feedNow)) {
                        $fallback = ($item->date ?: $today->toDateString()).' '.($item->time_in ?: '00:00:00');
                        try {
                            $timestamp = Carbon::parse($fallback, config('app.timezone'))->timestamp;
                        } catch (\Throwable) {
                            $timestamp = 0;
                        }
                    } else {
                        $timestamp = $updatedAt?->timestamp ?? 0;
                    }
                } else {
                    $timestamp = $item->ephemeral_updated_at_ts ?? 0;
                }

                // On a tie, prefer the ephemeral scan so the newest tap wins.
                return $timestamp * 10 + ($item->exists ? 0 : 1);
            })
            ->values()
            ->unique(function ($item) {
                return $item->student_id ? 'student_'.$item->student_id : 'log_'.$item->id;
            })
            ->values();

        $entryLogs = new LengthAwarePaginator(
            $feedLogs->forPage($feedPage, $feedPerPage)->values(),
            $feedLogs->count(),
            $feedPerPage,
            $feedPage,
            [
                'path' => $request->url(),
                'pageName' => 'feed_page',
                'query' => $request->query(),
            ]
        );

        $studentsVerifiedToday = EntryLog::whereDate('date', $today)
            ->where('status', 'granted')
            ->distinct()
            ->count('student_id');

        $entriesDenied = EntryLog::whereDate('date', $today)
            ->whereIn('status', ['denied', 'unknown', 'expired'])
            ->count();

        $currentlyIn = EntryLog::whereDate('date', $today)
            ->where('status', 'granted')
            ->whereNull('time_out')
            ->count();

        $currentlyOut = EntryLog::whereDate('date', $today)
            ->where('status', 'granted')
            ->whereNotNull('time_out')
            ->count();

        $totalEntries = EntryLog::whereDate('date', $today)
            ->where('status', 'granted')
            ->count();

        $sentMessagesCount = SentMessage::whereDate('sent_at', $today)->count();

        $sentMessages = SentMessage::whereDate('sent_at', $today)
            ->with('student')
            ->orderByDesc('sent_at')
            ->limit(25)
            ->get();

        // Alerts box: the 5 most recent denied/unknown scans
        $deniedEntries = EntryLog::whereDate('date', $today)
            ->whereIn('status', ['denied', 'unknown', 'expired'])
            ->with(['student', 'visitor', 'studentTemporaryPass'])
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function ($log) {
                $temporaryName = match ($log->pass_type) {
                    EntryLog::PASS_STUDENT_TEMPORARY => $log->pass_holder_name ?? $log->studentTemporaryPass?->student_name,
                    EntryLog::PASS_VISITOR => $log->visitor?->visitor_name,
                    default => null,
                };

                $name = $log->student
                    ? trim($log->student->first_name.' '.$log->student->last_name)
                    : ($temporaryName ?? 'UID: '.($log->card_uid ?? 'Unknown'));

                return [
                    'time' => $name
                        .' at '.Carbon::parse($log->time_in)->timezone(config('app.timezone'))->format('g:i A'),
                ];
            })
            ->all();

        $visitorsOnCampus = Visitor::active()->count();

        return view('guards.dashboard', [
            'entryLogs' => $entryLogs,
            'studentsVerifiedToday' => $studentsVerifiedToday,
            'visitorsOnCampus' => $visitorsOnCampus,
            'entriesDenied' => $entriesDenied,
            'totalEntries' => $totalEntries,
            'currentlyIn' => $currentlyIn,
            'currentlyOut' => $currentlyOut,
            'sentMessagesCount' => $sentMessagesCount,
            'sentMessages' => $sentMessages,
            'deniedEntries' => $deniedEntries,
        ]);
    }

    /**
     * Display Portable Kiosk Screen
     */
    public function kiosk()
    {
        return view('kiosk.display');
    }

    /**
     * Return the most recent scan as JSON.
     * The Entry Logs display page asks for this every second.
     */
    public function latestScan()
    {
        $this->authorizeGuardAccess();

        $log = EntryLog::whereDate('date', today())
            ->where('updated_at', '<=', now())
            ->with(['student', 'visitor', 'studentTemporaryPass'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        // Repeat taps that are not persisted still need to reach the kiosk.
        $ephemeralScan = collect(EntryLog::ephemeralScans())
            ->sortByDesc('updated_at_ts')
            ->first();

        if ($ephemeralScan && (! $log || ($ephemeralScan['updated_at_ts'] ?? 0) >= $log->updated_at->timestamp)) {
            $log = EntryLog::fromEphemeralScan($ephemeralScan);
        }

        if (! $log) {
            return response()->json(['scan' => null]);
        }

        $student = $log->student;
        $visitor = $log->pass_type === EntryLog::PASS_VISITOR ? $log->visitor : null;
        $studentPass = $log->pass_type === EntryLog::PASS_STUDENT_TEMPORARY ? $log->studentTemporaryPass : null;
        $temporaryPass = $studentPass ?? $visitor;
        $hasPerson = ! is_null($student) || ! is_null($temporaryPass);
        $isUnknown = ! $hasPerson || $log->status === 'unknown';
        $isExpired = ! $isUnknown && $log->status === 'expired';
        $isDenied = ! $isUnknown && ! $isExpired && $log->status === 'denied';
        $granted = ! $isUnknown && ! $isDenied && ! $isExpired;
        $isOut = $granted && $log->time_out !== null;
        $eventTime = $isOut ? $log->time_out : $log->time_in;
        $isVisitor = ! is_null($visitor);
        $isStudentTemporaryPass = ! is_null($studentPass);

        if ($student) {
            $name = trim($student->first_name.' '.$student->last_name);
            $number = $student->student_number;
        } elseif ($studentPass) {
            $name = $log->pass_holder_name ?? $studentPass->student_name;
            $number = 'Temporary Pass ID: '.$studentPass->id_number;
        } elseif ($visitor) {
            $name = $visitor->visitor_name;
            $number = 'Visitor ID: '.$visitor->id_number;
        } else {
            $name = 'Unregistered Tag';
            $number = 'UID: '.($log->card_uid ?? 'N/A');
        }

        return response()->json([
            'scan' => [
                'key' => $log->id.'-'.$log->updated_at->timestamp,
                'result' => ($isUnknown || $isDenied || $isExpired) ? 'denied' : 'granted',
                'reason' => $log->reason,
                'is_unknown' => $isUnknown,
                'is_expired' => $isExpired,
                'is_visitor' => $isVisitor,
                'is_student_temporary_pass' => $isStudentTemporaryPass,
                'card_uid' => $log->card_uid ?? 'Unknown',
                'action' => $isUnknown
                    ? 'UNKNOWN'
                    : ($isExpired
                        ? (($isVisitor || $isStudentTemporaryPass) ? 'EXPIRED TEMPORARY PASS' : 'EXPIRED')
                        : ($isOut ? 'OUT' : 'IN')),
                'time' => Carbon::parse($eventTime)->format('h:i:s A'),
                'name' => $isUnknown ? 'Unregistered Tag' : $name,
                'student_number' => $isUnknown ? ('UID: '.($log->card_uid ?? 'N/A')) : $number,
                'initial' => $isUnknown ? '⚠️' : strtoupper(substr($name, 0, 1)),
                'photo' => ($student && $student->photo) ? '/storage/'.ltrim($student->photo, '/') : null,
            ],
        ]);
    }

    /**
     * Store a visitor temporary pass.
     */
    public function visitorStore(Request $request)
    {
        $validated = $request->validate([
            'visitor_name' => 'required|string|max:255',
            'id_type' => 'required|in:national_id,umid,drivers_license,passport,postal_id,voters_id,prc_id,philhealth_id,pagibig_id,sss_id,gsis_id,tin_id,senior_citizen_id,pwd_id,solo_parent_id,barangay_id,company_id,school_id,acr_icard,ofw_id,sirb,registration_card',
            'id_number' => 'required|string|max:50',
            'visiting_department' => 'required|string|max:255',
            'rfid_tag' => 'required|string|max:32',
        ]);

        $uid = strtoupper(preg_replace('/\s+/', '', $validated['rfid_tag']));

        $tagAlreadyUsedByStudent = Student::query()
            ->where(function ($query) use ($uid) {
                $query->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
                    ->orWhereRaw("UPPER(REPLACE(archived_rfid_tag, ' ', '')) = ?", [$uid]);
            })
            ->exists();

        if ($tagAlreadyUsedByStudent) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to a student.',
            ]);
        }

        $tagAlreadyUsedByStudentPass = StudentTemporaryPass::active()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->exists();

        if ($tagAlreadyUsedByStudentPass) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an active student temporary pass.',
            ]);
        }

        $visitor = Visitor::whereRaw(
            "UPPER(REPLACE(rfid_tag, ' ', '')) = ?",
            [$uid]
        )->first();

        if ($visitor && $visitor->isActive()) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an active temporary pass.',
            ]);
        }

        $nameKey = Visitor::normalizeName($validated['visitor_name']);
        $idKey = Visitor::normalizeIdNumber($validated['id_number']);

        $duplicate = Visitor::active()
            ->when($visitor, fn ($query) => $query->whereKeyNot($visitor->id))
            ->get(['id', 'visitor_name', 'id_type', 'id_number'])
            ->first(function (Visitor $existing) use ($nameKey, $idKey, $validated): bool {
                $sameName = Visitor::normalizeName($existing->visitor_name) === $nameKey;
                $sameId = $existing->id_type === $validated['id_type']
                    && Visitor::normalizeIdNumber($existing->id_number) === $idKey;

                return $sameName || $sameId;
            });

        if ($duplicate) {
            return redirect()->back()->withInput()->withErrors([
                'visitor_name' => 'This visitor already has an active temporary pass (same name or ID number).',
            ]);
        }

        $data = [
            'visitor_name' => $validated['visitor_name'],
            'id_type' => $validated['id_type'],
            'id_number' => $validated['id_number'],
            'visiting_department' => $validated['visiting_department'],
            'rfid_tag' => $uid,
            'removed_at' => null,
        ];

        if ($visitor) {
            $visitor->update($data);
        } else {
            Visitor::create($data);
        }

        return redirect()->back()->with('success', 'Temporary pass registered and added to the list.');
    }

    /**
     * Store a student temporary pass in its own table.
     */
    public function studentTemporaryPassStore(Request $request)
    {
        $validated = $request->validate([
            'student_id' => 'required|integer|exists:students,id',
            'reason' => 'required|in:loss_rfid,loss_of_rfid,loss_id,loss_of_id,forgot_id,forgot_rfid,enrolling',
            'rfid_tag' => 'required|string|max:32',
            'photo_verified' => 'required|accepted',
        ]);

        $student = Student::notArchived()->findOrFail($validated['student_id']);
        $missing = $this->missingStudentPassFields($student);

        if (! empty($missing)) {
            return redirect()->back()->withInput()->withErrors([
                'student_id' => 'This student cannot be issued a temporary pass because the record is missing: '.implode(', ', $missing).'. Please refer the student to the registrar.',
            ]);
        }

        $studentName = trim((string) $student->full_name);
        $uid = strtoupper(preg_replace('/\s+/', '', $validated['rfid_tag']));

        $tagAlreadyUsedByStudent = Student::query()
            ->where(function ($query) use ($uid) {
                $query->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
                    ->orWhereRaw("UPPER(REPLACE(archived_rfid_tag, ' ', '')) = ?", [$uid]);
            })
            ->exists();

        if ($tagAlreadyUsedByStudent) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to a student.',
            ]);
        }

        $tagAlreadyUsedByVisitor = Visitor::active()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->exists();

        if ($tagAlreadyUsedByVisitor) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an active visitor temporary pass.',
            ]);
        }

        $tagInUse = StudentTemporaryPass::active()
            ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$uid])
            ->exists();

        if ($tagInUse) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an active temporary pass.',
            ]);
        }

        $nameKey = StudentTemporaryPass::normalizeName($studentName);
        $numberKey = StudentTemporaryPass::normalizeIdNumber($student->student_number);

        // Match the student against every pass, including removed ones, so a
        // previous pass is reused instead of creating a second row when the
        // same student is registered again.
        $identityPass = StudentTemporaryPass::query()
            ->orderByRaw('case when removed_at is null then 0 else 1 end')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['id', 'student_id', 'student_name', 'id_type', 'id_number', 'removed_at'])
            ->first(function (StudentTemporaryPass $existing) use ($student, $nameKey, $numberKey): bool {
                if ((int) $existing->student_id === (int) $student->id) {
                    return true;
                }

                $sameNumber = $existing->id_type === 'student_id'
                    && StudentTemporaryPass::normalizeIdNumber($existing->id_number) === $numberKey;
                $sameLegacyName = is_null($existing->student_id)
                    && StudentTemporaryPass::normalizeName($existing->student_name) === $nameKey;

                return $sameNumber || $sameLegacyName;
            });

        if ($identityPass?->isActive()) {
            return redirect()->back()->withInput()->withErrors([
                'student_id' => 'This student already has an active temporary pass.',
            ]);
        }

        // One temporary pass per student per day. Once the student has
        // tapped in and out today, a second registration is refused until
        // the next day.
        if (StudentTemporaryPass::completedPassToday($student->id, [
            $studentName,
            $identityPass?->student_name,
        ])) {
            return redirect()->back()->withInput()->withErrors([
                'student_id' => 'This student already completed a temporary pass (time in and time out) today. A student is only allowed one temporary pass registration per day.',
            ]);
        }

        // A removed pass keeps its history, so reactivate this student's own
        // row. A tag previously used by a different student is never renamed:
        // each student keeps their own pass row.
        $pass = $identityPass;

        $tapDays = StudentTemporaryPass::tapDayCountForStudent($student->id, [
            $studentName,
            $identityPass?->student_name,
            $pass?->student_name,
        ]);

        if ($tapDays >= StudentTemporaryPass::MAX_TAP_DAYS) {
            return redirect()->back()->withInput()->withErrors([
                'student_id' => "This student has already tapped for {$tapDays} days using a student temporary pass. A student is only allowed ".StudentTemporaryPass::MAX_TAP_DAYS.' temporary pass days.',
            ]);
        }

        $data = [
            'student_id' => $student->id,
            'student_name' => $studentName,
            'id_type' => 'student_id',
            'id_number' => $student->student_number,
            'reason' => $validated['reason'],
            'registered_at' => now(),
            'rfid_tag' => $uid,
            'removed_at' => null,
            'photo_verified_at' => now(),
            'photo_verified_by' => Auth::id(),
        ];

        if ($pass) {
            $pass->update($data);
        } else {
            StudentTemporaryPass::create($data);
        }

        return redirect()->back()->with('success', 'Student temporary pass registered and added to the list.');
    }

    /**
     * Remove a visitor temporary pass so its RFID tag can be reused.
     */
    public function visitorDestroy(Visitor $visitor)
    {
        $this->authorizeGuardAccess();

        $visitor->update(['removed_at' => now()]);

        return redirect()->back()->with(
            'success',
            "{$visitor->visitor_name} was removed. Their RFID tag is now available for a new visitor."
        );
    }

    /**
     * Remove a student temporary pass so its RFID tag can be reused. The
     * record stays in the list so the student's tap history remains visible.
     */
    public function studentTemporaryPassDestroy(StudentTemporaryPass $studentPass): RedirectResponse
    {
        $this->authorizeGuardAccess();

        $studentPass->update(['removed_at' => now()]);

        return redirect()->back()->with(
            'success',
            "{$studentPass->student_name} was removed. Their RFID tag is now available, and their tap history stays in the list."
        );
    }

    /**
     * Reset how many tap days this student has used on their temporary pass so
     * they can scan up to MAX_TAP_DAYS days again. Existing entry logs are kept.
     */
    public function studentTemporaryPassReset(StudentTemporaryPass $studentPass): RedirectResponse
    {
        $this->authorizeGuardAccess();

        $studentPass->update(['tap_reset_at' => now()]);

        return redirect()->back()->with(
            'success',
            "Tap days for {$studentPass->student_name} were reset. They can scan up to "
                .StudentTemporaryPass::MAX_TAP_DAYS.' temporary pass days again.'
        );
    }

    /**
     * Display visitor temporary pass registration and the full pass list.
     */
    public function visitorTemporaryPass()
    {
        $this->authorizeGuardAccess();

        $visitorPasses = EntryLog::query()
            ->where('pass_type', EntryLog::PASS_VISITOR)
            ->whereHas('visitor')
            ->with('visitor')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        return view('guards.visitor-temporary-pass', [
            'assignedRfidOwners' => $this->assignedRfidOwners(),
            'visitorPasses' => $visitorPasses,
        ]);
    }

    /**
     * Search student records for the guard's temporary-pass picker.
     */
    public function studentSearch(Request $request)
    {
        $this->authorizeGuardAccess();

        $search = trim((string) $request->query('q', ''));
        $year = trim((string) $request->query('year', ''));
        $section = trim((string) $request->query('section', ''));

        $yearFilter = $year !== '' && $year !== 'All Years';
        $sectionFilter = $section !== '' && $section !== 'All Sections';

        if ($search === '' && ! $yearFilter && ! $sectionFilter) {
            return response()->json(['students' => []]);
        }

        $query = Student::notArchived();

        if ($search !== '') {
            $terms = preg_split('/[^\p{L}\p{N}]+/u', $search) ?: [];

            foreach ($terms as $term) {
                if ($term === '') {
                    continue;
                }

                $query->where(function ($query) use ($term) {
                    $query->where('first_name', 'like', "%{$term}%")
                        ->orWhere('middle_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('student_number', 'like', "%{$term}%");
                });
            }
        }

        if ($yearFilter) {
            $query->where('year_level', $year);
        }

        if ($sectionFilter) {
            $query->where('section', $section);
        }

        $students = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(20)
            ->get();

        return response()->json([
            'students' => $students
                ->map(fn (Student $student) => $this->studentSearchPayload($student))
                ->all(),
        ]);
    }

    /**
     * Display the active Student Temporary Pass list.
     */
    public function visitors()
    {
        $this->authorizeGuardAccess();

        $visitors = StudentTemporaryPass::query()
            ->with('student')
            ->orderByDesc('registered_at')
            ->orderByDesc('id')
            ->paginate(self::VISITORS_PER_PAGE)
            ->withQueryString();

        $selectedStudent = Student::notArchived()->find(session()->getOldInput('student_id'));

        return view('guards.visitors', [
            'visitors' => $visitors,
            'activeCount' => StudentTemporaryPass::active()->count(),
            'removedCount' => StudentTemporaryPass::whereNotNull('removed_at')->count(),
            'tapDayCounts' => $visitors->getCollection()
                ->mapWithKeys(fn (StudentTemporaryPass $pass) => [$pass->id => $pass->tapDaysUsed()])
                ->all(),
            'maxTapDays' => StudentTemporaryPass::MAX_TAP_DAYS,
            'assignedRfidOwners' => $this->assignedRfidOwners(),
            'sections' => Student::notArchived()
                ->whereNotNull('section')
                ->where('section', '!=', '')
                ->distinct()
                ->orderBy('section')
                ->pluck('section')
                ->all(),
            'selectedStudent' => $selectedStudent,
            'selectedStudentPayload' => $selectedStudent
                ? $this->studentSearchPayload($selectedStudent)
                : null,
        ]);
    }

    /**
     * Fields a student record must have before a temporary pass can be issued.
     *
     * @return array<int, string>
     */
    private function missingStudentPassFields(Student $student): array
    {
        $missing = [];

        if (trim((string) $student->first_name) === '' || trim((string) $student->last_name) === '') {
            $missing[] = 'name';
        }

        if (empty($student->year_level)) {
            $missing[] = 'year level';
        }

        if (trim((string) $student->section) === '') {
            $missing[] = 'section';
        }

        if (trim((string) $student->photo) === '') {
            $missing[] = 'photo';
        }

        return $missing;
    }

    /**
     * @return array<string, mixed>
     */
    private function studentSearchPayload(Student $student): array
    {
        $missing = $this->missingStudentPassFields($student);

        return [
            'id' => $student->id,
            'student_number' => $student->student_number,
            'name' => trim((string) $student->full_name),
            'course' => $student->course,
            'year_level' => $student->year_level,
            'section' => $student->section,
            'semester' => $student->semester,
            'status' => $student->status,
            'photo_url' => $student->photo
                ? asset('storage/'.ltrim($student->photo, '/'))
                : null,
            'eligible' => empty($missing),
            'missing' => $missing,
        ];
    }

    /**
     * Map every assigned RFID tag to its owner so the registration form can
     * warn before a duplicate tag is submitted.
     *
     * Students take precedence when a tag appears in multiple tables.
     */
    private function assignedRfidOwners(): array
    {
        $studentOwners = Student::query()
            ->where(function ($query) {
                $query->whereNotNull('rfid_tag')->where('rfid_tag', '!=', '')
                    ->orWhereNotNull('archived_rfid_tag')->where('archived_rfid_tag', '!=', '');
            })
            ->get(['first_name', 'last_name', 'rfid_tag', 'archived_rfid_tag', 'archived_at'])
            ->mapWithKeys(function (Student $student) {
                $name = trim($student->first_name.' '.$student->last_name);

                if ($student->isArchived()) {
                    $name .= ' (archived student)';
                }

                $owners = [];

                foreach ([$student->rfid_tag, $student->archived_rfid_tag] as $tag) {
                    $normalized = strtoupper(preg_replace('/\s+/', '', (string) $tag));

                    if ($normalized !== '') {
                        $owners[$normalized] = $name;
                    }
                }

                return $owners;
            })
            ->all();

        $visitorOwners = Visitor::active()
            ->whereNotNull('rfid_tag')
            ->where('rfid_tag', '!=', '')
            ->get(['visitor_name', 'rfid_tag'])
            ->mapWithKeys(function (Visitor $visitor) {
                $tag = strtoupper(preg_replace('/\s+/', '', $visitor->rfid_tag));

                return [$tag => $visitor->visitor_name.' (temporary pass)'];
            })
            ->all();

        $studentPassOwners = StudentTemporaryPass::active()
            ->whereNotNull('rfid_tag')
            ->where('rfid_tag', '!=', '')
            ->get(['student_name', 'rfid_tag'])
            ->mapWithKeys(function (StudentTemporaryPass $pass) {
                $tag = strtoupper(preg_replace('/\s+/', '', $pass->rfid_tag));

                return [$tag => $pass->student_name.' (student temporary pass)'];
            })
            ->all();

        return $studentOwners + $studentPassOwners + $visitorOwners;
    }

    /**
     * Security, Admin and Super Admin may use the guard area.
     */
    private function authorizeGuardAccess(): void
    {
        $role = strtolower(trim((string) Auth::user()->role));

        if (! in_array($role, ['security', 'admin', 'superadmin'], true)) {
            abort(403);
        }
    }
}
