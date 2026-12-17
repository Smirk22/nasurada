<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - IETI</title>
    <script src="{{ asset('vendor/tailwind/tailwind.js') }}"></script>
    <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
    <style>
        .bg-ieti-green { background-color: #064e29; }
        .text-ieti-green { color: #064e29; }

        /* Slim scrollbars for the inner boxes (activity log) */
        .inner-scroll { scrollbar-width: thin; }
        .inner-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
        .inner-scroll::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 9999px; }

        .export-results-list {
            overflow: hidden;
            border: 1px solid #e2e8f0;
            border-radius: .75rem;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
        }
        .export-results-list.hidden { display: none; }
        .export-result-item {
            display: flex;
            width: 100%;
            align-items: center;
            gap: .75rem;
            padding: .625rem .75rem;
            text-align: left;
            transition: background-color .15s ease;
        }
        .export-result-item + .export-result-item { border-top: 1px solid #f1f5f9; }
        .export-result-item:hover { background: #f8fafc; }
        .export-result-group-label {
            padding: .5rem .75rem .35rem;
            background: #f8fafc;
            border-top: 1px solid #f1f5f9;
            font-size: .6875rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #64748b;
        }
        .export-result-group-label:first-child { border-top: 0; }
        .export-result-photo,
        .export-result-avatar {
            width: 44px;
            height: 44px;
            border-radius: 9999px;
            flex-shrink: 0;
        }
        .export-result-photo { object-fit: cover; border: 1px solid #e2e8f0; }
        .export-result-avatar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #ecfdf5;
            color: #064e29;
            font-size: .85rem;
            font-weight: 700;
        }
        .export-result-info { min-width: 0; flex: 1; display: block; }
        .export-result-name {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: .875rem;
            font-weight: 700;
            color: #1e293b;
        }
        .export-result-details {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: .75rem;
            color: #64748b;
        }
        .export-result-select {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: .375rem;
            background: #064e29;
            color: #ffffff;
            padding: .375rem .75rem;
            font-size: .75rem;
            font-weight: 700;
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        @include('partials.sidebar')

        <div class="flex-1 flex flex-col min-w-0">
            <!-- Top Header -->
            <header class="bg-white shadow px-8 py-6 border-b border-gray-200 shrink-0">
                <h1 id="adminPageTitle" class="text-3xl font-bold text-gray-800">Admin Dashboard</h1>
                <p id="adminPageSubtitle" class="text-sm text-gray-500 mt-1">System administration and staff account overview.</p>
            </header>

            <!-- Main Content -->
            <main class="flex-1 px-8 py-6 flex flex-col gap-4">

                @if(session('success'))
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-xl shadow-sm shrink-0">
                        {{ session('success') }}
                    </div>
                @endif

                @if($errors->any())
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl shadow-sm shrink-0">
                        {{ $errors->first() }}
                    </div>
                @endif

                <!-- Overview tab -->
                <div id="admin-tab-overview" class="flex flex-col gap-4">
                <!-- Summary Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 shrink-0">
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col justify-between">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Admins</span>
                        <div class="text-3xl font-extrabold text-ieti-green mt-1" data-live-region="admin-count">{{ $adminCount }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">Staff accounts</span>
                    </div>

                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col justify-between">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Registrars</span>
                        <div class="text-3xl font-extrabold text-emerald-700 mt-1" data-live-region="registrar-count">{{ $registrarCount }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">Staff accounts</span>
                    </div>

                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col justify-between">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Guards</span>
                        <div class="text-3xl font-extrabold text-teal-700 mt-1" data-live-region="guard-count">{{ $guardCount }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">Security accounts</span>
                    </div>

                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col justify-between">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Total Students</span>
                        <div class="text-3xl font-extrabold text-blue-600 mt-1" data-live-region="admin-total-students">{{ $totalStudents }}</div>
                        <span class="text-xs text-blue-600 mt-1 font-medium">Enrolled & Unenrolled</span>
                    </div>

                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col justify-between">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Invalid RFID Scans</span>
                        <div class="text-3xl font-extrabold text-red-600 mt-1" data-live-region="admin-invalid-rfid">{{ $invalidRfidScans }}</div>
                        <span class="text-xs text-red-600 mt-1 font-medium">Security Alerts Logged Today</span>
                    </div>
                </div>

                <!-- Analytics -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 shrink-0">
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col">
                        <h2 class="text-lg font-bold text-gray-800">Entries (Last 7 Days)</h2>
                        <p class="text-xs text-gray-500">Granted entries per day.</p>
                        <div class="relative h-64 mt-2">
                            <canvas id="entries7dChart"
                                    data-live-chart="entries7dChart"
                                    data-chart-labels='@json($analyticsLabels)'
                                    data-chart-data='@json($analyticsData)'></canvas>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col">
                        <h2 class="text-lg font-bold text-gray-800">Today's Scan Status</h2>
                        <p class="text-xs text-gray-500">Breakdown of scans recorded today.</p>
                        <div class="relative h-64 mt-2">
                            <canvas id="todayStatusChart"
                                    data-live-chart="todayStatusChart"
                                    data-chart-labels='{{ json_encode(['Granted', 'Denied', 'Unknown', 'Expired']) }}'
                                    data-chart-data='{{ json_encode([(int) $todayStatusCounts['granted'], (int) $todayStatusCounts['denied'], (int) $todayStatusCounts['unknown'], (int) $todayStatusCounts['expired']]) }}'></canvas>
                        </div>
                    </div>
                </div>

                <!-- RFID Insights -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 shrink-0">
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">Student RFID Registration</h2>
                            <p class="text-xs text-gray-500">Students in the records with and without a registered RFID.</p>
                        </div>
                        <div class="relative h-64 mt-2">
                            <canvas id="studentRfidChart"
                                    data-live-chart="studentRfidChart"
                                    data-chart-labels='{{ json_encode(['With Registered RFID', 'Without Registered RFID']) }}'
                                    data-chart-data='{{ json_encode([(int) $studentsWithRfid, (int) $studentsWithoutRfid]) }}'></canvas>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100 flex flex-col">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">RFID Scan Validity</h2>
                            <p class="text-xs text-gray-500">Valid versus invalid RFID scans recorded in the system.</p>
                        </div>
                        <div class="relative h-64 mt-2">
                            <canvas id="rfidScanChart"
                                    data-live-chart="rfidScanChart"
                                    data-chart-labels='{{ json_encode(['Valid Scans', 'Invalid Scans']) }}'
                                    data-chart-data='{{ json_encode([(int) $validScans, (int) $invalidScans]) }}'></canvas>
                        </div>
                    </div>
                </div>

                </div>

                <div id="admin-tab-reports" class="hidden flex flex-col gap-4">
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col shrink-0 gap-4">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">Export Entry logs</h2>
                            <p class="text-xs text-gray-500 mt-1">Download entry logs as an Excel file (.xls). All filters are optional.</p>
                        </div>
                    </div>
                    <form method="GET" action="{{ route('admin.reports.entry-logs.export') }}" class="block">
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-3">
                            <div class="md:col-span-2 xl:col-span-8">
                                <label for="entry_logs_search" class="block text-xs font-semibold text-gray-500 uppercase mb-1">Find Student / Visitor / Temporary Pass</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 105.25 5.25a7.5 7.5 0 0011.4 11.4z"></path>
                                        </svg>
                                    </span>
                                    <input type="text" name="search" id="entry_logs_search" value="{{ request('search') }}"
                                           placeholder="Search student, visitor, or temporary pass holder..."
                                           autocomplete="off"
                                           class="w-full border border-gray-300 rounded-lg py-2 pl-9 pr-3 text-sm">
                                </div>
                                <input type="hidden" name="student_number" id="entry_logs_student_number" value="{{ request('student_number') }}">
                                <input type="hidden" name="visitor_id" id="entry_logs_visitor_id" value="{{ request('visitor_id') }}">
                                <input type="hidden" name="temporary_pass_key" id="entry_logs_temporary_pass_key" value="{{ request('temporary_pass_key') }}">
                            </div>
                            <div class="xl:col-span-2">
                                <label for="entry_logs_year" class="block text-xs font-semibold text-gray-500 uppercase mb-1">Year Level</label>
                                <select name="year" id="entry_logs_year" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                    <option value="All Years" @selected((request('year') ?? 'All Years') === 'All Years')>All Years</option>
                                    @foreach([1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year', 4 => '4th Year'] as $value => $label)
                                        <option value="{{ $value }}" @selected((string) request('year') === (string) $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="xl:col-span-2">
                                <label for="entry_logs_section" class="block text-xs font-semibold text-gray-500 uppercase mb-1">Section</label>
                                <select name="section" id="entry_logs_section" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                    <option value="All Sections" @selected((request('section') ?? 'All Sections') === 'All Sections')>All Sections</option>
                                    @foreach($entryLogsSections as $section)
                                        <option value="{{ $section }}" @selected(request('section') === $section)>{{ $section }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mt-3">
                            <div class="text-xs text-gray-500" id="entry_logs_search_hint">
                                Type a name, student #, or ID # to search students, visitors, and temporary passes.
                            </div>
                            <div class="export-results-list mt-2 hidden" id="entry_logs_student_results"></div>
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="px-4 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Export Entry Logs (Excel)</button>
                        </div>
                    </form>
                </div>

                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Summary Report</h2>
                        <p class="text-xs text-gray-500 mt-1">Download an Excel summary report of account, student, RFID, and scan totals, plus the last 7 days of granted entries.</p>
                    </div>
                    <form method="GET" action="{{ route('admin.reports.summary.export') }}">
                        <button type="submit" class="px-4 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Export Reports (Excel)</button>
                    </form>
                </div>
                </div>

                <div id="admin-tab-activity" class="hidden flex flex-col gap-4">
                    <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-3">
                        <div class="flex flex-wrap justify-between items-start gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-gray-800">Activity Monitor</h2>
                                <p class="text-xs text-gray-500">Search and filter staff activity recorded across the dashboards.</p>
                            </div>
                            <span class="text-xs font-semibold text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full" data-live-region="admin-activity-total">
                                {{ $activities->total() }} Total Logs
                            </span>
                        </div>

                        <form method="GET" action="{{ route('adashboard') }}#activity" class="flex flex-wrap items-end gap-3">
                            <div class="flex-1 min-w-[200px]">
                                <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Search</label>
                                <input type="text" name="q" value="{{ request('q') }}" placeholder="User, action or details" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Role</label>
                                <select name="role" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                    <option value="">All roles</option>
                                    @foreach(['Admin', 'Registrar', 'Security'] as $role)
                                        <option value="{{ $role }}" {{ request('role') === $role ? 'selected' : '' }}>{{ $role }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="px-4 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Filter</button>
                            @if(request('q') || request('role'))
                                <a href="{{ route('adashboard') }}#activity" class="px-4 py-2 text-sm text-gray-500 hover:underline">Clear</a>
                            @endif
                        </form>

                        <div class="divide-y divide-gray-100 max-h-[32rem] overflow-y-auto pr-2 inner-scroll" data-live-region="admin-activity-list">
                            @forelse($activities as $act)
                                <div class="py-3 flex justify-between items-center text-sm">
                                    <div class="flex items-center space-x-3">
                                        <span class="font-bold text-xs px-2.5 py-1 rounded-md
                                            {{ strtolower($act->role) === 'admin' ? 'bg-purple-100 text-purple-800' : (strtolower($act->role) === 'registrar' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800') }}">
                                            {{ $act->role }}
                                        </span>
                                        <div>
                                            <p class="font-semibold text-gray-800">{{ $act->user_name }} &mdash; <span class="font-normal text-gray-600">{{ $act->action }}</span></p>
                                            <p class="text-xs text-gray-500">{{ $act->details }}</p>
                                        </div>
                                    </div>
                                    <span class="text-xs text-gray-400 font-mono whitespace-nowrap ml-4">{{ $act->created_at->diffForHumans() }}</span>
                                </div>
                            @empty
                                <p class="text-xs text-gray-400 py-6 text-center">No activity matches these filters.</p>
                            @endforelse
                        </div>

                        <div class="flex justify-center pt-3 border-t border-gray-100" data-live-region="admin-activity-pagination">
                            {{ $activities->onEachSide(1)->links() }}
                        </div>
                    </div>
                </div>

                <div id="admin-tab-users" class="hidden flex flex-col gap-4">
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col shrink-0 gap-3">
                    <div class="flex justify-between items-center shrink-0">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">User Account Management</h2>
                            <p class="text-xs text-gray-500">
                                @if ($actorIsSuperAdmin)
                                    Manage Registrar, Security Guard, and Admin accounts. Super Admin accounts are managed in the Super Admin dashboard.
                                @else
                                    Manage Registrar and Security Guard accounts. Admin and Super Admin accounts are managed in the Super Admin dashboard.
                                @endif
                            </p>
                        </div>
                        <button onclick="openModal('addUserModal')" class="bg-ieti-green hover:bg-green-800 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                            + Create Staff User
                        </button>
                    </div>
                    <div class="overflow-x-auto" data-live-region="admin-users-table">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-gray-50">
                                <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase font-semibold">
                                    <th class="p-3">Name</th>
                                    <th class="p-3">Username</th>
                                    <th class="p-3">Email</th>
                                    <th class="p-3">Assigned Role</th>
                                    <th class="p-3">Temp Password</th>
                                    <th class="p-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-sm">
                                @foreach($users as $user)
                                    <tr class="hover:bg-gray-50 transition">
                                        <td class="p-3 font-semibold text-gray-800">{{ $user->name }}</td>
                                        <td class="p-3 text-gray-600">{{ $user->username }}</td>
                                        <td class="p-3 text-gray-600">{{ $user->email }}</td>
                                        <td class="p-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $user->role === 'Admin' ? 'bg-purple-100 text-purple-800' : ($user->role === 'Registrar' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800') }}">{{ $user->role ?? 'Registrar' }}</span>
                                                @if ($user->must_reset_password)
                                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800" title="Admin must generate a temporary password to unlock this account">Locked — reset password</span>
                                                @elseif ($user->locked_until && $user->locked_until->isFuture())
                                                    <span class="px-2 py-1 text-xs font-semibold rounded-full bg-orange-100 text-orange-800">Locked until {{ $user->locked_until->format('g:i A') }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="p-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                @if ($user->role !== 'Admin' || $actorIsSuperAdmin)
                                                <button type="button" title="Generate temporary password" aria-label="Generate temporary password" onclick="openGenerateTempPasswordModal({{ $user->id }}, {{ json_encode($user->email) }}, {{ json_encode($user->username) }})" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-ieti-green hover:bg-green-800 text-white shadow-sm transition">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4" aria-hidden="true"><path fill-rule="evenodd" d="M15.75 1.5a6.75 6.75 0 0 0-6.651 7.906c.067.39-.032.717-.221.906l-6.5 6.499a3 3 0 0 0-.849 2.121v2.818h2.818a3 3 0 0 0 2.121-.85l6.499-6.5c.19-.189.517-.288.906-.22A6.75 6.75 0 1 0 15.75 1.5Zm0 3a.75.75 0 0 0 0 1.5A2.25 2.25 0 0 1 18 8.25a.75.75 0 0 0 1.5 0 3.75 3.75 0 0 0-3.75-3.75Z" clip-rule="evenodd" /></svg>
                                                </button>
                                                @endif
                                                @if ($user->temporary_password)
                                                    <code data-temp-password="{{ $user->temporary_password }}" class="temp-password-value px-2 py-1 bg-amber-50 border border-amber-200 rounded text-xs font-mono text-amber-900 select-all">{{ $user->temporary_password }}</code>
                                                    <button type="button" onclick="copyTableTempPassword(this)" class="px-2 py-1 text-xs font-semibold bg-amber-600 hover:bg-amber-700 text-white rounded">Copy</button>
                                                @else
                                                    <span class="text-xs text-gray-400">No temp password yet</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="p-3 text-center space-x-2">
                                            @if ($user->role === 'Admin' && ! $actorIsSuperAdmin)
                                                <span class="text-xs text-gray-400">Managed by Super Admin</span>
                                            @else
                                                <button onclick="editUser({{ json_encode($user) }})" class="text-blue-600 hover:text-blue-800 text-xs font-semibold">Edit Role</button>
                                                <form action="{{ route('admin.users.destroy', $user->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete this user?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-red-600 hover:text-red-800 text-xs font-semibold ml-2">Delete</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                </div>

            </main>
        </div>
    </div>

    <!-- Add User Modal -->
    <div id="addUserModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Create Staff Account</h3>
            <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-3">
                @csrf
                <input type="text" name="name" placeholder="Full Name" required class="w-full border p-2 rounded text-sm">
                <input type="text" name="username" placeholder="Username" required class="w-full border p-2 rounded text-sm">
                <input type="email" name="email" placeholder="Email Address" required class="w-full border p-2 rounded text-sm">
                <input type="password" name="password" placeholder="Password" required class="w-full border p-2 rounded text-sm">
                <p class="text-xs text-gray-500">Strong password required: at least 12 characters, with uppercase, lowercase, a number, and a symbol.</p>
                <div>
                    <label class="text-xs text-gray-500 font-semibold">Assign Role</label>
                    <select name="role" class="w-full border p-2 rounded text-sm mt-1">
                        @if ($actorIsSuperAdmin)
                            <option value="Admin">Admin</option>
                        @endif
                        <option value="Registrar">Registrar</option>
                        <option value="Security">Security Guard</option>
                    </select>
                </div>
                <div class="flex justify-end space-x-2 mt-4">
                    <button type="button" onclick="closeModal('addUserModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editUserModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Edit Staff Account</h3>
            <form id="editUserForm" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <input type="text" id="edit_user_name" name="name" placeholder="Full Name" required class="w-full border p-2 rounded text-sm">
                <input type="text" id="edit_user_username" name="username" placeholder="Username" required class="w-full border p-2 rounded text-sm">
                <input type="email" id="edit_user_email" name="email" placeholder="Email Address" required class="w-full border p-2 rounded text-sm">
                <p id="edit_user_lock_hint" class="hidden text-xs text-red-600 font-semibold">This account is locked. Use the key icon in the Temp Password column to generate a temporary password and unlock login.</p>
                <div>
                    <label class="text-xs text-gray-500 font-semibold">Assign Role</label>
                    <select id="edit_user_role" name="role" class="w-full border p-2 rounded text-sm mt-1">
                        @if ($actorIsSuperAdmin)
                            <option value="Admin">Admin</option>
                        @endif
                        <option value="Registrar">Registrar</option>
                        <option value="Security">Security Guard</option>
                    </select>
                </div>
                <div class="flex justify-end space-x-2 mt-4">
                    <button type="button" onclick="closeModal('editUserModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Update User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Generate Temporary Password Confirm Modal -->
    <div id="generateTempPasswordModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
            <div class="flex items-start gap-3 mb-4">
                <div class="flex items-center justify-center w-10 h-10 rounded-full bg-green-100 text-ieti-green shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-5 h-5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M15.75 1.5a6.75 6.75 0 0 0-6.651 7.906c.067.39-.032.717-.221.906l-6.5 6.499a3 3 0 0 0-.849 2.121v2.818h2.818a3 3 0 0 0 2.121-.85l6.499-6.5c.19-.189.517-.288.906-.22A6.75 6.75 0 1 0 15.75 1.5Zm0 3a.75.75 0 0 0 0 1.5A2.25 2.25 0 0 1 18 8.25a.75.75 0 0 0 1.5 0 3.75 3.75 0 0 0-3.75-3.75Z" clip-rule="evenodd" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Generate temporary password?</h3>
                    <p class="text-sm text-gray-600 mt-1">
                        A new strong temporary password will be created for
                        <strong id="generateTempPasswordEmail"></strong>
                        (<span id="generateTempPasswordUsernameWrap" class="hidden">(<span id="generateTempPasswordUsername"></span>)</span>.
                    </p>
                    <p class="text-xs text-gray-500 mt-2">It will appear in the Temp Password column so you can copy and give it to the user. Any previous temporary password will be replaced.</p>
                    <p class="text-xs font-semibold text-red-600 mt-2">The user's current password will stop working immediately. They must sign in with this temporary password and set a new one.</p>
                </div>
            </div>
            <form id="generateTempPasswordForm" method="POST" class="flex justify-end space-x-2 mt-4">
                @csrf
                <button type="button" onclick="closeModal('generateTempPasswordModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Generate Password</button>
            </form>
        </div>
    </div>

    <!-- Modal Scripts -->
    <script>
        function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
        function closeModal(id) { document.getElementById(id).classList.add('hidden'); }
        function markTempPasswordCopied(button) {
            const original = button.getAttribute('data-original-label') || button.textContent.trim() || 'Copy';
            button.setAttribute('data-original-label', original);
            button.textContent = 'Copied';
            setTimeout(function () { button.textContent = original; }, 1500);
        }

        function fallbackCopyText(value) {
            const textarea = document.createElement('textarea');
            textarea.value = value;
            textarea.setAttribute('readonly', '');
            textarea.style.position = 'fixed';
            textarea.style.top = '0';
            textarea.style.left = '0';
            textarea.style.width = '1px';
            textarea.style.height = '1px';
            textarea.style.padding = '0';
            textarea.style.border = 'none';
            textarea.style.outline = 'none';
            textarea.style.boxShadow = 'none';
            textarea.style.background = 'transparent';
            document.body.appendChild(textarea);
            textarea.focus();
            textarea.select();
            textarea.setSelectionRange(0, value.length);

            let copied = false;
            try {
                copied = document.execCommand('copy');
            } catch (e) {
                copied = false;
            }

            document.body.removeChild(textarea);
            return copied;
        }

        function copyTableTempPassword(button) {
            const code = button.parentElement
                ? button.parentElement.querySelector('.temp-password-value')
                : null;
            const value = (code && (code.getAttribute('data-temp-password') || code.textContent) || '').trim();

            if (!value) {
                button.textContent = 'Failed';
                setTimeout(function () { button.textContent = 'Copy'; }, 1500);
                return;
            }

            function onSuccess() { markTempPasswordCopied(button); }
            function onFail() {
                button.textContent = 'Failed';
                setTimeout(function () { button.textContent = 'Copy'; }, 1500);
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(onSuccess).catch(function () {
                    if (fallbackCopyText(value)) {
                        onSuccess();
                    } else {
                        onFail();
                    }
                });
                return;
            }

            if (fallbackCopyText(value)) {
                onSuccess();
            } else {
                onFail();
            }
        }
        function openGenerateTempPasswordModal(userId, email, username) {
            document.getElementById('generateTempPasswordForm').action = '/admin/users/' + userId + '/temporary-password';
            document.getElementById('generateTempPasswordEmail').textContent = email || '';

            const usernameWrap = document.getElementById('generateTempPasswordUsernameWrap');
            const usernameEl = document.getElementById('generateTempPasswordUsername');
            if (username) {
                usernameEl.textContent = username;
                usernameWrap.classList.remove('hidden');
            } else {
                usernameWrap.classList.add('hidden');
            }

            openModal('generateTempPasswordModal');
        }
        const actorIsSuperAdmin = @json($actorIsSuperAdmin);
        function editUser(user) {
            if (user.role === 'Admin' && ! actorIsSuperAdmin) {
                alert('Admin accounts can only be edited from the Super Admin dashboard.');
                return;
            }

            document.getElementById('editUserForm').action = '/admin/users/' + user.id;
            document.getElementById('edit_user_name').value = user.name || '';
            document.getElementById('edit_user_username').value = user.username || '';
            document.getElementById('edit_user_email').value = user.email || '';
            document.getElementById('edit_user_role').value = user.role || 'Registrar';

            const lockHint = document.getElementById('edit_user_lock_hint');
            if (user.must_reset_password) {
                lockHint.classList.remove('hidden');
            } else {
                lockHint.classList.add('hidden');
            }

            openModal('editUserModal');
        }

        function setAdminTab(tab) {
            const overview = document.getElementById('admin-tab-overview');
            const reports = document.getElementById('admin-tab-reports');
            const activity = document.getElementById('admin-tab-activity');
            const users = document.getElementById('admin-tab-users');
            const title = document.getElementById('adminPageTitle');
            const subtitle = document.getElementById('adminPageSubtitle');

            if (overview) overview.classList.toggle('hidden', tab !== 'overview');
            if (reports) reports.classList.toggle('hidden', tab !== 'reports');
            if (activity) activity.classList.toggle('hidden', tab !== 'activity');
            if (users) users.classList.toggle('hidden', tab !== 'users');

            if (title) {
                if (tab === 'reports') title.textContent = 'Reports & Exports';
                else if (tab === 'activity') title.textContent = 'Activity Monitor';
                else if (tab === 'users') title.textContent = 'User Management';
                else title.textContent = 'Admin Dashboard';
            }
            if (subtitle) {
                if (tab === 'reports') subtitle.textContent = 'Export system reports and logs.';
                else if (tab === 'activity') subtitle.textContent = 'Search and filter staff activity across the dashboards.';
                else if (tab === 'users') subtitle.textContent = 'Manage Registrar and Security Guard accounts. Admin and Super Admin accounts are managed in the Super Admin dashboard.';
                else subtitle.textContent = 'System administration and staff account overview.';
            }

            document.querySelectorAll('.admin-tab-link').forEach(function (link) {
                const active = link.getAttribute('data-admin-tab') === tab;
                link.classList.toggle('bg-green-700', active);
            });

            if (tab === 'reports') history.replaceState(null, '', '#reports');
            else if (tab === 'activity') history.replaceState(null, '', '#activity');
            else if (tab === 'users') history.replaceState(null, '', '#users');
            else history.replaceState(null, '', window.location.pathname + window.location.search);
        }

        function syncAdminTabFromHash() {
            const h = window.location.hash;
            if (h === '#reports') setAdminTab('reports');
            else if (h === '#activity') setAdminTab('activity');
            else if (h === '#users') setAdminTab('users');
            else setAdminTab('overview');
        }

        document.querySelectorAll('.admin-tab-link').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (!document.getElementById('admin-tab-overview')) return;

                const tab = link.getAttribute('data-admin-tab');
                if (tab !== 'overview' && tab !== 'reports' && tab !== 'activity' && tab !== 'users') return;

                event.preventDefault();
                if (tab === 'reports') history.pushState(null, '', '#reports');
                else if (tab === 'activity') history.pushState(null, '', '#activity');
                else if (tab === 'users') history.pushState(null, '', '#users');
                else history.pushState(null, '', window.location.pathname + window.location.search);
                setAdminTab(tab);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        window.addEventListener('hashchange', syncAdminTabFromHash);
        syncAdminTabFromHash();

        // Export Entry Logs student picker (same behavior as Export Records)
        const entryLogsSearchInput = document.getElementById('entry_logs_search');
        const entryLogsSearchHint = document.getElementById('entry_logs_search_hint');
        const entryLogsStudentResults = document.getElementById('entry_logs_student_results');
        const entryLogsStudentNumberInput = document.getElementById('entry_logs_student_number');
        const entryLogsVisitorIdInput = document.getElementById('entry_logs_visitor_id');
        const entryLogsTemporaryPassKeyInput = document.getElementById('entry_logs_temporary_pass_key');
        const entryLogsYearSelect = document.getElementById('entry_logs_year');
        const entryLogsSectionSelect = document.getElementById('entry_logs_section');
        const ENTRY_LOGS_SECTIONS_BY_YEAR_SEMESTER = @json($entryLogsSectionsByYearSemester ?? []);
        const ENTRY_LOGS_SEARCH_URL = @json(route('admin.reports.entry-logs.search'));
        let entryLogsSearchTimer = null;
        let entryLogsSearchRequestId = 0;

        function entryLogsSectionOptions() {
            const year = entryLogsYearSelect?.value || 'All Years';
            const sections = new Set();

            Object.entries(ENTRY_LOGS_SECTIONS_BY_YEAR_SEMESTER || {}).forEach(function ([yearKey, bySemester]) {
                if (year !== 'All Years' && String(yearKey) !== String(year)) {
                    return;
                }

                Object.values(bySemester || {}).forEach(function (list) {
                    (list || []).forEach(function (section) {
                        sections.add(section);
                    });
                });
            });

            return Array.from(sections).sort();
        }

        function populateEntryLogsSectionOptions(selectedSection) {
            if (!entryLogsSectionSelect) return;

            const current = selectedSection || entryLogsSectionSelect.value;
            const sections = entryLogsSectionOptions();

            entryLogsSectionSelect.innerHTML = '';

            const allOption = document.createElement('option');
            allOption.value = 'All Sections';
            allOption.textContent = 'All Sections';
            entryLogsSectionSelect.appendChild(allOption);

            sections.forEach(function (section) {
                const option = document.createElement('option');
                option.value = section;
                option.textContent = section;
                entryLogsSectionSelect.appendChild(option);
            });

            entryLogsSectionSelect.value = current && sections.includes(current) ? current : 'All Sections';
        }

        function setEntryLogsSearchHint(message, type) {
            if (!entryLogsSearchHint) return;

            entryLogsSearchHint.textContent = message;
            entryLogsSearchHint.className = type === 'error'
                ? 'text-xs text-red-600'
                : (type === 'selected' ? 'text-xs font-semibold text-green-700' : 'text-xs text-gray-500');
        }

        function makeEntryLogsResult(resultItem) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'export-result-item';

            if (resultItem.photo_url) {
                const photo = document.createElement('img');
                photo.src = resultItem.photo_url;
                photo.alt = resultItem.name || 'Record photo';
                photo.className = 'export-result-photo';
                item.appendChild(photo);
            } else {
                const avatar = document.createElement('span');
                avatar.className = 'export-result-avatar';
                avatar.textContent = resultItem.initials || '?';
                item.appendChild(avatar);
            }

            const info = document.createElement('span');
            info.className = 'export-result-info';

            const name = document.createElement('span');
            name.className = 'export-result-name';
            name.textContent = resultItem.name || 'Unnamed record';

            const details = document.createElement('span');
            details.className = 'export-result-details';
            details.textContent = resultItem.details || '';

            info.appendChild(name);
            info.appendChild(details);
            item.appendChild(info);

            const selectBadge = document.createElement('span');
            selectBadge.className = 'export-result-select';
            selectBadge.textContent = 'Select';
            item.appendChild(selectBadge);

            item.addEventListener('click', function () {
                selectEntryLogsResult(resultItem);
            });

            return item;
        }

        function clearEntryLogsSelectedIdentity() {
            if (entryLogsStudentNumberInput) entryLogsStudentNumberInput.value = '';
            if (entryLogsVisitorIdInput) entryLogsVisitorIdInput.value = '';
            if (entryLogsTemporaryPassKeyInput) entryLogsTemporaryPassKeyInput.value = '';
        }

        function selectEntryLogsResult(resultItem) {
            entryLogsSearchRequestId++;
            clearEntryLogsSelectedIdentity();

            if (resultItem.type === 'student' && entryLogsStudentNumberInput) {
                entryLogsStudentNumberInput.value = resultItem.student_number || '';
            } else if (resultItem.type === 'visitor' && entryLogsVisitorIdInput) {
                entryLogsVisitorIdInput.value = resultItem.visitor_id || '';
            } else if (resultItem.type === 'temporary_pass' && entryLogsTemporaryPassKeyInput) {
                entryLogsTemporaryPassKeyInput.value = resultItem.temporary_pass_key || '';
            }

            if (entryLogsSearchInput) {
                entryLogsSearchInput.value = resultItem.name || '';
            }

            if (entryLogsStudentResults) {
                entryLogsStudentResults.innerHTML = '';
                entryLogsStudentResults.classList.add('hidden');
            }

            const typeLabel = resultItem.type === 'visitor'
                ? 'visitor'
                : (resultItem.type === 'temporary_pass' ? 'temporary pass holder' : 'student');

            setEntryLogsSearchHint(
                'Selected ' + typeLabel + ': ' + (resultItem.name || '') + '. Export will include only matching entry logs. Edit the search box to choose another.',
                'selected'
            );
        }

        function runEntryLogsSearch() {
            if (!entryLogsStudentResults || !entryLogsSearchInput) return;

            const q = entryLogsSearchInput.value.trim();
            const year = entryLogsYearSelect?.value || 'All Years';
            const section = entryLogsSectionSelect?.value || 'All Sections';

            if (!q && year === 'All Years' && section === 'All Sections') {
                entryLogsStudentResults.innerHTML = '';
                entryLogsStudentResults.classList.add('hidden');
                setEntryLogsSearchHint('Type a name, student #, or ID # to search students, visitors, and temporary passes.', 'normal');
                return;
            }

            const requestId = ++entryLogsSearchRequestId;
            const params = new URLSearchParams({
                q: q,
                year: year,
                section: section
            });

            fetch(ENTRY_LOGS_SEARCH_URL + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('search failed');
                    }

                    return response.json();
                })
                .then(function (data) {
                    if (requestId !== entryLogsSearchRequestId) return;

                    const groups = [
                        { label: 'Students', items: data.students || [] },
                        { label: 'Visitors', items: data.visitors || [] },
                        { label: 'Student Temporary Passes', items: data.temporary_passes || [] }
                    ];
                    const total = groups.reduce(function (sum, group) { return sum + group.items.length; }, 0);

                    entryLogsStudentResults.innerHTML = '';

                    if (!total) {
                        entryLogsStudentResults.classList.add('hidden');
                        setEntryLogsSearchHint('No matching student, visitor, or temporary pass record found.', 'error');
                        return;
                    }

                    setEntryLogsSearchHint('Click a result to select. Results are grouped by Students, Visitors, and Student Temporary Passes.', 'normal');

                    groups.forEach(function (group) {
                        if (!group.items.length) return;

                        const groupLabel = document.createElement('div');
                        groupLabel.className = 'export-result-group-label';
                        groupLabel.textContent = group.label;
                        entryLogsStudentResults.appendChild(groupLabel);

                        group.items.forEach(function (resultItem) {
                            entryLogsStudentResults.appendChild(makeEntryLogsResult(resultItem));
                        });
                    });

                    entryLogsStudentResults.classList.remove('hidden');
                })
                .catch(function () {
                    if (requestId !== entryLogsSearchRequestId) return;

                    entryLogsStudentResults.innerHTML = '';
                    entryLogsStudentResults.classList.add('hidden');
                    setEntryLogsSearchHint('Could not search entry log records right now. Try again.', 'error');
                });
        }

        entryLogsSearchInput?.addEventListener('input', function () {
            clearEntryLogsSelectedIdentity();

            clearTimeout(entryLogsSearchTimer);
            entryLogsSearchTimer = setTimeout(runEntryLogsSearch, 300);
        });

        entryLogsYearSelect?.addEventListener('change', function () {
            populateEntryLogsSectionOptions('All Sections');
            clearEntryLogsSelectedIdentity();
            runEntryLogsSearch();
        });

        entryLogsSectionSelect?.addEventListener('change', function () {
            clearEntryLogsSelectedIdentity();
            runEntryLogsSearch();
        });

        populateEntryLogsSectionOptions(@json(request('section') ?: 'All Sections'));

        // Reload if the browser restores this page from its back/forward cache
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) { window.location.reload(); }
        });

        // RFID pie charts
        window.__sevsCharts = window.__sevsCharts || {};

        window.__sevsCharts.studentRfidChart = new Chart(document.getElementById('studentRfidChart'), {
            type: 'pie',
            data: {
                labels: ['With Registered RFID', 'Without Registered RFID'],
                datasets: [{
                    data: [{{ (int) $studentsWithRfid }}, {{ (int) $studentsWithoutRfid }}],
                    backgroundColor: ['#16a34a', '#f59e0b'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        window.__sevsCharts.rfidScanChart = new Chart(document.getElementById('rfidScanChart'), {
            type: 'pie',
            data: {
                labels: ['Valid Scans', 'Invalid Scans'],
                datasets: [{
                    data: [{{ (int) $validScans }}, {{ (int) $invalidScans }}],
                    backgroundColor: ['#2563eb', '#dc2626'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        window.__sevsCharts.entries7dChart = new Chart(document.getElementById('entries7dChart'), {
            type: 'line',
            data: {
                labels: @json($analyticsLabels),
                datasets: [{
                    label: 'Granted entries',
                    data: @json($analyticsData),
                    borderColor: '#064e29',
                    backgroundColor: 'rgba(6, 78, 41, 0.15)',
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });

        window.__sevsCharts.todayStatusChart = new Chart(document.getElementById('todayStatusChart'), {
            type: 'doughnut',
            data: {
                labels: ['Granted', 'Denied', 'Unknown', 'Expired'],
                datasets: [{
                    data: [{{ (int) $todayStatusCounts['granted'] }}, {{ (int) $todayStatusCounts['denied'] }}, {{ (int) $todayStatusCounts['unknown'] }}, {{ (int) $todayStatusCounts['expired'] }}],
                    backgroundColor: ['#16a34a', '#dc2626', '#f59e0b', '#6b7280'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    </script>

    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
