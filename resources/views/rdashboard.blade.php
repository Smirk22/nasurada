<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - IETI SEVS</title>
    <script src="{{ asset('vendor/tailwind/tailwind.js') }}"></script>
    <style>
        :root {
            --ieti-green: #064e29;
            --ieti-green-hover: #0a6b39;
        }

        .bg-ieti-green { background-color: var(--ieti-green); }
        .text-ieti-green { color: var(--ieti-green); }
        .hover\:bg-green-800:hover { background-color: #166534; }

        body { background-color: #f1f5f9; }

        .page-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
        }

        .stat-card {
            transition: transform .18s ease, box-shadow .18s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(15, 23, 42, .10);
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: .85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .progress-track {
            height: 6px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            border-radius: 999px;
            transition: width .4s ease;
        }

        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #22c55e;
            box-shadow: 0 0 0 3px rgba(34, 197, 94, .18);
            animation: live-pulse 1.6s ease-in-out infinite;
        }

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
        @keyframes live-pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: .45; transform: scale(.85); }
        }

        .timeline { position: relative; }
        .timeline::before {
            content: '';
            position: absolute;
            left: 11px;
            top: 10px;
            bottom: 10px;
            width: 2px;
            background: #e2e8f0;
        }
        .timeline-item { position: relative; padding-left: 38px; }
        .timeline-dot {
            position: absolute;
            left: 4px;
            top: 4px;
            width: 16px;
            height: 16px;
            border-radius: 999px;
            background: #10b981;
            border: 3px solid #fff;
            box-shadow: 0 0 0 2px #d1fae5;
        }
    </style>
</head>
<body class="font-sans text-slate-800 antialiased">

    @php
        $hour = (int) now()->format('H');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $enrolledCount = (int) ($enrollmentStatus['Enrolled'] ?? 0);
        $sectionCount = collect($sectionBreakdown)->sum(fn ($rows) => $rows->count());
        $maxEntry = max(1, (int) ($entrySummaryToday->max() ?? 0));
    @endphp

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        @include('partials.sidebar')

        <!-- Main Content -->
        <div class="flex-1 flex flex-col min-w-0">

            <!-- Top Header -->
            <header class="bg-white shadow-sm border-b border-slate-200 px-4 sm:px-6 lg:px-8 py-5 md:py-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div class="stat-icon bg-emerald-50 text-emerald-700">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-widest text-ieti-green">Registrar Workspace</p>
                            <h1 class="text-2xl md:text-3xl font-extrabold text-slate-900 mt-0.5">
                                {{ $greeting }}, {{ auth()->user()->name }}
                            </h1>
                            <p class="text-sm text-slate-500 mt-1">
                                {{ now()->format('l, M j, Y') }} · Here's an overview of student records and gate activity.
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="hidden sm:inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">
                            <span class="live-dot"></span>
                            Live gate feed
                        </span>
                        <a href="{{ route('entry-logs.index') }}"
                           class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            Entry Logs
                        </a>
                        <button type="button" data-registrar-tab-link="not-timed-out"
                           class="registrar-tab-link inline-flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-800 hover:bg-amber-100 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            Not Timed Out
                            <span class="inline-flex items-center justify-center rounded-full bg-amber-200 px-2 py-0.5 text-[11px] font-bold text-amber-900" data-live-region="registrar-not-timed-out-count">{{ $notTimedOutToday->count() }}</span>
                        </button>
                        <button type="button" data-registrar-tab-link="archived"
                           class="registrar-tab-link inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"></path>
                            </svg>
                            Archived
                            <span class="inline-flex items-center justify-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600" data-live-region="registrar-archived-count">{{ $archivedCount }}</span>
                        </button>
                        <a href="{{ route('registrar.students') }}"
                           class="inline-flex items-center gap-2 rounded-lg bg-ieti-green px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-green-800 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Manage Students
                        </a>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 md:py-8 space-y-6">

                @if(session('success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm">
                        {{ session('success') }}
                    </div>
                @endif

                <section id="registrar-tab-overview" class="space-y-6" data-live-region="registrar-overview">
                    <!-- Key Metrics -->
                    <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div class="page-card stat-card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total Students</p>
                                <p class="text-3xl font-extrabold text-slate-900 mt-2">{{ $totalStudents }}</p>
                                <p class="text-xs text-slate-400 mt-1">All registered records</p>
                            </div>
                            <div class="stat-icon bg-blue-50 text-blue-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.856-1.487M15 10a3 3 0 11-6 0 3 3 0 016 0zM5 20h10v-2a7 7 0 00-10 0v2z"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="page-card stat-card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Enrolled</p>
                                <p class="text-3xl font-extrabold text-emerald-700 mt-2">{{ $enrolledCount }}</p>
                                <p class="text-xs text-slate-400 mt-1">
                                    {{ $totalStudents ? round($enrolledCount / $totalStudents * 100) : 0 }}% of all students
                                </p>
                            </div>
                            <div class="stat-icon bg-emerald-50 text-emerald-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="page-card stat-card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sections</p>
                                <p class="text-3xl font-extrabold text-indigo-700 mt-2">{{ $sectionCount }}</p>
                                <p class="text-xs text-slate-400 mt-1">Across {{ $sectionBreakdown->count() }} year levels</p>
                            </div>
                            <div class="stat-icon bg-indigo-50 text-indigo-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="page-card stat-card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Entries Today</p>
                                <p id="entries-today-count" class="text-3xl font-extrabold text-ieti-green mt-2">{{ $entriesToday ?? 0 }}</p>
                                <p class="text-xs text-emerald-600 mt-1 inline-flex items-center gap-1.5">
                                    <span class="live-dot"></span> Updating live
                                </p>
                            </div>
                            <div class="stat-icon bg-emerald-50 text-emerald-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Main Overview -->
                <section class="grid grid-cols-1 xl:grid-cols-5 gap-6">
                    <div class="xl:col-span-3 space-y-6">

                        <!-- Enrollment Status -->
                        <div class="page-card p-6">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900">Enrollment Status</h2>
                                    <p class="text-xs text-slate-500 mt-0.5">Student records grouped by current status.</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                    {{ $enrollmentStatus->count() }} status{{ $enrollmentStatus->count() === 1 ? '' : 'es' }}
                                </span>
                            </div>

                            <div class="mt-5 space-y-4">
                                @forelse($enrollmentStatus as $status => $count)
                                    @php
                                        $percent = $totalStudents ? round($count / $totalStudents * 100) : 0;
                                        $isEnrolled = strtolower((string) $status) === 'enrolled';
                                    @endphp
                                    <div>
                                        <div class="flex items-center justify-between gap-3 text-sm">
                                            <span class="font-medium text-slate-700">{{ $status ?: 'Unspecified' }}</span>
                                            <span class="font-bold {{ $isEnrolled ? 'text-emerald-700' : 'text-slate-700' }}">
                                                {{ $count }}
                                                <span class="text-xs font-medium text-slate-400">({{ $percent }}%)</span>
                                            </span>
                                        </div>
                                        <div class="progress-track mt-2">
                                            <div class="progress-fill {{ $isEnrolled ? 'bg-emerald-500' : 'bg-slate-400' }}" style="width: {{ $percent }}%"></div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-400">No student records yet.</p>
                                @endforelse
                            </div>
                        </div>

                        <!-- Year & Section Breakdown -->
                        <div class="page-card p-6">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900">Students by Year & Section</h2>
                                    <p class="text-xs text-slate-500 mt-0.5">Current distribution across year levels.</p>
                                </div>
                                <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700">
                                    {{ $sectionCount }} sections
                                </span>
                            </div>

                            <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                                @forelse($sectionBreakdown as $year => $rows)
                                    @php $yearTotal = $rows->sum('total'); @endphp
                                    <div class="rounded-xl border border-slate-100 overflow-hidden">
                                        <div class="flex items-center justify-between gap-2 bg-slate-50 px-4 py-2.5">
                                            <span class="text-sm font-bold text-slate-700">Year {{ $year }}</span>
                                            <span class="text-xs font-medium text-slate-500">{{ $yearTotal }} students</span>
                                        </div>
                                        <div class="divide-y divide-slate-100">
                                            @foreach($rows as $row)
                                                @php $percent = $totalStudents ? round($row->total / $totalStudents * 100) : 0; @endphp
                                                <div class="px-4 py-3">
                                                    <div class="flex items-center justify-between text-sm">
                                                        <span class="text-slate-600">{{ $row->section }}</span>
                                                        <span class="font-semibold text-slate-800">{{ $row->total }}</span>
                                                    </div>
                                                    <div class="progress-track mt-2">
                                                        <div class="progress-fill bg-ieti-green" style="width: {{ $percent }}%"></div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-400">No sections assigned yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <div class="xl:col-span-2 space-y-6">

                        <!-- Today's Entry Summary -->
                        <div class="page-card p-6">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900">Today's Entry Summary</h2>
                                    <p class="text-xs text-slate-500 mt-0.5">Granted entries by year and section.</p>
                                </div>
                                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">
                                    {{ $entrySummaryToday->sum() }}
                                </span>
                            </div>

                            <div class="mt-5 space-y-4 max-h-80 overflow-y-auto pr-1">
                                @forelse($entrySummaryToday as $group => $count)
                                    @php $percent = round($count / $maxEntry * 100); @endphp
                                    <div>
                                        <div class="flex items-center justify-between gap-3 text-sm">
                                            <span class="font-medium text-slate-700">{{ $group }}</span>
                                            <span class="font-bold text-emerald-700">{{ $count }}</span>
                                        </div>
                                        <div class="progress-track mt-2">
                                            <div class="progress-fill bg-emerald-500" style="width: {{ $percent }}%"></div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-400">No granted entries recorded today.</p>
                                @endforelse
                            </div>
                        </div>

                        <!-- Recent Student Activity -->
                        <div id="recent-student-activity" class="page-card p-6">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900">Recent Student Activity</h2>
                                    <p class="text-xs text-slate-500 mt-0.5">Latest student-record changes recorded through the registrar module.</p>
                                </div>
                                <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                    {{ $recentActivities->total() }} total
                                </span>
                            </div>

                            <div class="timeline mt-5">
                                @forelse($recentActivities as $activity)
                                    <div class="timeline-item pb-4 last:pb-0">
                                        <span class="timeline-dot"></span>
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold text-slate-800">{{ $activity->action }}</p>
                                                <p class="text-xs text-slate-500 mt-0.5 break-words">{{ $activity->details }}</p>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <p class="text-xs font-medium text-slate-600">{{ $activity->user_name }}</p>
                                                <p class="text-[11px] text-slate-400">{{ $activity->created_at?->diffForHumans() }}</p>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-400">No student activity recorded yet.</p>
                                @endforelse
                            </div>

                            @if($recentActivities->hasPages())
                                @php($activityPaginator = $recentActivities->fragment('recent-student-activity'))
                                <div class="mt-4 border-t border-slate-100 pt-4 flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-xs text-slate-500">
                                        Showing
                                        <span class="font-semibold text-slate-700">{{ $recentActivities->firstItem() }}</span>–<span class="font-semibold text-slate-700">{{ $recentActivities->lastItem() }}</span>
                                        of <span class="font-semibold text-slate-700">{{ $recentActivities->total() }}</span> results
                                    </p>

                                    <div class="inline-flex items-center overflow-hidden rounded-md border border-slate-300 bg-white">
                                        @if($recentActivities->onFirstPage())
                                            <span class="cursor-not-allowed px-3 py-1.5 text-slate-300" aria-disabled="true" aria-label="Previous page">&lsaquo;</span>
                                        @else
                                            <a href="{{ $activityPaginator->previousPageUrl() }}" rel="prev" class="px-3 py-1.5 text-slate-600 hover:bg-slate-50" aria-label="Previous page">&lsaquo;</a>
                                        @endif

                                        @if($recentActivities->hasMorePages())
                                            <a href="{{ $activityPaginator->nextPageUrl() }}" rel="next" class="border-l border-slate-300 px-3 py-1.5 text-slate-600 hover:bg-slate-50" aria-label="Next page">&rsaquo;</a>
                                        @else
                                            <span class="cursor-not-allowed border-l border-slate-300 px-3 py-1.5 text-slate-300" aria-disabled="true" aria-label="Next page">&rsaquo;</span>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>

                    </div>
                </section>
                </section>

                <section id="registrar-tab-not-timed-out" class="hidden space-y-6" data-live-region="registrar-not-timed-out">
                    <div class="page-card p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">Students Not Timed Out</h2>
                                <p class="text-xs text-slate-500 mt-0.5">Students who timed in today but have no time-out record yet.</p>
                            </div>
                            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700">
                                {{ $notTimedOutToday->count() }} student{{ $notTimedOutToday->count() === 1 ? '' : 's' }}
                            </span>
                        </div>

                        <div class="mt-5 overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                        <th class="py-3 pr-4">Student</th>
                                        <th class="py-3 pr-4">Student No.</th>
                                        <th class="py-3 pr-4">Year / Section</th>
                                        <th class="py-3 pr-4">Time In</th>
                                        <th class="py-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($notTimedOutToday as $log)
                                        <tr class="hover:bg-slate-50">
                                            <td class="py-3 pr-4 font-medium text-slate-800">
                                                {{ $log->student ? trim($log->student->first_name.' '.$log->student->last_name) : 'Unknown student' }}
                                            </td>
                                            <td class="py-3 pr-4 text-slate-600">{{ $log->student->student_number ?? '—' }}</td>
                                            <td class="py-3 pr-4 text-slate-600">
                                                @if($log->student)
                                                    {{ $log->student->year_level ? 'Year '.$log->student->year_level : '—' }}
                                                    {{ $log->student->section ? '• '.$log->student->section : '' }}
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="py-3 pr-4 text-slate-700">{{ $log->time_in ? \Carbon\Carbon::parse($log->time_in)->format('g:i:s A') : '—' }}</td>
                                            <td class="py-3">
                                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">No time out</span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="py-8 text-center text-sm text-slate-400">All students who timed in today have timed out.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <p class="mt-4 text-[11px] text-slate-400">
                            Note: this list shows today's granted entries with a time-in but no time-out. It does not change any records.
                        </p>
                    </div>
                </section>

                <section id="registrar-tab-archived" class="hidden space-y-6" data-live-region="registrar-archived">
                    <div class="page-card p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">Archived Students</h2>
                                <p class="text-xs text-slate-500 mt-0.5">Students removed from the active records but kept for history.</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">
                                {{ $archivedStudents->total() }} archived
                            </span>
                        </div>

                        <div class="mt-5 overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 text-left text-[11px] font-bold uppercase tracking-wide text-slate-500">
                                        <th class="py-3 pr-4">Student No.</th>
                                        <th class="py-3 pr-4">Name</th>
                                        <th class="py-3 pr-4">Course / Year / Section</th>
                                        <th class="py-3 pr-4">Archived RFID</th>
                                        <th class="py-3 pr-4">Archived At</th>
                                        <th class="py-3">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($archivedStudents as $student)
                                        <tr class="hover:bg-slate-50">
                                            <td class="py-3 pr-4 font-medium text-slate-800">{{ $student->student_number }}</td>
                                            <td class="py-3 pr-4">
                                                <div class="flex items-center gap-2">
                                                    @if($student->photo)
                                                        <img src="{{ asset('storage/' . ltrim($student->photo, '/')) }}" alt="{{ $student->full_name }}" class="h-8 w-8 rounded-full object-cover">
                                                    @else
                                                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600">
                                                            {{ strtoupper(substr($student->first_name, 0, 1)) }}{{ strtoupper(substr($student->last_name, 0, 1)) }}
                                                        </span>
                                                    @endif
                                                    <span class="font-medium text-slate-800">{{ $student->full_name }}</span>
                                                </div>
                                            </td>
                                            <td class="py-3 pr-4 text-slate-600">
                                                {{ $student->course }} &middot; Year {{ $student->year_level }} &middot; {{ $student->section }}
                                            </td>
                                            <td class="py-3 pr-4">
                                                @if($student->rfid_tag || $student->archived_rfid_tag)
                                                    <span class="inline-flex rounded-md border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-[11px] text-slate-600">{{ $student->rfid_tag ?: $student->archived_rfid_tag }}</span>
                                                @else
                                                    <span class="text-slate-400">—</span>
                                                @endif
                                            </td>
                                            <td class="py-3 pr-4 text-slate-600">
                                                {{ $student->archived_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? '—' }}
                                            </td>
                                            <td class="py-3">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <a href="{{ route('entry-logs.index', ['student_number' => $student->student_number]) }}"
                                                       class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                        </svg>
                                                        View Logs
                                                    </a>
                                                    <form action="{{ route('registrar.students.restore', $student) }}" method="POST" class="inline">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100 transition">
                                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"></path>
                                                            </svg>
                                                            Restore
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="py-8 text-center text-sm text-slate-400">No archived students yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4 flex justify-center">
                            {{ $archivedStudents->onEachSide(1)->links('pagination::tailwind') }}
                        </div>
                    </div>
                </section>

                <section id="registrar-tab-export" class="hidden space-y-6">
                    <div class="page-card p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">Export Records</h2>
                                <p class="text-xs text-slate-500 mt-0.5">Download student records for offline use.</p>
                            </div>
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700" data-live-region="export-records-total">
                                {{ $totalStudents }} total record{{ $totalStudents === 1 ? '' : 's' }}
                            </span>
                        </div>

                        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-12 gap-3">
                                <div class="md:col-span-2 xl:col-span-8">
                                    <label for="export_search" class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                                        Find Student
                                    </label>
                                    <div class="relative mt-2">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 105.25 5.25a7.5 7.5 0 0011.4 11.4z"></path>
                                            </svg>
                                        </span>
                                        <input type="text" id="export_search" placeholder="Search student name or student #..."
                                               autocomplete="off"
                                               class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-700 shadow-sm focus:border-ieti-green focus:ring-ieti-green">
                                    </div>
                                </div>
                                <div class="xl:col-span-2">
                                    <label for="export_year" class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                                        Year Level
                                    </label>
                                    <select id="export_year" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm focus:border-ieti-green focus:ring-ieti-green">
                                        <option value="All Years">All Years</option>
                                        <option value="1">1st Year</option>
                                        <option value="2">2nd Year</option>
                                        <option value="3">3rd Year</option>
                                        <option value="4">4th Year</option>
                                    </select>
                                </div>
                                <div class="xl:col-span-2">
                                    <label for="export_section" class="block text-xs font-bold uppercase tracking-wide text-slate-500">
                                        Section
                                    </label>
                                    <select id="export_section" class="mt-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm focus:border-ieti-green focus:ring-ieti-green">
                                        <option value="All Sections">All Sections</option>
                                        @foreach($sections as $section)
                                            <option value="{{ $section }}">{{ $section }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3">
                                <div class="text-xs text-slate-500" id="export_search_hint">
                                    Type a name or student # to search the student records.
                                </div>
                                <div class="export-results-list mt-2 hidden" id="export_student_results"></div>
                            </div>
                            <p id="export_scope_note" class="mt-3 text-xs text-slate-500">Exports the full student list.</p>
                        </div>

                        <div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Format</p>
                                <p class="mt-1 text-sm font-bold text-slate-800">Excel (.xls)</p>
                                <p class="text-[11px] text-slate-400 mt-1">Opens in Excel and spreadsheet apps</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Scope</p>
                                <p id="export_scope_title" class="mt-1 text-sm font-bold text-slate-800">All student records</p>
                                <p id="export_scope_detail" class="text-[11px] text-slate-400 mt-1">Exports the full student list</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Photos</p>
                                <p class="mt-1 text-sm font-bold text-slate-800">Path included</p>
                                <p class="text-[11px] text-slate-400 mt-1">Image files are not embedded</p>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap items-center gap-3">
                            <a id="download_student_records" href="{{ route('registrar.students.export') }}" data-export-base-url="{{ route('registrar.students.export') }}"
                               class="inline-flex items-center gap-2 rounded-lg bg-ieti-green px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-green-800 transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0l4-4m-4 4l-4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"></path>
                                </svg>
                                Download Student Records
                            </a>
                        </div>
                    </div>

                    <div class="page-card p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">Export Reports</h2>
                                <p class="text-xs text-slate-500 mt-0.5">Download a summary report of enrollment, sections, and RFID/card status.</p>
                            </div>
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700" data-live-region="export-reports-total">
                                {{ $totalStudents }} total record{{ $totalStudents === 1 ? '' : 's' }}
                            </span>
                        </div>

                        <div class="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Format</p>
                                <p class="mt-1 text-sm font-bold text-slate-800">Excel (.xls)</p>
                                <p class="text-[11px] text-slate-400 mt-1">Opens in Excel and spreadsheet apps</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Scope</p>
                                <p id="report_scope_title" class="mt-1 text-sm font-bold text-slate-800">All Sections</p>
                                <p id="report_scope_detail" class="text-[11px] text-slate-400 mt-1">Uses the filters above</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Contents</p>
                                <p class="mt-1 text-sm font-bold text-slate-800">Summary totals</p>
                                <p class="text-[11px] text-slate-400 mt-1">Enrollment, section and RFID counts only</p>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap items-center gap-3">
                            <a id="download_student_reports" href="{{ route('registrar.reports.export') }}" data-export-base-url="{{ route('registrar.reports.export') }}"
                               class="inline-flex items-center gap-2 rounded-lg bg-ieti-green px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-green-800 transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v12m0 0l4-4m-4 4l-4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"></path>
                                </svg>
                                Export Reports (Excel)
                            </a>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                        The Student Records export lists every non-archived student with student number, full name, course, year level, semester, section, RFID tag, and status. The Student Reports export is a summary of enrollment, students by year and section, and RFID/card status totals.
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script>
        const registrarTabLinks = document.querySelectorAll('.registrar-tab-link');
        const registrarSections = {
            overview: document.getElementById('registrar-tab-overview'),
            export: document.getElementById('registrar-tab-export'),
            'not-timed-out': document.getElementById('registrar-tab-not-timed-out'),
            archived: document.getElementById('registrar-tab-archived')
        };

        function registrarSectionFromHash() {
            if (window.location.hash === '#export-records') return 'export';
            if (window.location.hash === '#not-timed-out') return 'not-timed-out';
            if (window.location.hash === '#archived-students') return 'archived';
            if (new URLSearchParams(window.location.search).has('archive_page')) return 'archived';
            return 'overview';
        }

        function hashForSection(section) {
            if (section === 'export') return '#export-records';
            if (section === 'not-timed-out') return '#not-timed-out';
            if (section === 'archived') return '#archived-students';

            const url = new URL(window.location.href);
            url.searchParams.delete('archive_page');
            url.hash = '';

            return url.pathname + url.search;
        }

        function setRegistrarSection(section, updateHash = true) {
            Object.entries(registrarSections).forEach(([key, element]) => {
                if (element) element.classList.toggle('hidden', key !== section);
            });

            registrarTabLinks.forEach((link) => {
                const isActive = link.dataset.registrarTabLink === section;
                link.classList.toggle('bg-green-700', isActive);
                if (link.dataset.registrarTabLink === 'not-timed-out') {
                    link.classList.toggle('ring-2', isActive);
                    link.classList.toggle('ring-amber-300', isActive);
                }
            });

            if (updateHash) {
                history.replaceState(null, '', hashForSection(section));
            }
        }

        registrarTabLinks.forEach((link) => {
            link.addEventListener('click', (event) => {
                if (!document.getElementById('registrar-tab-overview')) return;

                const section = link.dataset.registrarTabLink;
                if (!registrarSections[section]) return;

                event.preventDefault();
                history.pushState(null, '', hashForSection(section));
                setRegistrarSection(section, false);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        });

        window.addEventListener('hashchange', () => setRegistrarSection(registrarSectionFromHash(), false));
        setRegistrarSection(registrarSectionFromHash(), false);

        const exportSearchInput = document.getElementById('export_search');
        const exportSearchHint = document.getElementById('export_search_hint');
        const exportStudentResults = document.getElementById('export_student_results');
        const exportYearSelect = document.getElementById('export_year');
        const exportSectionSelect = document.getElementById('export_section');
        const downloadStudentRecords = document.getElementById('download_student_records');
        const downloadStudentReports = document.getElementById('download_student_reports');
        const exportScopeTitle = document.getElementById('export_scope_title');
        const exportScopeDetail = document.getElementById('export_scope_detail');
        const exportScopeNote = document.getElementById('export_scope_note');
        const reportScopeTitle = document.getElementById('report_scope_title');
        const reportScopeDetail = document.getElementById('report_scope_detail');
        const EXPORT_SECTIONS_BY_YEAR_SEMESTER = @json($sectionsByYearSemester ?? []);
        const EXPORT_STUDENT_SEARCH_URL = @json(route('registrar.students.search'));
        let selectedExportStudent = null;
        let exportSearchTimer = null;
        let exportSearchRequestId = 0;

        function exportSectionOptions() {
            const year = exportYearSelect?.value || 'All Years';
            const sections = new Set();

            Object.entries(EXPORT_SECTIONS_BY_YEAR_SEMESTER || {}).forEach(function ([yearKey, bySemester]) {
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

        function populateExportSectionOptions(selectedSection) {
            if (!exportSectionSelect) return;

            const current = selectedSection || exportSectionSelect.value;
            const sections = exportSectionOptions();

            exportSectionSelect.innerHTML = '';

            const allOption = document.createElement('option');
            allOption.value = 'All Sections';
            allOption.textContent = 'All Sections';
            exportSectionSelect.appendChild(allOption);

            sections.forEach(function (section) {
                const option = document.createElement('option');
                option.value = section;
                option.textContent = section;
                exportSectionSelect.appendChild(option);
            });

            exportSectionSelect.value = current && sections.includes(current) ? current : 'All Sections';
        }

        function exportUrlFor(baseUrl) {
            const url = new URL(baseUrl, window.location.origin);
            const search = (exportSearchInput?.value || '').trim();
            const year = exportYearSelect?.value || 'All Years';
            const section = exportSectionSelect?.value || 'All Sections';

            if (selectedExportStudent) {
                url.searchParams.set('student_number', selectedExportStudent.student_number);
            } else if (search !== '') {
                url.searchParams.set('search', search);
            }

            if (year !== 'All Years') url.searchParams.set('year', year);
            if (section !== 'All Sections') url.searchParams.set('section', section);

            return url.pathname + url.search;
        }

        function exportFilterSummary() {
            const parts = [];
            const search = (exportSearchInput?.value || '').trim();
            const year = exportYearSelect?.value || 'All Years';
            const section = exportSectionSelect?.value || 'All Sections';

            if (selectedExportStudent) {
                parts.push('Student: '.concat(selectedExportStudent.name, ' (', selectedExportStudent.student_number, ')'));
            } else if (search !== '') {
                parts.push('Name: '.concat(search));
            }

            if (year !== 'All Years') parts.push('Year '.concat(year));
            if (section !== 'All Sections') parts.push('Section '.concat(section));

            return parts;
        }

        function setExportSearchHint(message, type) {
            if (!exportSearchHint) return;

            exportSearchHint.textContent = message;
            exportSearchHint.className = type === 'error'
                ? 'text-xs text-red-600'
                : (type === 'selected' ? 'text-xs font-semibold text-emerald-700' : 'text-xs text-slate-500');
        }

        function makeExportStudentResult(student) {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'export-result-item';

            if (student.photo_url) {
                const photo = document.createElement('img');
                photo.src = student.photo_url;
                photo.alt = student.name || 'Student photo';
                photo.className = 'export-result-photo';
                item.appendChild(photo);
            } else {
                const avatar = document.createElement('span');
                avatar.className = 'export-result-avatar';
                avatar.textContent = student.initials || '?';
                item.appendChild(avatar);
            }

            const info = document.createElement('span');
            info.className = 'export-result-info';

            const name = document.createElement('span');
            name.className = 'export-result-name';
            name.textContent = student.name || 'Unnamed student';

            const details = document.createElement('span');
            details.className = 'export-result-details';
            details.textContent = [
                student.student_number,
                student.course,
                student.year_level ? 'Year ' + student.year_level : null,
                student.section,
                student.status
            ].filter(Boolean).join(' • ');

            info.appendChild(name);
            info.appendChild(details);
            item.appendChild(info);

            const selectBadge = document.createElement('span');
            selectBadge.className = 'export-result-select';
            selectBadge.textContent = 'Select';
            item.appendChild(selectBadge);

            item.addEventListener('click', function () {
                selectExportStudent(student);
            });

            return item;
        }

        function selectExportStudent(student) {
            selectedExportStudent = student;
            exportSearchRequestId++;

            if (exportSearchInput) {
                exportSearchInput.value = student.name || '';
            }

            if (exportStudentResults) {
                exportStudentResults.innerHTML = '';
                exportStudentResults.classList.add('hidden');
            }

            setExportSearchHint(
                'Selected ' + (student.name || 'student') + ' (' + (student.student_number || '') + '). Edit the search box to choose another student.',
                'selected'
            );

            updateExportFilters();
        }

        function runExportStudentSearch() {
            if (!exportStudentResults || !exportSearchInput) return;

            const q = exportSearchInput.value.trim();
            const year = exportYearSelect?.value || 'All Years';
            const section = exportSectionSelect?.value || 'All Sections';

            if (!q && year === 'All Years' && section === 'All Sections') {
                exportStudentResults.innerHTML = '';
                exportStudentResults.classList.add('hidden');
                setExportSearchHint('Type a name or student # to search the student records.', 'normal');
                return;
            }

            const requestId = ++exportSearchRequestId;
            const params = new URLSearchParams({
                q: q,
                year: year,
                section: section
            });

            fetch(EXPORT_STUDENT_SEARCH_URL + '?' + params.toString(), {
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
                    if (requestId !== exportSearchRequestId) return;

                    const students = data.students || [];
                    exportStudentResults.innerHTML = '';

                    if (!students.length) {
                        exportStudentResults.classList.add('hidden');
                        setExportSearchHint('No matching student record found in Student Records.', 'error');
                        return;
                    }

                    setExportSearchHint('Click a student to select. Results are based on the Student Records list.', 'normal');

                    students.forEach(function (student) {
                        exportStudentResults.appendChild(makeExportStudentResult(student));
                    });

                    exportStudentResults.classList.remove('hidden');
                })
                .catch(function () {
                    if (requestId !== exportSearchRequestId) return;

                    exportStudentResults.innerHTML = '';
                    exportStudentResults.classList.add('hidden');
                    setExportSearchHint('Could not search student records right now. Try again.', 'error');
                });
        }

        function updateExportFilters() {
            if (!downloadStudentRecords && !downloadStudentReports) return;

            if (downloadStudentRecords) {
                downloadStudentRecords.href = exportUrlFor(downloadStudentRecords.dataset.exportBaseUrl);
            }

            if (downloadStudentReports) {
                downloadStudentReports.href = exportUrlFor(downloadStudentReports.dataset.exportBaseUrl);
            }

            const parts = exportFilterSummary();
            const hasFilters = parts.length > 0;
            const summary = parts.join(' • ');

            if (exportScopeTitle) {
                exportScopeTitle.textContent = hasFilters ? 'Filtered student records' : 'All student records';
            }
            if (exportScopeDetail) {
                exportScopeDetail.textContent = hasFilters ? summary : 'Exports the full student list';
            }
            if (exportScopeNote) {
                exportScopeNote.textContent = hasFilters
                    ? 'Only students matching these filters will be downloaded.'
                    : 'Exports the full student list.';
            }
            if (reportScopeTitle) {
                reportScopeTitle.textContent = hasFilters ? 'Filtered report' : 'All Sections';
            }
            if (reportScopeDetail) {
                reportScopeDetail.textContent = hasFilters ? summary : 'Uses the filters above';
            }
        }

        exportSearchInput?.addEventListener('input', function () {
            if (selectedExportStudent && exportSearchInput.value.trim() !== (selectedExportStudent.name || '')) {
                selectedExportStudent = null;
            }

            updateExportFilters();
            clearTimeout(exportSearchTimer);
            exportSearchTimer = setTimeout(runExportStudentSearch, 300);
        });

        exportYearSelect?.addEventListener('change', function () {
            populateExportSectionOptions('All Sections');
            selectedExportStudent = null;
            updateExportFilters();
            runExportStudentSearch();
        });

        exportSectionSelect?.addEventListener('change', function () {
            selectedExportStudent = null;
            updateExportFilters();
            runExportStudentSearch();
        });

        populateExportSectionOptions('All Sections');
        updateExportFilters();
    </script>
    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
