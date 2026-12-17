<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\EntryLog;
use App\Models\Student;
use App\Models\StudentTemporaryPass;
use App\Models\User;
use App\Models\Visitor;
use App\Support\StudentSectionCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    /** Roles the Admin dashboard is allowed to see and manage. */
    private const MANAGEABLE_ROLES = ['Registrar', 'Security'];

    public function dashboard(Request $request)
    {
        $totalUsers = User::count();
        $adminCount = User::where('role', 'Admin')->count();
        $registrarCount = User::where('role', 'Registrar')->count();
        $guardCount = User::where('role', 'Security')->count();
        $totalStudents = Student::notArchived()->count();
        $invalidRfidScans = EntryLog::whereDate('date', today())
            ->whereIn('status', ['denied', 'unknown', 'expired'])
            ->count();

        $studentsWithRfid = Student::notArchived()->whereNotNull('rfid_tag')
            ->where('rfid_tag', '!=', '')
            ->count();
        $studentsWithoutRfid = $totalStudents - $studentsWithRfid;

        $validScans = EntryLog::where('status', 'granted')->count();
        $invalidScans = EntryLog::whereIn('status', ['denied', 'unknown', 'expired'])->count();

        $users = User::query()
            ->whereRaw("LOWER(COALESCE(role, '')) <> ?", ['superadmin'])
            ->orderBy('role')
            ->orderBy('name')
            ->get();
        // The admin monitor covers staff activity only; Super Admin actions
        // stay in the Super Admin audit log.
        $activityQuery = ActivityLog::withoutAccessActions()
            ->whereRaw("LOWER(COALESCE(role, '')) <> ?", ['superadmin']);

        if ($search = trim((string) $request->input('q', ''))) {
            $activityQuery->where(function ($query) use ($search) {
                $query->where('user_name', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%");
            });
        }

        if ($role = (string) $request->input('role', '')) {
            $activityQuery->where('role', $role);
        }

        // Keep the tab anchor and active filters when moving between pages.
        $activities = $activityQuery->latest()->paginate(10)->withQueryString()->fragment('activity');

        // Analytics (last 7 days granted entries per day)
        $analyticsLabels = [];
        $analyticsData = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $analyticsLabels[] = now()->subDays($i)->format('M d');
            $analyticsData[] = EntryLog::whereDate('date', $d)->where('status', 'granted')->count();
        }
        $todayStatusCounts = [
            'granted' => EntryLog::whereDate('date', today())->where('status', 'granted')->count(),
            'denied' => EntryLog::whereDate('date', today())->where('status', 'denied')->count(),
            'unknown' => EntryLog::whereDate('date', today())->where('status', 'unknown')->count(),
            'expired' => EntryLog::whereDate('date', today())->where('status', 'expired')->count(),
        ];

        $entryLogsSectionsByYearSemester = StudentSectionCatalog::byYearSemester();
        $entryLogsSections = collect($entryLogsSectionsByYearSemester)
            ->flatten(2)
            ->unique()
            ->values()
            ->all();

        $actorIsSuperAdmin = $this->isSuperAdminActor();

        return view('adashboard', compact(
            'totalUsers',
            'adminCount',
            'registrarCount',
            'guardCount',
            'totalStudents',
            'invalidRfidScans',
            'studentsWithRfid',
            'studentsWithoutRfid',
            'validScans',
            'invalidScans',
            'users',
            'activities',
            'analyticsLabels',
            'analyticsData',
            'todayStatusCounts',
            'entryLogsSectionsByYearSemester',
            'entryLogsSections',
            'actorIsSuperAdmin'
        ));
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|unique:accounts,username',
            'email' => 'required|email|unique:accounts,email',
            'password' => ['required', 'string', Password::default()],
            'role' => ['required', Rule::in($this->manageableRoles())],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        User::create($validated);

        ActivityLog::create([
            'user_name' => auth()->user()->username ?? 'Admin',
            'role' => 'Admin',
            'action' => 'Created User Account',
            'details' => "Added user '{$validated['username']}' with role '{$validated['role']}'",
        ]);

        return redirect()->back()->with('success', 'New staff user account created!');
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|unique:accounts,username,'.$user->id,
            'email' => 'required|email|unique:accounts,email,'.$user->id,
            'role' => ['required', Rule::in($this->manageableRoles())],
        ]);

        $this->guardManagedAccount($user);

        $user->update($validated);

        ActivityLog::create([
            'user_name' => auth()->user()->username ?? 'Admin',
            'role' => 'Admin',
            'action' => 'Updated User Account',
            'details' => "Updated account settings for '{$user->username}'",
        ]);

        return redirect()->back()->with('success', 'User account updated!');
    }

    public function generateTemporaryPassword(User $user)
    {
        $this->guardManagedAccount($user);

        $temporaryPassword = Str::password(16);

        $user->forceFill([
            'password' => Hash::make($temporaryPassword),
            'temporary_password' => $temporaryPassword,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'must_reset_password' => false,
        ])->save();

        ActivityLog::create([
            'user_name' => auth()->user()->username ?? 'Admin',
            'role' => 'Admin',
            'action' => 'Generated Temporary Password',
            'details' => "Generated temporary password for '{$user->username}'",
        ]);

        return redirect()->back()->with('success', "Temporary password generated for {$user->email}. It is shown in the Temp Password column.");
    }

    public function destroyUser(User $user)
    {
        $this->guardManagedAccount($user);

        $username = $user->username;
        $user->delete();

        ActivityLog::create([
            'user_name' => auth()->user()->username ?? 'Admin',
            'role' => 'Admin',
            'action' => 'Deleted User Account',
            'details' => "Removed user '{$username}' from system",
        ]);

        return redirect()->back()->with('success', 'User account deleted.');
    }

    public function exportEntryLogs(Request $request): StreamedResponse
    {
        if ($request->input('year') === 'All Years') {
            $request->merge(['year' => null]);
        }

        if ($request->input('section') === 'All Sections') {
            $request->merge(['section' => null]);
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'student_number' => ['nullable', 'string', 'max:255'],
            'visitor_id' => ['nullable', 'integer', 'min:1'],
            'temporary_pass_key' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'in:1,2,3,4'],
            'section' => ['nullable', 'string', 'max:50'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $studentNumber = strtoupper(trim((string) ($validated['student_number'] ?? '')));
        $visitorId = $validated['visitor_id'] ?? null;
        $temporaryPassKey = trim((string) ($validated['temporary_pass_key'] ?? ''));
        $year = $validated['year'] ?? null;
        $section = trim((string) ($validated['section'] ?? ''));

        $query = EntryLog::query()
            ->with(['student', 'studentTemporaryPass', 'visitor'])
            ->when($search !== '', function ($query) use ($search) {
                $terms = preg_split('/[^\p{L}\p{N}]+/u', $search) ?: [];

                foreach ($terms as $term) {
                    if ($term === '') {
                        continue;
                    }

                    $holderKeys = StudentTemporaryPass::holderKeysMatching($term);

                    $query->where(function ($query) use ($term, $holderKeys) {
                        $query->where('pass_holder_name', 'like', '%'.$term.'%')
                            ->orWhereHas('student', function ($studentQuery) use ($term) {
                                $studentQuery->where('first_name', 'like', '%'.$term.'%')
                                    ->orWhere('middle_name', 'like', '%'.$term.'%')
                                    ->orWhere('last_name', 'like', '%'.$term.'%')
                                    ->orWhere('suffix', 'like', '%'.$term.'%')
                                    ->orWhere('student_number', 'like', '%'.$term.'%');
                            })
                            ->orWhere(function ($visitorLogQuery) use ($term) {
                                $visitorLogQuery->where('pass_type', EntryLog::PASS_VISITOR)
                                    ->whereHas('visitor', function ($visitorQuery) use ($term) {
                                        $visitorQuery->where('visitor_name', 'like', '%'.$term.'%')
                                            ->orWhere('id_number', 'like', '%'.$term.'%')
                                            ->orWhere('rfid_tag', 'like', '%'.$term.'%');
                                    });
                            });

                        // Temporary pass logs are matched by holder key (not by
                        // RFID tag, which is recycled between students).
                        if ($holderKeys !== []) {
                            $query->orWhereIn('pass_holder_key', $holderKeys);
                        }
                    });
                }
            })
            ->when($studentNumber !== '', function ($query) use ($studentNumber) {
                $holderKeys = StudentTemporaryPass::holderKeysMatching(null, function ($passQuery) use ($studentNumber) {
                    $passQuery->whereHas('student', fn ($studentQuery) => $studentQuery->where('student_number', $studentNumber));
                });

                $query->where(function ($query) use ($studentNumber, $holderKeys) {
                    $query->whereHas('student', fn ($studentQuery) => $studentQuery->where('student_number', $studentNumber));

                    if ($holderKeys !== []) {
                        $query->orWhereIn('pass_holder_key', $holderKeys);
                    }
                });
            })
            ->when($visitorId, function ($query) use ($visitorId) {
                $query->whereHas('visitor', fn ($visitorQuery) => $visitorQuery->whereKey($visitorId));
            })
            ->when($temporaryPassKey !== '', function ($query) use ($temporaryPassKey) {
                $query->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
                    ->where('pass_holder_key', $temporaryPassKey);
            })
            ->when($year, function ($query) use ($year) {
                $holderKeys = StudentTemporaryPass::holderKeysMatching(null, function ($passQuery) use ($year) {
                    $passQuery->whereHas('student', fn ($studentQuery) => $studentQuery->where('year_level', $year));
                });

                $query->where(function ($query) use ($year, $holderKeys) {
                    $query->whereHas('student', fn ($studentQuery) => $studentQuery->where('year_level', $year));

                    if ($holderKeys !== []) {
                        $query->orWhereIn('pass_holder_key', $holderKeys);
                    }
                });
            })
            ->when($section !== '', function ($query) use ($section) {
                $holderKeys = StudentTemporaryPass::holderKeysMatching(null, function ($passQuery) use ($section) {
                    $passQuery->whereHas('student', fn ($studentQuery) => $studentQuery->where('section', $section));
                });

                $query->where(function ($query) use ($section, $holderKeys) {
                    $query->whereHas('student', fn ($studentQuery) => $studentQuery->where('section', $section));

                    if ($holderKeys !== []) {
                        $query->orWhereIn('pass_holder_key', $holderKeys);
                    }
                });
            })
            ->orderByDesc('date')
            ->orderByDesc('time_in')
            ->orderByDesc('id');

        $count = (clone $query)->count();

        $filterParts = [];

        if ($search !== '') {
            $filterParts[] = 'name "'.$search.'"';
        }
        if ($studentNumber !== '') {
            $filterParts[] = 'student number '.$studentNumber;
        }
        if ($visitorId) {
            $filterParts[] = 'visitor #'.$visitorId;
        }
        if ($temporaryPassKey !== '') {
            $filterParts[] = 'temporary pass holder';
        }
        if ($year) {
            $filterParts[] = 'year '.$year;
        }
        if ($section !== '') {
            $filterParts[] = 'section '.$section;
        }

        $range = $filterParts === [] ? '' : ' ('.implode(', ', $filterParts).')';

        ActivityLog::log(
            'Exported Entry Logs',
            "Downloaded {$count} entry log(s) as an Excel file{$range}."
        );

        $filename = 'entry_logs_'.now()->format('Ymd_His').'.xls';

        return response()->streamDownload(function () use ($query) {
            $escape = static function (string|int|float|null $value): string {
                return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
            };

            echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
            echo '<table border="1"><thead><tr>';

            foreach ([
                'Student No',
                'Name',
                'Year',
                'Section',
                'Time In',
                'Time Out',
                'Status',
                'Date',
                'Reason for access denied',
            ] as $heading) {
                echo '<th>'.$escape($heading).'</th>';
            }

            echo '</tr></thead><tbody>';

            $query->chunk(500, function ($logs) use ($escape) {
                foreach ($logs as $log) {
                    $student = $log->student;
                    $studentPass = $log->pass_type === EntryLog::PASS_STUDENT_TEMPORARY ? $log->studentTemporaryPass : null;
                    $visitor = $log->pass_type === EntryLog::PASS_VISITOR ? $log->visitor : null;

                    $name = $student
                        ? trim($student->first_name.' '.$student->last_name)
                        : (string) ($log->pass_holder_name ?? $studentPass?->student_name ?? $visitor?->visitor_name ?? '');

                    echo '<tr>';
                    echo '<td style="mso-number-format:\@">'.$escape($student?->student_number).'</td>';
                    echo '<td>'.$escape($name).'</td>';
                    echo '<td>'.$escape($student?->year_level).'</td>';
                    echo '<td>'.$escape($student?->section).'</td>';
                    echo '<td>'.$escape($this->formatManilaTime($log->time_in)).'</td>';
                    echo '<td>'.$escape($this->formatManilaTime($log->time_out)).'</td>';
                    echo '<td>'.$escape($log->status).'</td>';
                    echo '<td>'.$escape($log->date).'</td>';
                    echo '<td>'.$escape($log->reason ?: 'N/A').'</td>';
                    echo '</tr>';
                }
            });

            echo '</tbody></table>';
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Search students, visitors, and student temporary-pass holders for the
     * Export Entry Logs picker.
     */
    public function entryLogSearch(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $year = trim((string) $request->query('year', ''));
        $section = trim((string) $request->query('section', ''));

        $yearFilter = $year !== '' && $year !== 'All Years';
        $sectionFilter = $section !== '' && $section !== 'All Sections';

        if ($search === '' && ! $yearFilter && ! $sectionFilter) {
            return response()->json([
                'students' => [],
                'visitors' => [],
                'temporary_passes' => [],
            ]);
        }

        $terms = preg_split('/[^\p{L}\p{N}]+/u', $search) ?: [];

        $studentQuery = Student::query();

        foreach ($terms as $term) {
            if ($term === '') {
                continue;
            }

            $studentQuery->where(function ($query) use ($term) {
                $query->where('first_name', 'like', '%'.$term.'%')
                    ->orWhere('middle_name', 'like', '%'.$term.'%')
                    ->orWhere('last_name', 'like', '%'.$term.'%')
                    ->orWhere('suffix', 'like', '%'.$term.'%')
                    ->orWhere('student_number', 'like', '%'.$term.'%');
            });
        }

        if ($yearFilter) {
            $studentQuery->where('year_level', $year);
        }

        if ($sectionFilter) {
            $studentQuery->where('section', $section);
        }

        $students = $studentQuery
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->limit(10)
            ->get()
            ->map(function (Student $student) {
                $details = array_filter([
                    $student->student_number,
                    $student->course,
                    $student->year_level ? 'Year '.$student->year_level : null,
                    $student->section,
                    $student->isArchived() ? 'Archived' : $student->status,
                ]);

                return [
                    'type' => 'student',
                    'student_number' => $student->student_number,
                    'name' => trim((string) $student->full_name) ?: 'Unnamed student',
                    'details' => implode(' · ', $details),
                    'photo_url' => $student->photo
                        ? asset('storage/'.ltrim($student->photo, '/'))
                        : null,
                    'initials' => $this->initialsForName($student->full_name),
                ];
            })
            ->all();

        $visitors = [];

        if (! $yearFilter && ! $sectionFilter) {
            $visitorQuery = Visitor::query();

            foreach ($terms as $term) {
                if ($term === '') {
                    continue;
                }

                $visitorQuery->where(function ($query) use ($term) {
                    $query->where('visitor_name', 'like', '%'.$term.'%')
                        ->orWhere('id_number', 'like', '%'.$term.'%')
                        ->orWhere('rfid_tag', 'like', '%'.$term.'%');
                });
            }

            $visitors = $visitorQuery
                ->orderBy('visitor_name')
                ->limit(10)
                ->get()
                ->map(function (Visitor $visitor) {
                    $details = array_filter([
                        'Visitor',
                        $visitor->id_number ? 'ID '.$visitor->id_number : null,
                        $visitor->rfid_tag ? 'RFID '.$visitor->rfid_tag : null,
                        $visitor->isActive() ? 'Active' : 'Removed',
                    ]);

                    return [
                        'type' => 'visitor',
                        'visitor_id' => $visitor->id,
                        'name' => $visitor->visitor_name ?: 'Unnamed visitor',
                        'details' => implode(' · ', $details),
                        'photo_url' => null,
                        'initials' => $this->initialsForName($visitor->visitor_name),
                    ];
                })
                ->all();
        }

        $passQuery = StudentTemporaryPass::query()->with('student');

        foreach ($terms as $term) {
            if ($term === '') {
                continue;
            }

            $passQuery->where(function ($query) use ($term) {
                $query->where('student_name', 'like', '%'.$term.'%')
                    ->orWhere('id_number', 'like', '%'.$term.'%')
                    ->orWhere('rfid_tag', 'like', '%'.$term.'%')
                    ->orWhereHas('student', function ($studentQuery) use ($term) {
                        $studentQuery->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('middle_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('suffix', 'like', '%'.$term.'%')
                            ->orWhere('student_number', 'like', '%'.$term.'%');
                    });
            });
        }

        if ($yearFilter || $sectionFilter) {
            $passQuery->whereHas('student', function ($studentQuery) use ($yearFilter, $year, $sectionFilter, $section) {
                if ($yearFilter) {
                    $studentQuery->where('year_level', $year);
                }

                if ($sectionFilter) {
                    $studentQuery->where('section', $section);
                }
            });
        }

        $seenKeys = [];
        $temporaryPasses = [];

        foreach ($passQuery->orderByDesc('registered_at')->orderByDesc('id')->limit(50)->get() as $pass) {
            $key = $pass->holderKey();

            if ($key === '' || isset($seenKeys[$key])) {
                continue;
            }

            $seenKeys[$key] = true;
            $name = $pass->student?->full_name ?: ($pass->student_name ?: 'Unnamed pass holder');
            $details = array_filter([
                $pass->student?->student_number,
                'Temporary Pass',
                $pass->id_number ? 'ID '.$pass->id_number : null,
                $pass->rfid_tag ? 'RFID '.$pass->rfid_tag : null,
                $pass->isActive() ? 'Active' : 'Removed',
            ]);

            $temporaryPasses[] = [
                'type' => 'temporary_pass',
                'temporary_pass_key' => $key,
                'name' => $name,
                'details' => implode(' · ', $details),
                'photo_url' => $pass->student?->photo
                    ? asset('storage/'.ltrim($pass->student->photo, '/'))
                    : null,
                'initials' => $this->initialsForName($name),
            ];

            if (count($temporaryPasses) >= 10) {
                break;
            }
        }

        return response()->json([
            'students' => $students,
            'visitors' => $visitors,
            'temporary_passes' => $temporaryPasses,
        ]);
    }

    public function exportSummaryReport(): StreamedResponse
    {
        $generatedAt = now();
        $totalStudents = Student::notArchived()->count();
        $studentsWithRfid = Student::notArchived()->whereNotNull('rfid_tag')
            ->where('rfid_tag', '!=', '')
            ->count();
        $todayStatusCounts = [
            'granted' => EntryLog::whereDate('date', today())->where('status', 'granted')->count(),
            'denied' => EntryLog::whereDate('date', today())->where('status', 'denied')->count(),
            'unknown' => EntryLog::whereDate('date', today())->where('status', 'unknown')->count(),
            'expired' => EntryLog::whereDate('date', today())->where('status', 'expired')->count(),
        ];

        // Build the report rows the same way as the registrar's student
        // reports export: single-cell rows are section headings, and the
        // result is written as an Excel-compatible HTML table (.xls).
        $rows = [
            ['IETI SEVS - SUMMARY REPORT'],
            [],
            ['Generated At', $generatedAt->format('Y-m-d H:i:s')],
            [],
            ['Account Summary'],
            ['Account Type', 'Count'],
            ['Total Users', User::count()],
            ['Admin Accounts', User::where('role', 'Admin')->count()],
            ['Registrar Accounts', User::where('role', 'Registrar')->count()],
            ['Security Accounts', User::where('role', 'Security')->count()],
            [],
            ['Student RFID Registration'],
            ['Metric', 'Students'],
            ['Total Students', $totalStudents],
            ['With Registered RFID', $studentsWithRfid],
            ['Without Registered RFID', $totalStudents - $studentsWithRfid],
            [],
            ['Scan Summary (All Time)'],
            ['Metric', 'Scans'],
            ['Valid Scans (Granted)', EntryLog::where('status', 'granted')->count()],
            ['Invalid Scans (Denied, Unknown or Expired)', EntryLog::whereIn('status', ['denied', 'unknown', 'expired'])->count()],
            ['Note', 'Valid scans are Granted; invalid scans are Denied, Unknown or Expired.'],
            [],
        ];

        $firstDay = $generatedAt->copy()->subDays(6);
        $lastDay = $generatedAt->copy();
        $rows[] = ['Granted Scans - Last 7 Days ('.$firstDay->format('M d').' - '.$lastDay->format('M d, Y').')'];
        $rows[] = ['Date', 'Granted Scans'];

        for ($i = 6; $i >= 0; $i--) {
            $date = $generatedAt->copy()->subDays($i);
            $rows[] = [
                $date->format('M d'),
                EntryLog::whereDate('date', $date->toDateString())->where('status', 'granted')->count(),
            ];
        }

        $rows[] = [];
        $rows[] = ["Today's Scan Status (".$generatedAt->format('M d, Y').')'];
        $rows[] = ['Status', 'Scans'];

        foreach ($todayStatusCounts as $status => $count) {
            $rows[] = [ucfirst($status), $count];
        }

        $rows[] = ['Total Scans', array_sum($todayStatusCounts)];
        $rows[] = ['Invalid Scans (Denied, Unknown or Expired)', array_sum($todayStatusCounts) - $todayStatusCounts['granted']];

        ActivityLog::log(
            'Exported Summary Report',
            'Downloaded the admin summary report as an Excel file.'
        );

        return $this->streamExcelReport(
            'summary_report_'.$generatedAt->format('Ymd_His').'.xls',
            $rows
        );
    }

    /**
     * Stream an Excel-compatible HTML table using the same layout as the
     * registrar student reports export.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function streamExcelReport(string $filename, array $rows): StreamedResponse
    {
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
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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


    private function initialsForName(?string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name)) ?: []));

        if ($parts === []) {
            return '?';
        }

        $first = $parts[0];
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';

        return strtoupper(substr($first, 0, 1).substr($last, 0, 1));
    }

    /**
     * Format a stored H:i:s entry-log time as 12-hour Asia/Manila time.
     */
    private function formatManilaTime(?string $time): string
    {
        if (! $time) {
            return '';
        }

        return Carbon::createFromFormat('H:i:s', $time, config('app.timezone'))->format('g:i:s A');
    }

    private function csvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^\s*[=+\-@]/', $text) ? "'".$text : $text;
    }

    /**
     * Admin and Super Admin accounts are managed exclusively from the
     * Super Admin control center. This dashboard may only touch the roles
     * listed in MANAGEABLE_ROLES, plus Admin accounts when the signed-in
     * user is a Super Admin.
     */
    private function guardManagedAccount(User $user): void
    {
        if (! in_array($user->role, $this->manageableRoles(), true)) {
            abort(403, 'This account can only be managed from the Super Admin dashboard.');
        }
    }

    private function isSuperAdminActor(): bool
    {
        return strtolower(trim((string) (auth()->user()->role ?? ''))) === 'superadmin';
    }

    /**
     * @return array<int, string>
     */
    private function manageableRoles(): array
    {
        return $this->isSuperAdminActor()
            ? [...self::MANAGEABLE_ROLES, 'Admin']
            : self::MANAGEABLE_ROLES;
    }
}
