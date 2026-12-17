<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Temporary Pass Logs - IETI SEVS</title>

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

        body { background-color: #f1f5f9; }

        .page-card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 .125rem .5rem rgba(0, 0, 0, .06);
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

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: .85rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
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
        .table tbody tr { transition: background-color .15s ease; }
    </style>
</head>
<body class="font-sans">

    <div class="flex min-h-screen">
        <!-- Sidebar -->
        @include('partials.sidebar')

        <!-- Main Content -->
        <div class="flex-1 flex flex-col min-w-0">
            <!-- Top Header -->
            <header class="bg-white shadow-sm px-3 px-md-4 py-3 py-md-4 border-bottom border-gray-200">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="stat-icon bg-success bg-opacity-10 text-success">
                            <i class="bi bi-person-badge"></i>
                        </div>
                        <div>
                            <h1 class="h3 fw-bold text-dark mb-1">Temporary Pass Logs</h1>
                            <p class="text-muted small mb-0">Student and visitor temporary passes recorded from the guard dashboard.</p>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge rounded-pill bg-light text-secondary border px-3 py-2 fw-semibold">
                            <i class="bi bi-shield-check me-1"></i> Registrar records
                        </span>
                        <div class="text-end d-none d-sm-block">
                            <p class="fw-semibold text-dark mb-0">{{ auth()->user()->username }}</p>
                            <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                {{ ucfirst(auth()->user()->role) }}
                            </span>
                        </div>
                        <div class="avatar-badge">
                            {{ strtoupper(substr(auth()->user()->username, 0, 1)) }}
                        </div>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 px-3 px-md-4 py-4 py-md-5">

                <!-- Filters -->
                <div class="card page-card mb-4">
                    <div class="card-body p-3 p-md-4">
                        <form method="GET" action="{{ route('registrar.temporary-pass-logs') }}" class="row g-3 align-items-end">
                            <div class="col-12 col-md-5">
                                <label for="pass_search" class="form-label small text-muted fw-semibold text-uppercase mb-1">Search by name</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                                    <input type="text" name="q" id="pass_search" value="{{ $search }}" class="form-control" placeholder="Enter a student or visitor name" autocomplete="off">
                                </div>
                            </div>
                            <div class="col-12 col-md-4">
                                <label for="pass_date" class="form-label small text-muted fw-semibold text-uppercase mb-1">Filter by date</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white"><i class="bi bi-calendar3 text-muted"></i></span>
                                    <input type="date" name="date" id="pass_date" value="{{ $date }}" class="form-control">
                                </div>
                            </div>
                            <div class="col-12 col-md-3 d-flex gap-2">
                                <button type="submit" class="btn btn-ieti flex-fill fw-semibold">
                                    <i class="bi bi-funnel me-1"></i>Filter
                                </button>
                                <a href="{{ route('registrar.temporary-pass-logs') }}" class="btn btn-outline-secondary fw-semibold">
                                    Clear
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Student Temporary Pass Table -->
                <div class="card page-card mb-4" data-live-region="student-temp-pass-logs">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                            <div>
                                <h2 class="h5 fw-bold text-dark mb-1">
                                    <i class="bi bi-mortarboard text-success me-2"></i>Student Temporary Pass Logs
                                </h2>
                                <p class="text-muted small mb-0">Passes issued with Loss of RFID, Loss of ID, or Enrolling as the reason.</p>
                            </div>
                            <span class="badge text-bg-light border text-secondary align-self-start align-self-md-center">
                                {{ $studentPasses->total() }} {{ \Illuminate\Support\Str::plural('record', $studentPasses->total()) }}
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col" class="ps-3">Date</th>
                                        <th scope="col">Student</th>
                                        <th scope="col">ID Number</th>
                                        <th scope="col">Reason</th>
                                        <th scope="col">RFID Tag</th>
                                        <th scope="col">Tap Day</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Time In</th>
                                        <th scope="col" class="pe-3">Time Out</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($studentPasses as $log)
                                        <tr>
                                            <td class="ps-3 small text-secondary">
                                                {{ $log->date ? \Carbon\Carbon::parse($log->date)->format('M d, Y') : '—' }}
                                            </td>
                                            <td>
                                                <div class="fw-semibold text-dark">{{ $log->pass_holder_name ?? $log->studentTemporaryPass->student_name ?? 'Unknown' }}</div>
                                                <div class="small text-muted">
                                                    {{ $log->studentTemporaryPass->visiting_department ? ucwords(str_replace('_', ' ', $log->studentTemporaryPass->visiting_department)) : '—' }}
                                                </div>
                                            </td>
                                            <td class="small text-secondary">
                                                {{ $log->studentTemporaryPass->id_number ?? '—' }}
                                            </td>
                                            <td>
                                                @if($log->studentTemporaryPass?->reason)
                                                    <span class="badge text-bg-info text-dark">{{ ucwords(str_replace('_', ' ', $log->studentTemporaryPass->reason)) }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                <span class="badge text-bg-light border font-monospace">{{ $log->studentTemporaryPass->rfid_tag ?? $log->card_uid }}</span>
                                            </td>
                                            <td>
                                                @if($log->tapDayNumber())
                                                    <span class="badge {{ $log->tapDayNumber() >= \App\Models\StudentTemporaryPass::MAX_TAP_DAYS ? 'text-bg-danger' : 'text-bg-warning' }}">
                                                        Day {{ $log->tapDayNumber() }} / {{ \App\Models\StudentTemporaryPass::MAX_TAP_DAYS }}
                                                    </span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($log->time_out)
                                                    <span class="badge text-bg-secondary">Out</span>
                                                @else
                                                    <span class="badge text-bg-success">In</span>
                                                @endif
                                            </td>
                                            <td class="small text-secondary">{{ $log->time_in ? \Carbon\Carbon::parse($log->time_in)->format('h:i:s A') : '—' }}</td>
                                            <td class="pe-3 small text-secondary">{{ $log->time_out ? \Carbon\Carbon::parse($log->time_out)->format('h:i:s A') : '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted small">
                                                <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                                No student temporary pass logs found.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-center mt-3">
                            {{ $studentPasses->onEachSide(1)->links('pagination::bootstrap-5') }}
                        </div>
                    </div>
                </div>

                <!-- Visitor Temporary Pass Table -->
                <div class="card page-card" data-live-region="visitor-temp-pass-logs">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                            <div>
                                <h2 class="h5 fw-bold text-dark mb-1">
                                    <i class="bi bi-person-vcard text-success me-2"></i>Visitor Temporary Pass Logs
                                </h2>
                                <p class="text-muted small mb-0">Visitor passes registered from the Visitor's Temporary Pass tab.</p>
                            </div>
                            <span class="badge text-bg-light border text-secondary align-self-start align-self-md-center">
                                {{ $visitorPasses->total() }} {{ \Illuminate\Support\Str::plural('record', $visitorPasses->total()) }}
                            </span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col" class="ps-3">Date</th>
                                        <th scope="col">Visitor</th>
                                        <th scope="col">ID Number</th>
                                        <th scope="col">Visiting</th>
                                        <th scope="col">RFID Tag</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Time In</th>
                                        <th scope="col" class="pe-3">Time Out</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($visitorPasses as $log)
                                        <tr>
                                            <td class="ps-3 small text-secondary">
                                                {{ $log->date ? \Carbon\Carbon::parse($log->date)->format('M d, Y') : '—' }}
                                            </td>
                                            <td>
                                                <div class="fw-semibold text-dark">{{ $log->visitor->visitor_name ?? 'Unknown' }}</div>
                                                <div class="small text-muted">
                                                    {{ $log->visitor->id_type ? ucwords(str_replace('_', ' ', $log->visitor->id_type)) : '—' }}
                                                </div>
                                            </td>
                                            <td class="small text-secondary">{{ $log->visitor->id_number ?? '—' }}</td>
                                            <td class="small text-secondary">
                                                {{ $log->visitor->visiting_department ? ucwords(str_replace('_', ' ', $log->visitor->visiting_department)) : '—' }}
                                            </td>
                                            <td>
                                                <span class="badge text-bg-light border font-monospace">{{ $log->visitor->rfid_tag ?? $log->card_uid }}</span>
                                            </td>
                                            <td>
                                                @if($log->time_out)
                                                    <span class="badge text-bg-secondary">Out</span>
                                                @else
                                                    <span class="badge text-bg-success">In</span>
                                                @endif
                                            </td>
                                            <td class="small text-secondary">{{ $log->time_in ? \Carbon\Carbon::parse($log->time_in)->format('h:i:s A') : '—' }}</td>
                                            <td class="pe-3 small text-secondary">{{ $log->time_out ? \Carbon\Carbon::parse($log->time_out)->format('h:i:s A') : '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted small">
                                                <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                                No visitor temporary pass logs found.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-center mt-3">
                            {{ $visitorPasses->onEachSide(1)->links('pagination::bootstrap-5') }}
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
