<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\EntryLog;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrarController extends Controller
{
    /**
     * Number of student records shown per page.
     */
    private const STUDENTS_PER_PAGE = 25;

    /**
     * Default allowed sections for each year level and semester.
     *
     * @var array<int, array<string, array<int, string>>>
     */
    private const DEFAULT_SECTIONS_BY_YEAR_SEMESTER = [
        1 => ['1st Semester' => ['S1A1', 'S1B1', 'S1C1'], '2nd Semester' => ['S2A2', 'S2B2', 'S2C2']],
        2 => ['1st Semester' => ['S3B1', 'S3C1'], '2nd Semester' => ['S4B2', 'S4C2']],
        3 => ['1st Semester' => ['S5B2', 'S5C2'], '2nd Semester' => ['S6B3', 'S6C3']],
        4 => ['1st Semester' => ['S7C3', 'S7C4'], '2nd Semester' => ['S8C3', 'S8C4']],
    ];

    private const SECTIONS_SETTING_KEY = 'student_sections_by_year_semester';

    private const LEGACY_SECTIONS_SETTING_KEY = 'student_sections_by_year';

    private const CURRENT_SEMESTER_SETTING_KEY = 'current_semester';

    private const COURSES_SETTING_KEY = 'student_courses';

    /**
     * @var array<int, string>
     */
    private const DEFAULT_COURSES = ['BSIT'];

    /**
     * @var array<string, string>
     */
    private const COURSE_LABELS = [
        'BSIT' => 'BSIT (Bachelor of Science in Information Technology)',
    ];

    /**
     * @var array<int, string>
     */
    private const SEMESTERS = ['1st Semester', '2nd Semester'];

    public function dashboard()
    {
        $totalStudents = Student::notArchived()->count();
        $sectionsByYearSemester = $this->sectionsByYearSemester();
        $sections = collect($sectionsByYearSemester)->flatten(2)->unique()->values()->all();
        $semesters = self::SEMESTERS;
        $entriesToday = EntryLog::whereDate('date', today())
            ->where('status', 'granted')
            ->count();

        // Year > Section breakdown
        $sectionBreakdown = Student::notArchived()
            ->selectRaw('year_level, section, COUNT(*) as total')
            ->whereNotNull('section')
            ->where('section', '<>', '')
            ->groupBy('year_level', 'section')
            ->orderBy('year_level')
            ->orderBy('section')
            ->get()
            ->groupBy('year_level');

        // Today's granted entries grouped by section
        $entrySummaryToday = EntryLog::query()
            ->whereDate('date', today())
            ->where('status', 'granted')
            ->with('student:id,year_level,section,archived_at')
            ->get()
            ->filter(fn ($log) => $log->student !== null && ! $log->student->isArchived())
            ->groupBy(fn ($log) => $log->student->year_level.' — '.$log->student->section)
            ->map->count()
            ->sortKeys();

        // Enrollment status overview
        $enrollmentStatus = Student::notArchived()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $archivedStudents = Student::archived()
            ->orderByDesc('archived_at')
            ->paginate(10, ['*'], 'archive_page')
            ->withQueryString();

        $archivedCount = Student::archived()->count();

        // Recent student-related activity. Super Admin and Admin accounts can
        // use the registrar pages, so keep their student-record changes here
        // too instead of hiding the action just because of who performed it.
        $recentActivities = ActivityLog::query()
            ->where(function ($q) {
                $q->where('action', 'like', '%Student%')
                    ->orWhere('action', 'End of Semester Triggered');
            })
            ->latest()
            ->paginate(5, ['*'], 'activity_page')
            ->withQueryString();

        // Students who timed in today but have not timed out yet.
        $notTimedOutToday = EntryLog::query()
            ->whereDate('date', today())
            ->where('status', 'granted')
            ->whereNotNull('time_in')
            ->whereNull('time_out')
            ->whereNotNull('student_id')
            ->whereHas('student', fn ($query) => $query->notArchived())
            ->with('student:id,student_number,first_name,last_name,year_level,section')
            ->orderByDesc('time_in')
            ->get();

        return view('rdashboard', compact(
            'totalStudents',
            'sections',
            'sectionsByYearSemester',
            'semesters',
            'entriesToday',
            'sectionBreakdown',
            'entrySummaryToday',
            'enrollmentStatus',
            'recentActivities',
            'notTimedOutToday',
            'archivedStudents',
            'archivedCount'
        ));
    }

    public function students(Request $request)
    {
        $activeSemester = $this->activeSemester();

        $students = $this->filteredStudents($request)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->paginate(self::STUDENTS_PER_PAGE)
            ->withQueryString();

        $assignedRfidOwners = Student::query()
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

        $latestStudentNumber = Student::notArchived()
            ->latest('id')
            ->value('student_number');

        $totalStudents = Student::notArchived()->count();
        $sectionsByYearSemester = $this->sectionsByYearSemester();
        $courses = $this->courseOptions();

        return view('registrar.students', compact(
            'students',
            'assignedRfidOwners',
            'latestStudentNumber',
            'totalStudents',
            'activeSemester',
            'sectionsByYearSemester',
            'courses'
        ));
    }

    /**
     * Search non-archived student records for the Export Records picker.
     */
    public function exportStudentSearch(Request $request): JsonResponse
    {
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
            $this->applyStudentSearchTerms($query, $search);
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
            ->orderBy('id')
            ->limit(20)
            ->get();

        return response()->json([
            'students' => $students->map(fn (Student $student) => [
                'id' => $student->id,
                'student_number' => $student->student_number,
                'name' => trim((string) $student->full_name),
                'course' => $student->course,
                'year_level' => $student->year_level,
                'semester' => $student->semester,
                'section' => $student->section,
                'status' => $student->status,
                'photo_url' => $student->photo
                    ? asset('storage/'.ltrim($student->photo, '/'))
                    : null,
                'initials' => strtoupper(substr((string) $student->first_name, 0, 1).substr((string) $student->last_name, 0, 1)),
            ])->all(),
        ]);
    }

    /**
     * Download student records as an Excel-compatible file for offline use.
     */
    public function exportStudents(Request $request): StreamedResponse
    {
        $query = $this->filteredStudents($request)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id');

        $count = (clone $query)->count();

        ActivityLog::log(
            'Exported Student Records',
            "Downloaded {$count} student record(s) as an Excel file."
        );

        $filename = 'student_records_'.now()->format('Ymd_His').'.xls';

        return response()->streamDownload(function () use ($query) {
            $escape = static function (string|int|float|null $value): string {
                return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
            };

            echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
            echo '<table border="1"><thead><tr>';

            foreach ([
                'Student Number',
                'Full Name',
                'Course',
                'Year Level',
                'Semester',
                'Section',
                'RFID Tag',
                'Status',
            ] as $heading) {
                echo '<th>'.$escape($heading).'</th>';
            }

            echo '</tr></thead><tbody>';

            $query->chunk(500, function ($students) use ($escape) {
                foreach ($students as $student) {
                    echo '<tr>';
                    echo '<td style="mso-number-format:\@">'.$escape($student->student_number).'</td>';
                    echo '<td>'.$escape($student->full_name).'</td>';
                    echo '<td>'.$escape($student->course).'</td>';
                    echo '<td>'.$escape($student->year_level).'</td>';
                    echo '<td>'.$escape($student->semester).'</td>';
                    echo '<td>'.$escape($student->section).'</td>';
                    echo '<td style="mso-number-format:\@">'.$escape($student->rfid_tag).'</td>';
                    echo '<td>'.$escape($student->status).'</td>';
                    echo '</tr>';
                }
            });

            echo '</tbody></table>';
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    /**
     * Download a summary report of the student records as an Excel-compatible
     * file, honouring the section filter. The report keeps its own summary
     * content (enrollment, sections, and RFID/card totals) rather than
     * duplicating the full student records export.
     */
    public function exportReports(Request $request): StreamedResponse
    {
        $generatedAt = now();

        $query = $this->filteredStudents($request);

        $scopeParts = [];

        if ($request->filled('search')) {
            $scopeParts[] = 'Name: '.trim((string) $request->input('search'));
        }

        if ($request->filled('student_number')) {
            $scopeParts[] = 'Student #: '.strtoupper(trim((string) $request->input('student_number')));
        }

        if ($request->filled('year') && $request->input('year') !== 'All Years') {
            $scopeParts[] = 'Year '.$request->input('year');
        }

        if ($request->filled('section') && $request->input('section') !== 'All Sections') {
            $scopeParts[] = 'Section '.$request->input('section');
        }

        $scope = $scopeParts === [] ? 'All Sections' : implode(' • ', $scopeParts);

        $totalStudents = (clone $query)->count();
        $confirmedStudents = (clone $query)->where('enrollment_confirmed', true)->count();
        $studentsWithRfid = (clone $query)
            ->whereNotNull('rfid_tag')
            ->where('rfid_tag', '!=', '')
            ->count();

        $statusCounts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $sectionBreakdown = (clone $query)
            ->selectRaw('year_level, section, COUNT(*) as total')
            ->whereNotNull('section')
            ->where('section', '<>', '')
            ->groupBy('year_level', 'section')
            ->orderBy('year_level')
            ->orderBy('section')
            ->get();

        $cardTypeCounts = (clone $query)
            ->selectRaw('card_type, COUNT(*) as total')
            ->groupBy('card_type')
            ->pluck('total', 'card_type');

        $rows = [
            ['IETI SEVS - STUDENT REPORTS'],
            [],
            ['Generated At', $generatedAt->format('Y-m-d H:i:s')],
            ['Scope', $scope],
            [],
            ['Enrollment Summary'],
            ['Metric', 'Students'],
            ['Total Students', $totalStudents],
            ['Enrollment Confirmed', $confirmedStudents],
            ['Enrollment Not Confirmed', $totalStudents - $confirmedStudents],
        ];

        foreach ($statusCounts as $status => $count) {
            $rows[] = ['Status: '.($status ?: 'Unspecified'), $count];
        }

        $rows[] = [];
        $rows[] = ['Students by Year and Section'];
        $rows[] = ['Year Level', 'Section', 'Students'];

        foreach ($sectionBreakdown as $breakdown) {
            $rows[] = [$breakdown->year_level, $breakdown->section, $breakdown->total];
        }

        $rows[] = [];
        $rows[] = ['RFID and Access Card Summary'];
        $rows[] = ['Metric', 'Students'];
        $rows[] = ['Total Students', $totalStudents];
        $rows[] = ['With Registered RFID', $studentsWithRfid];
        $rows[] = ['Without Registered RFID', $totalStudents - $studentsWithRfid];

        foreach ($cardTypeCounts as $cardType => $count) {
            $rows[] = ['Card Type: '.($cardType ?: 'Unspecified'), $count];
        }

        ActivityLog::log(
            'Exported Student Reports',
            "Downloaded the student summary report for {$scope} as an Excel file ({$totalStudents} student(s))."
        );

        $filename = 'student_reports_'.$generatedAt->format('Ymd_His').'.xls';

        return response()->streamDownload(function () use ($rows) {
            $escape = static function (string|int|float|null $value): string {
                return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
            };

            echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
            echo '<table border="1"><tbody>';

            foreach ($rows as $row) {
                if ($row === []) {
                    echo '<tr><td colspan="3"></td></tr>';

                    continue;
                }

                // A single-cell row is a section heading in the report.
                if (count($row) === 1) {
                    echo '<tr><td colspan="3" style="font-weight:bold;background-color:#e9f5ee;">'
                        .$escape($row[0]).'</td></tr>';

                    continue;
                }

                echo '<tr>';

                foreach ($row as $cell) {
                    echo '<td>'.$escape($cell).'</td>';
                }

                echo '</tr>';
            }

            echo '</tbody></table>';
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    private function streamCsv(string $filename, array $headers, iterable $rows, string $action, string $details): StreamedResponse
    {
        ActivityLog::log($action, $details);

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                throw new RuntimeException('Unable to open the CSV output stream.');
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($value) => $this->csvValue($value), $row));
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function csvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^\s*[=+\-@]/', $text) ? "'".$text : $text;
    }

    /**
     * Apply the same search and filter inputs used by the student list.
     *
     * @return Builder<Student>
     */
    private function filteredStudents(Request $request): Builder
    {
        $query = Student::notArchived();

        if ($request->filled('search')) {
            // Match each word against the name/number columns so searches such
            // as "Juan Cruz" or "MAR-87654321" find the right student.
            $this->applyStudentSearchTerms($query, (string) $request->input('search'));
        }

        if ($request->filled('student_number')) {
            $studentNumber = strtoupper(trim((string) $request->input('student_number')));

            if ($studentNumber !== '') {
                $query->where('student_number', $studentNumber);
            }
        }

        if ($request->filled('year') && $request->input('year') !== 'All Years') {
            $query->where('year_level', $request->input('year'));
        }

        if ($request->filled('section') && $request->input('section') !== 'All Sections') {
            $query->where('section', $request->input('section'));
        }

        return $query;
    }

    /**
     * Apply the shared multi-word student name/number search terms.
     *
     * @param  Builder<Student>  $query
     */
    private function applyStudentSearchTerms(Builder $query, string $search): void
    {
        $terms = preg_split('/[^\p{L}\p{N}]+/u', trim($search)) ?: [];

        foreach ($terms as $term) {
            if ($term === '') {
                continue;
            }

            $query->where(function ($q) use ($term) {
                $q->where('first_name', 'like', "%{$term}%")
                    ->orWhere('middle_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('suffix', 'like', "%{$term}%")
                    ->orWhere('student_number', 'like', "%{$term}%");
            });
        }
    }

    /**
     * Check whether a student number is already used. Called by the Add New
     * Student form so the duplicate error can stay inside the modal.
     */
    public function checkStudentNumber(Request $request): JsonResponse
    {
        $number = strtoupper(trim((string) $request->query('student_number', '')));

        if ($number === '') {
            return response()->json([
                'exists' => false,
                'message' => null,
            ]);
        }

        $exists = Student::query()
            ->where('student_number', $number)
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists ? 'This student number already exists in the system.' : null,
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'student_number' => strtoupper(trim((string) $request->input('student_number'))),
            'semester' => $this->activeSemester(),
        ]);

        $validated = $request->validate([
            // Student Number - Required, Unique, Format: MAR + numbers (e.g., MAR87654320)
            'student_number' => 'required|max:255|unique:students,student_number|regex:/^MAR\d+$/',

            // First Name - Letters only, no numbers or special characters
            'first_name' => 'required|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',

            // Middle Name - Optional, letters only
            'middle_name' => 'nullable|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',

            // Last Name - Letters only, no numbers or special characters
            'last_name' => 'required|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',

            // Suffix - Optional (Jr., Sr., III, etc.)
            'suffix' => 'nullable|string|max:20|regex:/^[a-zA-Z0-9.\s-]+$/',

            // Course - Must be one of the courses in the registrar's list
            'course' => ['required', 'string', Rule::in(array_keys($this->courseOptions()))],

            // Year Level - Only 1, 2, 3, or 4
            'year_level' => 'required|integer|in:1,2,3,4',

            // Semester - 1st or 2nd
            'semester' => ['required', 'string', Rule::in(self::SEMESTERS)],

            // Section - Must match the selected year level and semester
            'section' => ['required', 'string', Rule::in($this->sectionsForYearSemester($request->input('year_level'), $request->input('semester')))],

            // Phone Number - Required, Philippine mobile number (e.g., 09171234567 or +639171234567)
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^(?:\+?63|0)9\d{9}$/'],

            // RFID Tag - Required, unique
            'rfid_tag' => 'required|string|unique:students,rfid_tag',

            // Photo - Required, JPG/JPEG/PNG/WebP up to 2 MB
            'photo' => 'required|file|max:2048',
        ], [
            'student_number.regex' => 'Student Number must start with MAR followed by numbers (e.g., MAR87654320)',
            'student_number.unique' => 'This student number already exists in the system.',
            'first_name.regex' => 'First Name can only contain letters, spaces, hyphens, and apostrophes.',
            'middle_name.regex' => 'Middle Name can only contain letters, spaces, hyphens, and apostrophes.',
            'last_name.regex' => 'Last Name can only contain letters, spaces, hyphens, and apostrophes.',
            'suffix.regex' => 'Suffix may contain letters, numbers, spaces, dots, and hyphens only.',
            'course.in' => 'Select a valid course.',
            'year_level.in' => 'Year Level must be between 1st and 4th year.',
            'semester.required' => 'Semester is required.',
            'semester.in' => 'Semester must be 1st Semester or 2nd Semester.',
            'section.in' => 'Selected section is not valid for the chosen year level and semester.',
            'phone_number.required' => 'Phone Number is required.',
            'phone_number.regex' => 'Phone Number must be a valid PH mobile number (e.g., 09171234567 or +639171234567).',
            'rfid_tag.required' => 'RFID Tag is required. Scan a tag to assign it.',
            'rfid_tag.unique' => 'This RFID tag is already assigned to another student.',
            'photo.required' => 'A student photo is required before registering.',
            'photo.file' => 'The uploaded photo is not a valid file.',
            'photo.max' => 'The photo must not be larger than 2 MB.',
        ]);

        $rfidTag = strtoupper(preg_replace('/\s+/', '', (string) $validated['rfid_tag']));

        if (Student::archived()
            ->whereRaw("UPPER(REPLACE(archived_rfid_tag, ' ', '')) = ?", [$rfidTag])
            ->exists()) {
            return redirect()->back()->withInput()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an archived student.',
            ]);
        }

        $file = $request->file('photo');
        $extension = strtolower($file->getClientOriginalExtension());
        $imageInfo = @getimagesize($file->getRealPath());

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) || ! $imageInfo) {
            return redirect()->back()->withInput()->withErrors([
                'photo' => 'The photo must be a valid JPG, JPEG, PNG, or WebP image.',
            ]);
        }

        $photoHash = hash_file('sha256', $file->getRealPath());

        if ($photoHash === false) {
            return redirect()->back()->withInput()->withErrors([
                'photo' => 'The uploaded photo could not be read. Please choose another image.',
            ]);
        }

        if (Student::query()->where('photo_hash', $photoHash)->exists()) {
            return redirect()->back()->withInput()->withErrors([
                'photo' => 'This photo is already used by another student record.',
            ]);
        }

        $filename = Str::random(40).'.'.$extension;
        Storage::disk('public')->putFileAs('student-photos', $file, $filename);

        unset($validated['photo']);
        $validated['photo'] = 'student-photos/'.$filename;
        $validated['photo_hash'] = $photoHash;
        $validated['status'] = 'Enrolled';
        $validated['school_year'] = Student::currentSchoolYear();
        $validated['enrollment_confirmed'] = true;

        $student = Student::create($validated);

        ActivityLog::log(
            'Added Student Record',
            "Added student {$student->first_name} {$student->last_name} ({$student->student_number})"
        );

        return redirect()->back()->with('success', 'Student added successfully!');
    }

    public function update(Request $request, Student $student)
    {
        if ($student->isArchived()) {
            return redirect()
                ->route('registrar.students')
                ->with('success', 'Archived students cannot be edited. Restore the record first.');
        }

        $request->merge([
            'student_number' => strtoupper(trim((string) $request->input('student_number'))),
            'semester' => $this->activeSemester(),
        ]);

        $validated = $request->validate([
            'student_number' => 'required|max:255|unique:students,student_number,'.$student->id.'|regex:/^MAR\d+$/',
            'first_name' => 'required|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',
            'middle_name' => 'nullable|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',
            'last_name' => 'required|string|max:255|regex:/^[a-zA-Z\s\'-]+$/',
            'suffix' => 'nullable|string|max:20|regex:/^[a-zA-Z0-9.\s-]+$/',
            'course' => ['required', 'string', Rule::in(array_keys($this->courseOptions()))],
            'year_level' => 'required|integer|in:1,2,3,4',
            'semester' => ['required', 'string', Rule::in(self::SEMESTERS)],
            'section' => ['required', 'string', Rule::in($this->sectionsForYearSemester($request->input('year_level'), $request->input('semester')))],
            'phone_number' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+?63|0)9\d{9}$/'],
            'rfid_tag' => 'nullable|string|unique:students,rfid_tag,'.$student->id,
            'status' => 'required|string',
        ], [
            'student_number.regex' => 'Student Number must start with MAR followed by numbers (e.g., MAR87654320)',
            'student_number.unique' => 'This student number already exists in the system.',
            'first_name.regex' => 'First Name can only contain letters, spaces, hyphens, and apostrophes.',
            'middle_name.regex' => 'Middle Name can only contain letters, spaces, hyphens, and apostrophes.',
            'last_name.regex' => 'Last Name can only contain letters, spaces, hyphens, and apostrophes.',
            'suffix.regex' => 'Suffix may contain letters, numbers, spaces, dots, and hyphens only.',
            'course.in' => 'Select a valid course.',
            'year_level.in' => 'Year Level must be between 1st and 4th year.',
            'semester.required' => 'Semester is required.',
            'semester.in' => 'Semester must be 1st Semester or 2nd Semester.',
            'section.in' => 'Selected section is not valid for the chosen year level and semester.',
            'phone_number.regex' => 'Phone Number must be a valid PH mobile number (e.g., 09171234567 or +639171234567).',
            'rfid_tag.unique' => 'This RFID tag is already assigned to another student.',
        ]);

        $rfidTag = strtoupper(preg_replace('/\s+/', '', (string) ($validated['rfid_tag'] ?? '')));

        if ($rfidTag !== '' && Student::archived()
            ->whereKeyNot($student->id)
            ->whereRaw("UPPER(REPLACE(archived_rfid_tag, ' ', '')) = ?", [$rfidTag])
            ->exists()) {
            return redirect()->back()->withErrors([
                'rfid_tag' => 'This RFID tag is already assigned to an archived student.',
            ]);
        }

        $student->update($validated);

        ActivityLog::log(
            'Updated Student Record',
            "Updated record for {$student->first_name} {$student->last_name} ({$student->student_number}) - Status: {$student->status}"
        );

        return redirect()->back()->with('success', 'Student record updated!');
    }

    public function updatePhoto(Request $request, Student $student): RedirectResponse
    {
        if ($student->isArchived()) {
            return redirect()
                ->route('registrar.students')
                ->with('success', 'Archived students cannot be edited. Restore the record first.');
        }

        $request->validate([
            'photo' => 'required|file|max:2048',
        ], [
            'photo.required' => 'Please choose a photo to upload.',
            'photo.file' => 'The uploaded photo is not a valid file.',
            'photo.max' => 'The photo must not be larger than 2 MB.',
        ]);

        $file = $request->file('photo');
        $extension = strtolower($file->getClientOriginalExtension());
        $imageInfo = @getimagesize($file->getRealPath());

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) || ! $imageInfo) {
            return redirect()->back()->withErrors([
                'photo' => 'The photo must be a valid JPG, JPEG, PNG, or WebP image.',
            ]);
        }

        $photoHash = hash_file('sha256', $file->getRealPath());

        if ($photoHash === false) {
            return redirect()->back()->withErrors([
                'photo' => 'The uploaded photo could not be read. Please choose another image.',
            ]);
        }

        if (Student::query()
            ->where('photo_hash', $photoHash)
            ->whereKeyNot($student->id)
            ->exists()) {
            return redirect()->back()->withErrors([
                'photo' => 'This photo is already used by another student record.',
            ]);
        }

        $directory = storage_path('app/public/student-photos');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if ($student->photo) {
            $oldPath = storage_path('app/public/'.$student->photo);

            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $filename = Str::random(40).'.'.$extension;

        $file->move($directory, $filename);

        $student->update([
            'photo' => 'student-photos/'.$filename,
            'photo_hash' => $photoHash,
        ]);

        ActivityLog::log(
            'Updated Student Photo',
            "Updated photo for {$student->first_name} {$student->last_name} ({$student->student_number})"
        );

        return redirect()->back()->with('success', 'Student photo updated!');
    }

    public function archive(Student $student): RedirectResponse
    {
        if ($student->isArchived()) {
            return redirect()->back()->with('success', 'This student is already archived.');
        }

        $student->update([
            'archived_at' => now(),
        ]);

        // An archived student must not keep an active temporary pass.
        StudentTemporaryPass::query()
            ->where('student_id', $student->id)
            ->whereNull('removed_at')
            ->update(['removed_at' => now()]);

        ActivityLog::log(
            'Archived Student',
            "Archived student {$student->first_name} {$student->last_name} ({$student->student_number})."
        );

        return redirect()->back()->with(
            'success',
            'Student archived. Their RFID tag remains assigned and the record is now in the Archive tab of the registrar dashboard.'
        );
    }

    public function restore(Student $student): RedirectResponse
    {
        if (! $student->isArchived()) {
            return redirect()->back()->with('success', 'This student is already active.');
        }

        $archivedTag = $student->archived_rfid_tag;
        $normalizedTag = $archivedTag ? strtoupper(preg_replace('/\s+/', '', $archivedTag)) : '';

        $tagAvailable = $normalizedTag !== ''
            && ! Student::notArchived()
                ->whereKeyNot($student->id)
                ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$normalizedTag])
                ->exists()
            && ! StudentTemporaryPass::active()
                ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$normalizedTag])
                ->exists()
            && ! Visitor::active()
                ->whereRaw("UPPER(REPLACE(rfid_tag, ' ', '')) = ?", [$normalizedTag])
                ->exists();

        $updates = [
            'archived_at' => null,
            'archived_rfid_tag' => null,
        ];

        // New archived records keep their tag in rfid_tag. Older records kept
        // it in archived_rfid_tag, so restore it only when it is still free.
        if (! $student->rfid_tag && $tagAvailable) {
            $updates['rfid_tag'] = $normalizedTag;
        }

        $student->update($updates);

        ActivityLog::log(
            'Restored Student',
            "Restored student {$student->first_name} {$student->last_name} ({$student->student_number})."
        );

        if ($student->rfid_tag) {
            $message = 'Student restored to the active student records. Their RFID tag remains assigned.';
        } elseif ($normalizedTag !== '' && ! $tagAvailable) {
            $message = 'Student restored to the active student records, but their archived RFID tag is already in use. Assign a new tag if needed.';
        } else {
            $message = 'Student restored to the active student records.';
        }

        return redirect()
            ->to(route('rdashboard').'#archived-students')
            ->with('success', $message);
    }

    public function unenrollAll()
    {
        $endedSemester = $this->activeSemester();
        $nextSemester = $endedSemester === self::SEMESTERS[0] ? self::SEMESTERS[1] : self::SEMESTERS[0];

        Student::notArchived()->update([
            'status' => 'Unenrolled',
        ]);

        Setting::put(self::CURRENT_SEMESTER_SETTING_KEY, $nextSemester);

        ActivityLog::log(
            'End of Semester Triggered',
            "Ended the {$endedSemester}. Unenrolled all active students. RFID tags remain linked to their owners. Next semester: {$nextSemester}."
        );

        return redirect()
            ->route('registrar.students')
            ->with('success', "{$endedSemester} ended. All active students are now un-enrolled, RFID tags remain linked, and {$nextSemester} is now active.");
    }

    /**
     * The current semester used by Student Records and its forms.
     */
    private function activeSemester(): string
    {
        $semester = Setting::value(self::CURRENT_SEMESTER_SETTING_KEY, self::SEMESTERS[0]);
        $semester = is_string($semester) ? $semester : '';

        return in_array($semester, self::SEMESTERS, true) ? $semester : self::SEMESTERS[0];
    }

    /**
     * @return array<int, string>
     */
    private function sectionsForYearSemester(mixed $yearLevel, mixed $semester): array
    {
        $year = (int) $yearLevel;
        $sem = is_string($semester) ? trim($semester) : '';
        $sections = $this->sectionsByYearSemester();

        return $sections[$year][$sem] ?? [];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function sectionsForYear(mixed $yearLevel): array
    {
        $year = (int) $yearLevel;
        $bySemester = $this->sectionsByYearSemester()[$year] ?? [];

        return collect($bySemester)->flatten()->unique()->values()->all();
    }

    /**
     * @return array<int, array<string, array<int, string>>>
     */
    private function sectionsByYearSemester(): array
    {
        $stored = Setting::value(self::SECTIONS_SETTING_KEY);
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;

        // Migrate legacy year-only structure (year => [sections]) into year+semester structure.
        if (! is_array($decoded)) {
            $legacy = Setting::value(self::LEGACY_SECTIONS_SETTING_KEY);
            $legacyDecoded = is_string($legacy) && $legacy !== '' ? json_decode($legacy, true) : null;
            if (is_array($legacyDecoded)) {
                $decoded = [];
                foreach (self::DEFAULT_SECTIONS_BY_YEAR_SEMESTER as $year => $defaultsBySem) {
                    $custom = $legacyDecoded[$year] ?? $legacyDecoded[(string) $year] ?? [];
                    $custom = is_array($custom) ? array_values(array_filter($custom, 'is_string')) : [];
                    $decoded[$year] = [];
                    foreach ($defaultsBySem as $sem => $defaults) {
                        $decoded[$year][$sem] = array_values(array_unique(array_merge($defaults, $custom)));
                    }
                }
            }
        }

        $sections = self::DEFAULT_SECTIONS_BY_YEAR_SEMESTER;

        if (is_array($decoded)) {
            foreach (self::DEFAULT_SECTIONS_BY_YEAR_SEMESTER as $year => $defaultsBySem) {
                $yearData = $decoded[$year] ?? $decoded[(string) $year] ?? null;
                $sections[$year] = [];

                foreach ($defaultsBySem as $sem => $defaults) {
                    $custom = [];
                    if (is_array($yearData)) {
                        // New shape: year => [semester => [sections]]
                        $candidate = $yearData[$sem] ?? null;
                        if (is_array($candidate)) {
                            $custom = $candidate;
                        } elseif (array_is_list($yearData)) {
                            // Unexpected flat list under year; treat as applying to all semesters.
                            $custom = $yearData;
                        }
                    }

                    $custom = array_values(array_filter($custom, 'is_string'));
                    $merged = array_merge($defaults, $custom);
                    $merged = array_values(array_unique(array_map(static fn ($value) => strtoupper(trim($value)), $merged)));
                    $merged = array_values(array_filter($merged, static fn ($value) => $value !== '' && preg_match('/^[A-Z0-9-]+$/', $value)));
                    $sections[$year][$sem] = $merged;
                }
            }
        }

        return $sections;
    }

    /**
     * Course codes available in the registrar's course dropdown.
     *
     * @return array<int, string>
     */
    private function courseCodes(): array
    {
        $stored = Setting::value(self::COURSES_SETTING_KEY);
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;
        $courses = is_array($decoded) ? $decoded : [];

        $courses = array_merge(self::DEFAULT_COURSES, $courses);
        $courses = array_map(static fn ($course) => strtoupper(trim((string) $course)), $courses);
        $courses = array_values(array_unique($courses));

        return array_values(array_filter(
            $courses,
            static fn (string $course) => $course !== '' && preg_match('/^[A-Z0-9 .&()\/-]+$/', $course)
        ));
    }

    /**
     * Course dropdown options keyed by course code.
     *
     * @return array<string, string>
     */
    private function courseOptions(): array
    {
        $options = [];

        foreach ($this->courseCodes() as $course) {
            $options[$course] = self::COURSE_LABELS[$course] ?? $course;
        }

        return $options;
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9 .&()\/-]+$/'],
        ], [
            'course.regex' => 'Course may contain letters, numbers, spaces, and basic punctuation only.',
        ]);

        $course = strtoupper(trim((string) preg_replace('/\s+/', ' ', $validated['course'])));
        $courses = $this->courseCodes();

        if (! in_array($course, $courses, true)) {
            $courses[] = $course;
            Setting::put(self::COURSES_SETTING_KEY, json_encode($courses));

            ActivityLog::log('Added Course', "Added course {$course}.");
        }

        return response()->json([
            'ok' => true,
            'course' => $course,
            'courses' => $this->courseOptions(),
        ]);
    }

    public function storeSection(Request $request): JsonResponse
    {
        $request->merge(['semester' => $this->activeSemester()]);

        $validated = $request->validate([
            'year_level' => 'required|integer|in:1,2,3,4',
            'semester' => ['required', 'string', Rule::in(self::SEMESTERS)],
            'section' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
        ], [
            'section.regex' => 'Section may contain letters, numbers, and hyphens only.',
            'semester.in' => 'Semester must be 1st Semester or 2nd Semester.',
        ]);

        $year = (int) $validated['year_level'];
        $semester = $validated['semester'];
        $section = strtoupper(trim($validated['section']));
        $sectionsByYearSemester = $this->sectionsByYearSemester();

        if (! isset($sectionsByYearSemester[$year][$semester])) {
            $sectionsByYearSemester[$year][$semester] = [];
        }

        if (in_array($section, $sectionsByYearSemester[$year][$semester], true)) {
            throw ValidationException::withMessages([
                'section' => "Section {$section} already exists for Year {$year} ({$semester}).",
            ]);
        }

        $sectionsByYearSemester[$year][$semester][] = $section;
        $sectionsByYearSemester[$year][$semester] = array_values(array_unique($sectionsByYearSemester[$year][$semester]));
        Setting::put(self::SECTIONS_SETTING_KEY, json_encode($sectionsByYearSemester));

        ActivityLog::log(
            'Added Section',
            "Added section {$section} to Year {$year} ({$semester})."
        );

        return response()->json([
            'ok' => true,
            'year_level' => $year,
            'semester' => $semester,
            'section' => $section,
            'sections' => array_values($sectionsByYearSemester[$year][$semester] ?? []),
            'sections_by_year_semester' => $sectionsByYearSemester,
        ]);
    }
}
