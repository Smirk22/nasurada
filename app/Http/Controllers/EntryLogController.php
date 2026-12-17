<?php

namespace App\Http\Controllers;

use App\Models\EntryLog;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use Illuminate\Http\Request;

class EntryLogController extends Controller
{
    /**
     * Number of entry logs shown per page inside the section modal.
     */
    private const LOGS_PER_PAGE = 15;

    /**
     * Display Entry Logs page
     */
    public function index()
    {
        // Build the Year > Section list from every student that exists,
        // including archived students, so their historical entry logs remain
        // reachable from the section cards.
        $sectionsByYear = Student::query()
            ->whereNotNull('section')
            ->where('section', '<>', '')
            ->select('year_level', 'section')
            ->distinct()
            ->orderBy('year_level')
            ->orderBy('section')
            ->get()
            ->groupBy('year_level')
            ->map(fn ($rows) => $rows->pluck('section')->unique()->values());

        // Always keep years 1-4 visible, in order, even when a year is empty.
        $yearLevels = collect([1, 2, 3, 4])
            ->merge($sectionsByYear->keys())
            ->unique()
            ->sort()
            ->values()
            ->mapWithKeys(fn ($year) => [
                $year => $sectionsByYear->get($year, collect()),
            ]);

        $sectionCounts = $this->countsFor();
        $sectionFlaggedCounts = $this->flaggedCountsFor();

        return view('registrar.entry-logs', [
            'yearLevels' => $yearLevels,
            'sectionCounts' => $sectionCounts,
            'sectionFlaggedCounts' => $sectionFlaggedCounts,
            'totalToday' => array_sum($sectionCounts),
        ]);
    }

    /**
     * Display temporary pass logs for both student and visitor passes.
     *
     * Student passes live in their own table. Visitor passes remain in the
     * visitors table. Both sets are joined to EntryLog by the scanned RFID tag,
     * so registrar logs always reflect the guard dashboard's scans.
     */
    public function temporaryPassLogs(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $date = $request->query('date');

        $baseQuery = EntryLog::query();

        if ($request->filled('date')) {
            $baseQuery->whereDate('date', $date);
        }

        $studentPasses = (clone $baseQuery)
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->when($search !== '', function ($query) use ($search) {
                $holderKeys = StudentTemporaryPass::holderKeysMatching($search);

                $query->where(function ($query) use ($search, $holderKeys) {
                    $query->where('pass_holder_name', 'like', '%'.$search.'%');

                    if ($holderKeys !== []) {
                        $query->orWhereIn('pass_holder_key', $holderKeys);
                    }
                });
            })
            ->with('studentTemporaryPass')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'student_page')
            ->withQueryString();

        $visitorPasses = (clone $baseQuery)
            ->where('pass_type', EntryLog::PASS_VISITOR)
            ->whereHas('visitor', function ($query) use ($search) {
                if ($search !== '') {
                    $query->where('visitor_name', 'like', '%'.$search.'%');
                }
            })
            ->with('visitor')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'visitor_page')
            ->withQueryString();

        return view('registrar.temporary-pass-logs', compact(
            'studentPasses',
            'visitorPasses',
            'search',
            'date'
        ));
    }

    /**
     * Get entry logs by section (API endpoint for AJAX).
     * Optionally narrowed down by year level and date.
     */
    public function getBySection(Request $request, $section)
    {
        $date = $this->resolveDate($request);

        $query = EntryLog::query()
            ->whereHas('student', function ($query) use ($request, $section) {
                $query->where('section', $section);

                if ($request->filled('year')) {
                    $query->where('year_level', $request->input('year'));
                }
            })
            ->with('student')
            ->orderByDesc('date')
            ->orderByDesc('time_in')
            ->orderByDesc('id');

        if ($request->filled('date')) {
            $query->whereDate('date', $date);
        }

        if ($request->boolean('flagged')) {
            $query->where('photo_mismatch_flagged', true);
        }

        return response()->json($query->paginate(self::LOGS_PER_PAGE));
    }

    /**
     * Get every entry log for one student, looked up by student number.
     * An exact match wins; a unique partial match is accepted as well.
     */
    public function getByStudentNumber(Request $request)
    {
        $number = strtoupper((string) preg_replace('/[\s-]+/', '', trim((string) $request->input('student_number'))));

        if ($number === '') {
            return response()->json(['error' => 'Enter a student number.'], 422);
        }

        $student = Student::query()->where('student_number', $number)->first();

        if (! $student) {
            $matches = Student::query()
                ->where('student_number', 'like', "%{$number}%")
                ->limit(2)
                ->get();

            if ($matches->count() === 1) {
                $student = $matches->first();
            } elseif ($matches->isEmpty()) {
                return response()->json(['error' => 'No student found with that student number.'], 404);
            } else {
                return response()->json(['error' => 'More than one student matches that number. Enter the full student number.'], 422);
            }
        }

        $query = EntryLog::query()
            ->where('student_id', $student->id)
            ->with('student:id,student_number,first_name,last_name,year_level,section')
            ->orderByDesc('date')
            ->orderByDesc('time_in')
            ->orderByDesc('id');

        if ($request->boolean('flagged')) {
            $query->where('photo_mismatch_flagged', true);
        }

        $logs = $query->paginate(self::LOGS_PER_PAGE);

        return response()->json(array_merge($logs->toArray(), [
            'student' => [
                'student_number' => $student->student_number,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
            ],
        ]));
    }

    /**
     * Verified entry counts for the selected date (today by default),
     * grouped by "year|section". Polled by the Entry Logs page.
     */
    public function summary(Request $request)
    {
        $date = $this->resolveDate($request);
        $counts = $this->countsFor($date);
        $flaggedCounts = $this->flaggedCountsFor($date);

        return response()->json([
            'counts' => (object) $counts,
            'flagged_counts' => (object) $flaggedCounts,
            'total' => array_sum($counts),
            'date' => $date,
            'is_today' => $date === today()->toDateString(),
        ]);
    }

    /**
     * Count of students who entered on $date, keyed by "year|section".
     *
     * @return array<string, int>
     */
    private function countsFor(?string $date = null): array
    {
        return EntryLog::query()
            ->whereDate('date', $date ?? today()->toDateString())
            ->where('status', 'granted')
            ->with('student:id,year_level,section')
            ->get()
            ->filter(fn ($log) => $log->student !== null)
            ->groupBy(fn ($log) => $log->student->year_level.'|'.$log->student->section)
            ->map(fn ($logs) => $logs->count())
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function flaggedCountsFor(?string $date = null): array
    {
        return EntryLog::query()
            ->whereDate('date', $date ?? today()->toDateString())
            ->where('photo_mismatch_flagged', true)
            ->with('student:id,year_level,section')
            ->get()
            ->filter(fn ($log) => $log->student !== null)
            ->groupBy(fn ($log) => $log->student->year_level.'|'.$log->student->section)
            ->map(fn ($logs) => $logs->count())
            ->all();
    }

    /**
     * Resolve a safe Y-m-d date from the request, falling back to today.
     */
    private function resolveDate(Request $request): string
    {
        $date = $request->input('date');

        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $year = (int) substr($date, 0, 4);
            $month = (int) substr($date, 5, 2);
            $day = (int) substr($date, 8, 2);

            if (checkdate($month, $day, $year)) {
                return $date;
            }
        }

        return today()->toDateString();
    }

    /**
     * Flag a student entry log as photo mismatch (guard/registrar/admin/security).
     */
    public function flagPhotoMismatch(Request $request, EntryLog $entryLog)
    {
        if (! $entryLog->student_id) {
            return response()->json(['error' => 'Only student entry logs can be flagged.'], 422);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        $reason = trim((string) ($validated['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Tapped but did not match the person on the RFID/photo.';
        }

        $entryLog->update([
            'photo_mismatch_flagged' => true,
            'photo_mismatch_reason' => $reason,
            'photo_mismatch_flagged_at' => now(),
        ]);

        return response()->json([
            'message' => 'Entry flagged as photo mismatch.',
            'log' => $entryLog->fresh(),
        ]);
    }

    /**
     * Store a new entry log (when RFID is scanned)
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'rfid_tag' => 'required|string',
        ]);

        $student = Student::notArchived()->where('rfid_tag', $validated['rfid_tag'])->first();

        if (! $student) {
            return response()->json(['error' => 'Invalid RFID tag'], 404);
        }

        // Check if student has entry log for today
        $today = today();
        $log = EntryLog::where('student_id', $student->id)
            ->where('date', $today)
            ->first();

        if (! $log) {
            // Create new entry (Time In)
            $log = EntryLog::create([
                'student_id' => $student->id,
                'date' => $today,
                'time_in' => now()->format('H:i:s'),
                'status' => 'granted',
            ]);
        } else {
            // Update existing entry (Time Out)
            $log->update(['time_out' => now()->format('H:i:s')]);
        }

        return response()->json(['message' => 'Entry logged successfully', 'log' => $log]);
    }
}
