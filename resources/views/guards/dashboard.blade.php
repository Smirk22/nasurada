<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Guard Dashboard - IETI SEVS</title>

    {{-- Bootstrap 5 (CDN) --}}
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">

    {{-- Tailwind is still required by the shared sidebar partial --}}
    <script src="{{ asset('vendor/tailwind/tailwind.js') }}"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'ieti-green': '#064e29',
                    }
                }
            }
        }
    </script>

    <style>
        :root {
            --ieti-green: #064e29;
            --ieti-green-hover: #0a6b39;
        }

        body {
            background-color: #f3f4f6;
        }

        .btn-ieti {
            background-color: var(--ieti-green);
            border-color: var(--ieti-green);
            color: #fff;
        }
        .btn-ieti:hover,
        .btn-ieti:focus {
            background-color: var(--ieti-green-hover);
            border-color: var(--ieti-green-hover);
            color: #fff;
        }

        .page-card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 .125rem .5rem rgba(0, 0, 0, .06);
        }

        .stat-icon {
            width: 52px;
            height: 52px;
            border-radius: .9rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }

        .avatar-badge {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            background-color: var(--ieti-green);
            color: #fff;
        }

        .table thead th {
            white-space: nowrap;
            font-size: .72rem;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #6c757d;
        }

        .table tbody tr {
            transition: background-color .15s ease;
        }

        .feed-scroll {
            max-height: 420px;
            overflow-y: auto;
        }
        .feed-scroll thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background-color: #f8f9fa;
        }

        .photo-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: .8rem;
        }
        .photo-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .rfid-code {
            font-family: var(--bs-font-monospace);
            font-size: .78rem;
        }

        .rfid-picker {
            position: relative;
        }

        .rfid-dropdown {
            position: absolute;
            top: calc(100% + .25rem);
            left: 0;
            right: 0;
            z-index: 1060;
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: .5rem;
            box-shadow: 0 .5rem 1.5rem rgba(0, 0, 0, .15);
            overflow: hidden;
        }

        @keyframes live-pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: .35; transform: scale(.8); }
        }
        .live-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #198754;
            animation: live-pulse 1.5s ease-in-out infinite;
        }

        .row-photo-mismatch {
            background-color: #ffe3e3 !important;
        }
        .row-photo-mismatch:hover {
            background-color: #ffd6d6 !important;
        }
    </style>
</head>
<body class="font-sans min-h-screen">

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        @include('partials.sidebar')

        <!-- Main Content -->
        <div class="flex-1 d-flex flex-column" style="min-width: 0;">
            <!-- Top Header -->
            <header class="bg-white shadow-sm px-4 px-lg-5 py-3 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <h1 class="h3 fw-bold text-dark mb-1">
                        <i class="bi bi-shield-check text-success me-2"></i>Security Guard Dashboard
                    </h1>
                    <p id="dateTime" class="text-muted small mb-0"></p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="text-end">
                        <p class="fw-semibold text-dark mb-0">{{ auth()->user()->username }}</p>
                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                            {{ ucfirst(auth()->user()->role) }}
                        </span>
                    </div>
                    <div class="avatar-badge">
                        {{ strtoupper(substr(auth()->user()->username, 0, 1)) }}
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 p-3 p-md-4 p-lg-5">

                @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm" role="alert">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>{{ session('success') }}</span>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-start gap-2 shadow-sm" role="alert">
                        <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                        <div>
                            @foreach($errors->all() as $error)
                                <div class="small">{{ $error }}</div>
                            @endforeach
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <!-- Stats Cards -->
                <div class="row g-3 g-lg-4 mb-4">
                    <!-- Students Verified Today -->
                    <div class="col-12 col-md-4">
                        <div class="card page-card h-100 border-start border-4 border-success">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted small fw-semibold mb-1">Students Verified Today</p>
                                    <p id="stat-verified" class="display-6 fw-bold text-dark mb-0">{{ $studentsVerifiedToday ?? 0 }}</p>
                                </div>
                                <span class="stat-icon bg-success-subtle text-success">
                                    <i class="bi bi-person-check-fill"></i>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Visitors on Campus -->
                    <div class="col-12 col-md-4">
                        <div class="card page-card h-100 border-start border-4 border-primary">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted small fw-semibold mb-1">Visitors on Campus</p>
                                    <p id="stat-visitors" class="display-6 fw-bold text-dark mb-0">{{ $visitorsOnCampus ?? 0 }}</p>
                                </div>
                                <span class="stat-icon bg-primary-subtle text-primary">
                                    <i class="bi bi-people-fill"></i>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Entries Denied -->
                    <div class="col-12 col-md-4">
                        <div class="card page-card h-100 border-start border-4 border-danger">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted small fw-semibold mb-1">Entries Denied</p>
                                    <p id="stat-denied" class="display-6 fw-bold text-dark mb-0">{{ $entriesDenied ?? 0 }}</p>
                                </div>
                                <span class="stat-icon bg-danger-subtle text-danger">
                                    <i class="bi bi-shield-exclamation"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Entry Feed -->
                <div class="card page-card mb-4">
                    <div class="card-header bg-white border-bottom px-3 px-md-4 py-3">
                        <h2 class="h5 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                            <span class="live-dot"></span> Live Entry Feed
                        </h2>
                        <p class="text-muted small mb-0">Last scanned students (real-time, newest first)</p>
                    </div>

                    <div class="table-responsive feed-scroll">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Photo</th>
                                    <th class="py-3">Name</th>
                                    <th class="py-3">Student #</th>
                                    <th class="py-3">Time In</th>
                                    <th class="py-3">Time Out</th>
                                    <th class="py-3">Status</th>
                                    <th class="py-3">Enrollment</th>
                                    <th class="py-3 pe-4">Action</th>
                                </tr>
                            </thead>
                            <tbody id="live-feed">
                                @forelse($entryLogs as $log)
                                    @php
                                        $studentPass = $log->pass_type === \App\Models\EntryLog::PASS_STUDENT_TEMPORARY ? $log->studentTemporaryPass : null;
                                        $visitor = $log->pass_type === \App\Models\EntryLog::PASS_VISITOR ? $log->visitor : null;
                                        $isVisitor = !is_null($visitor) && is_null($studentPass);
                                        $isStudentPass = !is_null($studentPass);
                                        $isUnknown = (is_null($log->student_id) && is_null($studentPass) && is_null($visitor)) || $log->status === 'unknown';
                                        $isExpired = !$isUnknown && $log->status === 'expired';
                                        $isDenied = !$isUnknown && !$isExpired && $log->status === 'denied';
                                        $isBadScan = $isUnknown || $isDenied || $isExpired;
                                        $personName = $log->student
                                            ? trim($log->student->first_name.' '.$log->student->last_name)
                                            : ($studentPass?->student_name ?? $visitor?->visitor_name);
                                        $photoMismatch = (bool) ($log->photo_mismatch_flagged ?? false);
                                        $rowHighlight = $isBadScan ? 'table-danger' : ($photoMismatch ? 'row-photo-mismatch' : '');
                                    @endphp

                                    <tr class="{{ $rowHighlight }}">
                                        <!-- Photo / Icon -->
                                        <td class="ps-4">
                                            @if(!$isUnknown && $log->student && $log->student->photo)
                                                <span class="photo-avatar">
                                                    <img src="{{ asset('storage/' . ltrim($log->student->photo, '/')) }}" alt="Photo">
                                                </span>
                                            @elseif(!$isUnknown && $log->student)
                                                <span class="photo-avatar bg-success text-white">
                                                    {{ strtoupper(substr($log->student->first_name, 0, 1)) }}
                                                </span>
                                            @elseif($isVisitor || $isStudentPass)
                                                <span class="photo-avatar {{ $isStudentPass ? 'bg-info' : 'bg-primary' }} text-white">
                                                    {{ strtoupper(substr($personName, 0, 1)) }}
                                                </span>
                                            @else
                                                <span class="photo-avatar bg-danger text-white">
                                                    <i class="bi bi-exclamation-triangle-fill"></i>
                                                </span>
                                            @endif
                                        </td>

                                        <!-- Name -->
                                        <td class="fw-semibold {{ $isBadScan ? 'text-danger' : 'text-dark' }}">
                                            @if($isUnknown)
                                                Unregistered Tag
                                            @elseif($isDenied)
                                                {{ $personName }}
                                                <span class="badge text-bg-danger ms-1">{{ match ($log->reason) { 'enrollment_not_confirmed' => 'Not Confirmed', 'daily_limit_reached' => 'Tap Limit Reached', 'archived_student' => 'Archived Student', default => 'Not Enrolled' } }}</span>
                                            @elseif($isExpired)
                                                {{ $personName }}
                                                <span class="badge text-bg-warning text-dark ms-1">{{ $isVisitor ? 'Expired Visitor ID' : 'Expired Card' }}</span>
                                            @else
                                                {{ $personName }}
                                                @if($isVisitor)
                                                    <span class="badge text-bg-info ms-1">Visitor</span>
                                                @elseif($isStudentPass)
                                                    <span class="badge text-bg-info ms-1">Student Temporary Pass</span>
                                                @endif
                                            @endif
                                        </td>

                                        <!-- Student # or Card UID -->
                                        <td class="{{ $isBadScan ? 'text-danger rfid-code fw-semibold' : 'text-muted' }}">
                                            @if($isUnknown)
                                                UID: {{ $log->card_uid ?? 'N/A' }}
                                            @elseif($isStudentPass)
                                                Temporary Pass ID: {{ $studentPass->id_number }}
                                            @elseif($isVisitor)
                                                Visitor ID: {{ $visitor->id_number }}
                                            @elseif($log->student)
                                                {{ $log->student->student_number }}
                                            @else
                                                N/A
                                            @endif
                                        </td>

                                        <!-- Time In -->
                                        <td class="text-dark">
                                            {{ $log->time_in ? \Carbon\Carbon::parse($log->time_in)->timezone(config('app.timezone'))->format('g:i:s A') : '-' }}
                                        </td>

                                        <!-- Time Out -->
                                        <td class="text-muted">
                                            {{ $log->time_out ? \Carbon\Carbon::parse($log->time_out)->timezone(config('app.timezone'))->format('g:i:s A') : '-' }}
                                        </td>

                                        <!-- Status -->
                                        <td>
                                            @if($isUnknown)
                                                <span class="badge rounded-pill text-bg-danger">Unknown</span>
                                            @elseif($isDenied)
                                                <span class="badge rounded-pill text-bg-danger">Denied</span>
                                            @elseif($isExpired)
                                                <span class="badge rounded-pill text-bg-danger">Expired</span>
                                            @elseif($log->time_out)
                                                <span class="badge rounded-pill text-bg-warning text-dark">Out</span>
                                            @else
                                                <span class="badge rounded-pill text-bg-success">In</span>
                                            @endif
                                        </td>

                                        <!-- Enrollment -->
                                        <td>
                                            @if($isUnknown)
                                                <span class="badge text-bg-danger">Not in Database</span>
                                            @elseif($isVisitor)
                                                <span class="badge {{ $isExpired ? 'text-bg-warning text-dark' : 'text-bg-info' }}">
                                                    {{ $isExpired ? 'Visitor Expired' : 'Visitor' }}
                                                </span>
                                            @elseif($isStudentPass)
                                                <span class="badge {{ $isExpired ? 'text-bg-warning text-dark' : 'text-bg-info' }}">
                                                    {{ $isExpired ? 'Temporary Pass Expired' : 'Student Temporary Pass' }}
                                                </span>
                                            @elseif($isExpired)
                                                <span class="badge text-bg-warning text-dark">{{ $log->student ? ucfirst($log->student->card_type) : 'Card' }} Expired</span>
                                            @elseif($log->student)
                                                <span class="badge {{ $log->student->status === 'Enrolled' ? 'text-bg-primary' : 'text-bg-secondary' }}">
                                                    {{ $log->student->status }}
                                                </span>
                                            @else
                                                <span class="badge text-bg-secondary">N/A</span>
                                            @endif
                                        </td>
                                        <td class="pe-4">
                                            @if($log->student_id && !$isUnknown && !$isExpired && !$isDenied)
                                                @if($photoMismatch)
                                                    <span class="badge text-bg-danger" title="{{ e($log->photo_mismatch_reason ?? '') }}">
                                                        <i class="bi bi-flag-fill me-1"></i>Flagged
                                                    </span>
                                                @else
                                                    <button type="button" class="btn btn-sm btn-outline-danger js-flag-mismatch"
                                                        data-flag-url="{{ route('entry-logs.flagPhotoMismatch', $log) }}"
                                                        title="Tapped but person does not match RFID/photo">
                                                        <i class="bi bi-flag me-1"></i>Flag mismatch
                                                    </button>
                                                @endif
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="py-5 text-center text-muted">
                                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                            No entry logs yet. Waiting for the first scan...
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div id="live-feed-pagination" class="card-footer bg-white border-top px-3 px-md-4 py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                        <div class="text-muted small">
                            @if($entryLogs->total() > 0)
                                Showing {{ $entryLogs->firstItem() }} to {{ $entryLogs->lastItem() }} of {{ $entryLogs->total() }} entries
                            @else
                                No entries to show
                            @endif
                        </div>
                        <div>
                            {{ $entryLogs->onEachSide(1)->links('pagination::bootstrap-5') }}
                        </div>
                    </div>
                </div>

                <!-- Alerts & Today's Summary -->
                <div class="row g-3 g-lg-4">
                    <div class="col-12">
                        <div id="alerts-list" class="d-flex flex-column gap-3 h-100">
                            <!-- Alerts -->
                            <div class="card page-card border-start border-4 border-danger">
                                <div class="card-body p-4">
                                    <h2 class="h5 fw-bold text-dark mb-3">
                                        <i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Alerts
                                    </h2>
                                    <div class="d-flex flex-column gap-2">
                                        @if($deniedEntries && count($deniedEntries) > 0)
                                            @foreach($deniedEntries as $denied)
                                                <div class="alert alert-danger py-2 px-3 mb-0 d-flex align-items-start gap-2">
                                                    <i class="bi bi-x-circle-fill mt-1"></i>
                                                    <div>
                                                        <p class="fw-semibold mb-0 small">Invalid RFID Detected</p>
                                                        <p class="mb-0 small">{{ $denied['time'] ?? 'N/A' }}</p>
                                                    </div>
                                                </div>
                                            @endforeach
                                        @else
                                            <p class="text-muted small mb-0">
                                                <i class="bi bi-check-circle-fill text-success me-1"></i>
                                                All systems normal. No alerts.
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Quick Stats -->
                            <div class="card page-card">
                                <div class="card-body p-4">
                                    <h2 class="h5 fw-bold text-dark mb-3">
                                        <i class="bi bi-bar-chart-fill text-success me-2"></i>Today's Summary
                                    </h2>
                                    <div id="summary-box" class="d-flex flex-column gap-2">
                                        <div class="d-flex justify-content-between align-items-center bg-light rounded-3 px-3 py-2">
                                            <span class="text-muted small">Total Entries</span>
                                            <span class="fw-bold fs-5 text-success">{{ $totalEntries ?? 0 }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center bg-light rounded-3 px-3 py-2">
                                            <span class="text-muted small">Currently In</span>
                                            <span class="fw-bold fs-5 text-success">{{ $currentlyIn ?? 0 }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center bg-light rounded-3 px-3 py-2">
                                            <span class="text-muted small">Currently Out</span>
                                            <span class="fw-bold fs-5 text-danger">{{ $currentlyOut ?? 0 }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center bg-light rounded-3 px-3 py-2">
                                            <span class="text-muted small">Sent Messages</span>
                                            <div class="d-flex align-items-center gap-2">
                                                <span id="sent-messages-count" class="fw-bold fs-5 text-success">{{ $sentMessagesCount ?? 0 }}</span>
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-success dropdown-toggle" type="button"
                                                            id="sent-messages-toggle" data-bs-toggle="dropdown"
                                                            data-bs-auto-close="outside" aria-expanded="false">
                                                        <i class="bi bi-envelope-paper me-1"></i>View
                                                    </button>
                                                    <div class="dropdown-menu dropdown-menu-end shadow" id="sent-messages-menu"
                                                         style="min-width: 340px; max-width: min(420px, 90vw); max-height: 320px; overflow-y: auto;"
                                                         aria-labelledby="sent-messages-toggle">
                                                        <h6 class="dropdown-header d-flex justify-content-between align-items-center">
                                                            <span>Messages Sent Today</span>
                                                            <span class="badge text-bg-success">{{ $sentMessagesCount ?? 0 }}</span>
                                                        </h6>
                                                        @forelse($sentMessages as $sent)
                                                            <div class="dropdown-item-text small border-top">
                                                                <div class="d-flex justify-content-between gap-2">
                                                                    <span class="fw-semibold text-dark">
                                                                        {{ $sent->student ? trim($sent->student->first_name.' '.$sent->student->last_name) : 'Unknown student' }}
                                                                    </span>
                                                                    <span class="text-muted text-nowrap">{{ $sent->sent_at?->format('g:i A') }}</span>
                                                                </div>
                                                                <div class="text-muted" style="white-space: normal;">{{ $sent->message }}</div>
                                                            </div>
                                                        @empty
                                                            <div class="dropdown-item-text small text-muted text-center py-3">
                                                                <i class="bi bi-envelope-x d-block fs-5 mb-1"></i>
                                                                No messages sent today.
                                                            </div>
                                                        @endforelse
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

    <!-- Display Current Date/Time -->
    <script>
        function updateDateTime() {
            const now = new Date();
            const options = {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            };
            document.getElementById('dateTime').textContent = now.toLocaleDateString('en-US', options);
        }

        updateDateTime();
        setInterval(updateDateTime, 1000);
    </script>

    <script>
        const refreshIds = [
            'stat-verified', 'stat-visitors', 'stat-denied',
            'live-feed', 'live-feed-pagination', 'alerts-list', 'summary-box'
        ];

        async function refreshDashboard() {
            if (document.hidden) return;   // skip while the tab isn't visible

            try {
                const res = await fetch(window.location.href, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    cache: 'no-store'
                });

                // Session expired: the server redirected to the login page
                if (res.redirected) {
                    window.location.reload();
                    return;
                }
                if (!res.ok) return;

                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');

                // Don't close the sent-messages dropdown while the guard is reading it.
                const sentMessagesMenu = document.getElementById('sent-messages-menu');
                const sentMessagesOpen = sentMessagesMenu && sentMessagesMenu.classList.contains('show');

                refreshIds.forEach(id => {
                    if (id === 'summary-box' && sentMessagesOpen) return;

                    const fresh = doc.getElementById(id);
                    const current = document.getElementById(id);
                    if (fresh && current) {
                        current.innerHTML = fresh.innerHTML;
                    }
                });
            } catch (e) {
                // network hiccup: try again on the next tick
            }
        }

        setInterval(refreshDashboard, 3000);   // every 3 seconds

        document.addEventListener('click', async function (e) {
            const btn = e.target.closest('.js-flag-mismatch');
            if (!btn) return;

            const msg = 'Flag this entry: tapped but the person did not match the RFID/photo?';
            if (!confirm(msg)) return;

            const reason = prompt('Reason (optional):', 'Tapped but did not match the person on the RFID/photo.');
            if (reason === null) return;

            const url = btn.getAttribute('data-flag-url');
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || '{{ csrf_token() }}';

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ reason: reason }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    alert(data.error || data.message || 'Could not flag this entry.');
                    return;
                }
                await refreshDashboard();
            } catch (err) {
                alert('Network error. Please try again.');
            }
        });
    </script>

    @include('partials.idle-logout')

</body>
</html>
