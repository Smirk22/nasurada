<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Temporary Pass List - IETI SEVS</title>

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

        .student-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: .8rem;
            background-color: #0d6efd;
            color: #fff;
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

        .table thead th {
            white-space: nowrap;
            font-size: .72rem;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #6c757d;
        }

        .rfid-code {
            font-family: var(--bs-font-monospace);
            font-size: .8rem;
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
                        <i class="bi bi-person-vcard text-success me-2"></i>Student Temporary Pass List
                    </h1>
                    <p class="text-muted small mb-0">Registered Temporary pass for student and its Rfid Assigned to them</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <a href="{{ route('guard.dashboard') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
                    </a>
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

                <div class="row g-3 g-lg-4 mb-4" data-live-region="student-temp-pass-stats">
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card page-card h-100 border-start border-4 border-primary">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted small fw-semibold mb-1">Active Passes</p>
                                    <p class="display-6 fw-bold text-dark mb-0">{{ $activeCount }}</p>
                                </div>
                                <span class="stat-icon bg-primary-subtle text-primary">
                                    <i class="bi bi-people-fill"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card page-card h-100 border-start border-4 border-secondary">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-muted small fw-semibold mb-1">Removed Students</p>
                                    <p class="display-6 fw-bold text-dark mb-0">{{ $removedCount }}</p>
                                </div>
                                <span class="stat-icon bg-secondary-subtle text-secondary">
                                    <i class="bi bi-person-dash-fill"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Student Temporary Pass Registration -->
                <div class="card page-card mb-4">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold text-dark mb-3">
                            <i class="bi bi-person-vcard text-success me-2"></i>Student Temporary Pass
                        </h2>

                        <form id="temporaryPassForm" action="{{ route('guard.temporary-pass.store') }}" method="POST" class="row g-3">
                            @csrf

                            <input type="hidden" name="student_id" id="student_id" value="{{ old('student_id') }}" required>

                            <!-- Student search -->
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-secondary" for="student_search">Find Student</label>
                                <div class="row g-2">
                                    <div class="col-12 col-lg-6">
                                        <div class="input-group">
                                            <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                                            <input type="text" id="student_search" class="form-control"
                                                   placeholder="Search student name or student #..." autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="col-6 col-lg-3">
                                        <select id="student_year_filter" class="form-select" aria-label="Filter by year">
                                            <option value="All Years">All Years</option>
                                            <option value="1" @selected(old('student_year') === '1')>Year 1</option>
                                            <option value="2" @selected(old('student_year') === '2')>Year 2</option>
                                            <option value="3" @selected(old('student_year') === '3')>Year 3</option>
                                            <option value="4" @selected(old('student_year') === '4')>Year 4</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-lg-3">
                                        <select id="student_section_filter" class="form-select" aria-label="Filter by section">
                                            <option value="All Sections">All Sections</option>
                                            @foreach($sections as $section)
                                                <option value="{{ $section }}" @selected(old('student_section') === $section)>{{ $section }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="small text-muted mt-2" id="student_search_hint">
                                    Type a name or student # to search the student records.
                                </div>
                                <div class="list-group mt-2 d-none" id="student_results"></div>
                            </div>

                            <!-- Selected student -->
                            <div class="col-12 d-none" id="selected_student_card">
                                <div class="border rounded-3 p-3 bg-light">
                                    <div class="d-flex flex-column flex-md-row gap-3 align-items-md-center">
                                        <button type="button" class="btn p-0 border-0 bg-transparent text-center"
                                                id="selected_student_photo_btn" title="Click to enlarge and verify the registered photo">
                                            <img id="selected_student_photo" src="" alt="Registered student photo"
                                                 class="rounded-3 object-fit-cover border" style="width:96px;height:96px;">
                                            <span class="d-block small text-success fw-semibold mt-1">
                                                <i class="bi bi-zoom-in me-1"></i>Click photo to verify
                                            </span>
                                        </button>
                                        <div class="flex-grow-1">
                                            <div class="fw-bold text-dark" id="selected_student_name"></div>
                                            <div class="small text-muted" id="selected_student_details"></div>
                                            <div class="mt-1">
                                                <span class="badge text-bg-secondary" id="selected_student_status"></span>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" id="change_student_btn">
                                            Change Student
                                        </button>
                                    </div>
                                    <div class="form-check mt-3">
                                        <input class="form-check-input" type="checkbox" name="photo_verified"
                                               id="photo_verified" value="1" required disabled>
                                        <label class="form-check-label fw-semibold small" for="photo_verified">
                                            I clicked and checked the registered photo. The person matches this student record.
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Reason -->
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-secondary" for="reason">Reason</label>
                                <select name="reason" id="reason" required class="form-select">
                                    <option value="">Select reason</option>
                                    <option value="loss_of_rfid" @selected(old('reason') === 'loss_of_rfid')>Loss of RFID</option>
                                    <option value="loss_of_id" @selected(old('reason') === 'loss_of_id')>Loss of ID</option>
                                    <option value="forgot_id" @selected(old('reason') === 'forgot_id')>Forgot ID</option>
                                    <option value="forgot_rfid" @selected(old('reason') === 'forgot_rfid')>Forgot RFID</option>
                                    <option value="enrolling" @selected(old('reason') === 'enrolling')>Enrolling</option>
                                </select>
                            </div>

                            <!-- Available RFID Tag -->
                            <div class="col-12 rfid-picker">
                                <label class="form-label small fw-semibold text-secondary" for="temporary_pass_rfid_tag">Assign RFID Tag</label>
                                <div class="input-group">
                                    <input type="text" name="rfid_tag" id="temporary_pass_rfid_tag"
                                           value="{{ old('rfid_tag') }}"
                                           placeholder="Scan an RFID tag to fill this" class="form-control" autocomplete="off" readonly required>
                                    <button type="button" class="btn btn-outline-secondary" id="temporary_pass_rfid_toggle" aria-label="Show RFID scan options">
                                        <i class="bi bi-chevron-down"></i>
                                    </button>
                                </div>
                                <div class="small text-danger mt-1 d-none" id="visitor_rfid_warning"></div>
                                <div class="rfid-dropdown d-none" id="visitor_rfid_dropdown">
                                    <div class="p-2">
                                        <button type="button" class="btn btn-ieti btn-sm w-100 fw-semibold" id="scan_visitor_rfid_btn">
                                            <i class="bi bi-upc-scan me-1"></i> Scan an RFID
                                        </button>
                                        <input type="text" id="scan_visitor_rfid_input" class="form-control form-control-sm mt-2 d-none" placeholder="Scan the card or type the tag, then press Enter" autocomplete="off">
                                        <div class="small text-muted mt-1 d-none" id="scan_visitor_rfid_hint">Waiting for an RFID scan...</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Buttons -->
                            <div class="col-12 d-flex gap-2 pt-1">
                                <button type="submit" id="temporaryPassSubmit" class="btn btn-ieti fw-semibold flex-fill" disabled>
                                    <i class="bi bi-check2-circle me-1"></i>Issue Student Temporary Pass
                                </button>
                                <button type="reset" class="btn btn-outline-secondary fw-semibold flex-fill">
                                    Clear
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Registered photo preview -->
                <div class="modal fade" id="studentPhotoModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="studentPhotoModalTitle">Registered Student Photo</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body text-center">
                                <img id="studentPhotoModalImg" src="" alt="Registered student photo"
                                     class="img-fluid rounded-3 border" style="max-height: 75vh;">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Student Temporary Pass List -->
                <div class="card page-card" data-live-region="student-temp-pass-list">
                    <div class="card-header bg-white border-bottom px-3 px-md-4 py-3">
                        <h2 class="h5 fw-bold text-dark mb-1">
                            <i class="bi bi-list-check text-success me-2"></i>Student Temporary Pass List
                        </h2>
                        <p class="text-muted small mb-0">
                            Every pass is kept here, including removed ones, so each student's tap days stay visible.
                            Removing a pass frees its RFID tag for reuse.
                        </p>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Student</th>
                                    <th class="py-3">ID Type</th>
                                    <th class="py-3">ID Number</th>
                                    <th class="py-3">Reason</th>
                                    <th class="py-3">RFID Tag</th>
                                    <th class="py-3">Taps / Days</th>
                                    <th class="py-3">Status</th>
                                    <th class="py-3">Registered</th>
                                    <th class="py-3 pe-4 text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($visitors as $pass)
                                    @php
                                        $tapDays = $tapDayCounts[$pass->id] ?? 0;
                                        $limitReached = $tapDays >= $maxTapDays;
                                    @endphp
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-2">
                                                @if($pass->student?->photo)
                                                    <img src="{{ asset('storage/' . ltrim($pass->student->photo, '/')) }}"
                                                         alt="{{ $pass->student_name }}"
                                                         class="rounded-circle object-fit-cover"
                                                         style="width:40px;height:40px;">
                                                @else
                                                    <span class="student-avatar">
                                                        {{ strtoupper(substr($pass->student_name, 0, 1)) }}
                                                    </span>
                                                @endif
                                                <div>
                                                    <div class="fw-semibold text-dark">{{ $pass->student_name }}</div>
                                                    <span class="badge text-bg-info">Student</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-muted">
                                            {{ match($pass->id_type) {
                                                'drivers_license' => "Driver's License",
                                                'passport' => 'Passport',
                                                'national_id' => 'National ID',
                                                'registration_card' => 'Registration Card',
                                                'school_id' => 'School ID',
                                                'student_id' => 'Student ID',
                                                default => ucfirst(str_replace('_', ' ', $pass->id_type)),
                                            } }}
                                        </td>
                                        <td class="text-muted">{{ $pass->id_number }}</td>
                                        <td class="text-muted">
                                            {{ $pass->reason ? ucfirst(str_replace('_', ' ', $pass->reason)) : '—' }}
                                        </td>
                                        <td>
                                            <span class="badge text-bg-light border rfid-code">{{ $pass->rfid_tag }}</span>
                                        </td>
                                        <td>
                                            <span class="badge {{ $limitReached ? 'text-bg-danger' : ($tapDays > 0 ? 'text-bg-warning' : 'text-bg-secondary') }}">
                                                {{ $tapDays }} / {{ $maxTapDays }} {{ \Illuminate\Support\Str::plural('day', $tapDays) }}
                                            </span>
                                            <div class="small text-muted mt-1">
                                                {{ $limitReached ? 'No more passes allowed' : ($maxTapDays - $tapDays).' '.\Illuminate\Support\Str::plural('day', $maxTapDays - $tapDays).' left' }}
                                            </div>
                                        </td>
                                        <td>
                                            @if($pass->isActive())
                                                <span class="badge text-bg-success">Active</span>
                                            @else
                                                <span class="badge text-bg-secondary">Removed</span>
                                            @endif
                                        </td>
                                        <td class="text-muted small">
                                            {{ ($pass->registered_at ?? $pass->created_at)?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                        </td>
                                        <td class="pe-4 text-end">
                                            <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                                <form action="{{ route('guard.student-temporary-pass.reset', $pass) }}" method="POST"
                                                      class="d-inline"
                                                      onsubmit="return confirm('Reset the tap days for this student? They will be able to scan up to {{ $maxTapDays }} temporary pass days again.');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-warning" title="Reset tap days used">
                                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                                                    </button>
                                                </form>
                                                @if($pass->isActive())
                                                    <form action="{{ route('guard.student-temporary-pass.destroy', $pass) }}" method="POST"
                                                          class="d-inline"
                                                          onsubmit="return confirm('Remove this student temporary pass? Their RFID tag will be released and treated as unregistered until it is assigned again.');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="bi bi-person-dash me-1"></i>Remove
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="py-5 text-center text-muted">
                                            <i class="bi bi-person-plus fs-3 d-block mb-2"></i>
                                            No student temporary passes yet. Register a student using the form above.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination footer --}}
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3 border-top bg-white">
                        <p class="small text-muted mb-0">
                            @if ($visitors->total() > 0)
                                Showing <strong>{{ $visitors->firstItem() }}</strong>–<strong>{{ $visitors->lastItem() }}</strong>
                                of <strong>{{ $visitors->total() }}</strong> temporary pass{{ $visitors->total() === 1 ? '' : 'es' }}
                            @else
                                No temporary passes found.
                            @endif
                        </p>

                        {{ $visitors->onEachSide(1)->links('pagination::bootstrap-5') }}
                    </div>
                </div>

            </main>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

    @include('partials.rfid-duplicate-modal')

    <!-- Student RFID Picker -->
    <script>
        const visitorForm = document.getElementById('temporaryPassForm');
        const visitorRfidInput = document.getElementById('temporary_pass_rfid_tag');
        const visitorRfidToggle = document.getElementById('temporary_pass_rfid_toggle');
        const visitorRfidDropdown = document.getElementById('visitor_rfid_dropdown');
        const scanVisitorRfidBtn = document.getElementById('scan_visitor_rfid_btn');
        const scanVisitorRfidInput = document.getElementById('scan_visitor_rfid_input');
        const scanVisitorRfidHint = document.getElementById('scan_visitor_rfid_hint');
        const visitorRfidWarning = document.getElementById('visitor_rfid_warning');

        const visitorRfidScanModeUrl = '{{ route('guard.rfid.scan-mode') }}';
        const visitorRfidScanModeCancelUrl = '{{ route('guard.rfid.scan-mode.cancel') }}';
        const visitorRfidScanLatestUrl = '{{ route('guard.rfid.scan-latest') }}';
        const visitorRfidCsrfToken = visitorForm.querySelector('input[name="_token"]').value;
        const assignedRfidOwners = @json($assignedRfidOwners ?? []);

        let visitorScanCommitTimer = null;
        let visitorRfidPollTimer = null;
        let visitorRfidPolling = false;
        let visitorRegistrationArmed = false;
        let visitorRfidScanStarting = false;
        let visitorRfidScanWanted = false;
        let lastVisitorScanNonce = null;

        function normalizeRfid(value) {
            return (value || '').replace(/\s+/g, '').toUpperCase();
        }

        function clearVisitorRfidWarning() {
            visitorRfidWarning.textContent = '';
            visitorRfidWarning.classList.add('d-none');
        }

        function showVisitorRfidWarning(message) {
            visitorRfidWarning.textContent = message;
            visitorRfidWarning.classList.remove('d-none');
        }

        function openVisitorRfidDropdown() {
            visitorRfidDropdown.classList.remove('d-none');
            beginVisitorRegistrationScan();
        }

        function closeVisitorRfidDropdown() {
            visitorRfidDropdown.classList.add('d-none');
            scanVisitorRfidInput.classList.add('d-none');
            scanVisitorRfidHint.classList.add('d-none');
            cancelVisitorRegistrationScan();
        }

        function commitVisitorRfid(value, owner) {
            cancelVisitorRegistrationScan();

            const tag = normalizeRfid(value);

            if (!tag) {
                return false;
            }

            const assignedOwner = owner || assignedRfidOwners[tag];

            if (assignedOwner) {
                visitorRfidInput.value = '';
                scanVisitorRfidInput.value = '';
                scanVisitorRfidInput.classList.add('d-none');
                scanVisitorRfidHint.classList.add('d-none');
                showVisitorRfidWarning(tag + ' is already assigned to ' + assignedOwner + '. Scan another tag.');
                showRfidDuplicateModal(tag + ' is already assigned to ' + assignedOwner + '. Please scan a different RFID tag.');
                openVisitorRfidDropdown();

                return false;
            }

            clearVisitorRfidWarning();

            visitorRfidInput.value = tag;
            scanVisitorRfidInput.value = '';
            scanVisitorRfidInput.classList.add('d-none');
            scanVisitorRfidHint.classList.add('d-none');
            closeVisitorRfidDropdown();

            return true;
        }

        function scheduleVisitorScanCommit(input) {
            clearTimeout(visitorScanCommitTimer);
            visitorScanCommitTimer = setTimeout(function () {
                if (normalizeRfid(input.value)) {
                    commitVisitorRfid(input.value);
                }
            }, 400);
        }

        function parseJsonResponse(response) {
            return response.ok ? response.json() : null;
        }

        function fetchLatestVisitorRfid() {
            return fetch(visitorRfidScanLatestUrl, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            }).then(parseJsonResponse).catch(function () {
                return null;
            });
        }

        function beginVisitorRegistrationScan() {
            visitorRfidScanWanted = true;

            if (visitorRegistrationArmed || visitorRfidPolling || visitorRfidScanStarting) {
                return;
            }

            visitorRfidScanStarting = true;

            fetch(visitorRfidScanModeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': visitorRfidCsrfToken
                }
            }).then(function (response) {
                visitorRfidScanStarting = false;

                if (!visitorRfidScanWanted) {
                    if (response.ok) {
                        visitorRegistrationArmed = true;
                        cancelVisitorRegistrationScan();
                    }

                    return;
                }

                visitorRegistrationArmed = response.ok;
                startVisitorRfidPolling();
            }).catch(function () {
                visitorRfidScanStarting = false;

                if (visitorRfidScanWanted) {
                    startVisitorRfidPolling();
                }
            });
        }

        function cancelVisitorRegistrationScan() {
            visitorRfidScanWanted = false;
            stopVisitorRfidPolling();

            if (!visitorRegistrationArmed) {
                return;
            }

            visitorRegistrationArmed = false;

            fetch(visitorRfidScanModeCancelUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': visitorRfidCsrfToken
                }
            }).catch(function () {
                // ignore network errors
            });
        }

        function startVisitorRfidPolling() {
            stopVisitorRfidPolling();

            visitorRfidPolling = true;
            lastVisitorScanNonce = null;

            visitorRfidPollTimer = setInterval(function () {
                if (!visitorRfidPolling) {
                    return;
                }

                fetchLatestVisitorRfid().then(function (latest) {
                    if (!visitorRfidPolling || !latest || !latest.uid || latest.nonce === lastVisitorScanNonce) {
                        return;
                    }

                    lastVisitorScanNonce = latest.nonce;
                    visitorRegistrationArmed = false;
                    stopVisitorRfidPolling();
                    commitVisitorRfid(latest.uid, latest.owner);
                });
            }, 1000);
        }

        function stopVisitorRfidPolling() {
            visitorRfidPolling = false;

            if (visitorRfidPollTimer) {
                clearInterval(visitorRfidPollTimer);
                visitorRfidPollTimer = null;
            }
        }

        // The tag field is read-only: the UID is only filled in by a scan.
        visitorRfidInput.addEventListener('click', openVisitorRfidDropdown);

        visitorRfidToggle.addEventListener('click', function (event) {
            event.preventDefault();

            if (visitorRfidDropdown.classList.contains('d-none')) {
                openVisitorRfidDropdown();
            } else {
                closeVisitorRfidDropdown();
            }
        });

        scanVisitorRfidBtn.addEventListener('click', function () {
            clearVisitorRfidWarning();
            scanVisitorRfidInput.value = '';
            scanVisitorRfidInput.classList.remove('d-none');
            scanVisitorRfidHint.classList.remove('d-none');
            scanVisitorRfidInput.focus();
            beginVisitorRegistrationScan();
        });

        scanVisitorRfidInput.addEventListener('input', function () {
            clearVisitorRfidWarning();
            cancelVisitorRegistrationScan();
            scheduleVisitorScanCommit(scanVisitorRfidInput);
        });

        scanVisitorRfidInput.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            cancelVisitorRegistrationScan();
            commitVisitorRfid(scanVisitorRfidInput.value);
        });

        document.addEventListener('click', function (event) {
            if (!visitorRfidDropdown.classList.contains('d-none') && !event.target.closest('.rfid-picker')) {
                closeVisitorRfidDropdown();
            }
        });

        visitorForm.addEventListener('reset', function () {
            clearTimeout(visitorScanCommitTimer);
            clearVisitorRfidWarning();
            closeVisitorRfidDropdown();
        });

        // Student Name accepts letters (plus spaces and common name punctuation).
        const visitorNameField = document.querySelector('[data-letters-only]');
        const visitorIdNumberField = document.querySelector('[data-numbers-only]');

        if (visitorNameField) {
            visitorNameField.addEventListener('input', function () {
                this.value = this.value.replace(/[^\p{L}\s.'-]/gu, '');
            });
        }

        // ID Number accepts digits only.
        if (visitorIdNumberField) {
            visitorIdNumberField.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '');
            });
        }
    </script>

    <!-- Student record search and photo verification -->
    <script>
        (function () {
            const form = document.getElementById('temporaryPassForm');

            if (!form) {
                return;
            }

            const searchUrl = @json(route('guard.students.search'));
            const searchInput = document.getElementById('student_search');
            const yearFilter = document.getElementById('student_year_filter');
            const sectionFilter = document.getElementById('student_section_filter');
            const results = document.getElementById('student_results');
            const hint = document.getElementById('student_search_hint');
            const studentIdInput = document.getElementById('student_id');
            const selectedCard = document.getElementById('selected_student_card');
            const selectedName = document.getElementById('selected_student_name');
            const selectedDetails = document.getElementById('selected_student_details');
            const selectedStatus = document.getElementById('selected_student_status');
            const selectedPhoto = document.getElementById('selected_student_photo');
            const selectedPhotoBtn = document.getElementById('selected_student_photo_btn');
            const changeStudentBtn = document.getElementById('change_student_btn');
            const photoVerified = document.getElementById('photo_verified');
            const submitBtn = document.getElementById('temporaryPassSubmit');

            const photoModalEl = document.getElementById('studentPhotoModal');
            const photoModalImg = document.getElementById('studentPhotoModalImg');
            const photoModalTitle = document.getElementById('studentPhotoModalTitle');
            const photoModal = new bootstrap.Modal(photoModalEl);

            let selectedStudent = null;
            let searchTimer = null;

            function showPhotoModal(student) {
                if (!student || !student.photo_url) {
                    return;
                }

                photoModalImg.src = student.photo_url;
                photoModalTitle.textContent = (student.name || 'Student') + ' - Registered Photo';
                photoModal.show();
            }

            function updateSubmitState() {
                submitBtn.disabled = !(selectedStudent && photoVerified.checked);
            }

            function resetVerification() {
                photoVerified.checked = false;
                photoVerified.disabled = true;
                updateSubmitState();
            }

            function clearSelectedStudent() {
                selectedStudent = null;
                studentIdInput.value = '';
                selectedCard.classList.add('d-none');
                selectedPhoto.src = '';
                resetVerification();
            }

            function selectStudent(student) {
                if (!student || !student.eligible) {
                    return;
                }

                selectedStudent = student;
                studentIdInput.value = student.id;
                selectedName.textContent = student.name;
                selectedStatus.textContent = student.status || '';
                selectedStatus.className = 'badge ' + (student.status === 'Enrolled' ? 'text-bg-success' : 'text-bg-secondary');

                selectedDetails.textContent = [
                    student.student_number,
                    student.course,
                    student.year_level ? 'Year ' + student.year_level : null,
                    student.section,
                    student.semester
                ].filter(Boolean).join(' • ');

                selectedPhoto.src = student.photo_url || '';
                selectedCard.classList.remove('d-none');
                results.classList.add('d-none');
                results.innerHTML = '';
                resetVerification();
            }

            function makeResultItem(student) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'list-group-item list-group-item-action d-flex align-items-center gap-3 text-start';
                item.disabled = !student.eligible;

                if (!student.eligible) {
                    item.classList.add('opacity-75');
                }

                const photoWrap = document.createElement('span');
                photoWrap.className = 'flex-shrink-0';

                if (student.photo_url) {
                    const img = document.createElement('img');
                    img.src = student.photo_url;
                    img.alt = student.name;
                    img.className = 'rounded-circle object-fit-cover border';
                    img.style.width = '46px';
                    img.style.height = '46px';
                    img.title = 'Click to enlarge the registered photo';
                    img.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        showPhotoModal(student);
                    });
                    photoWrap.appendChild(img);
                } else {
                    const placeholder = document.createElement('span');
                    placeholder.className = 'd-inline-flex align-items-center justify-content-center rounded-circle bg-secondary-subtle text-secondary fw-bold';
                    placeholder.style.width = '46px';
                    placeholder.style.height = '46px';
                    placeholder.textContent = '?';
                    photoWrap.appendChild(placeholder);
                }

                const info = document.createElement('span');
                info.className = 'flex-grow-1';

                const name = document.createElement('span');
                name.className = 'd-block fw-semibold text-dark';
                name.textContent = student.name || 'Unnamed student';

                const details = document.createElement('span');
                details.className = 'd-block small text-muted';
                details.textContent = [
                    student.student_number,
                    student.course,
                    student.year_level ? 'Year ' + student.year_level : null,
                    student.section,
                    student.status
                ].filter(Boolean).join(' • ');

                info.appendChild(name);
                info.appendChild(details);

                item.appendChild(photoWrap);
                item.appendChild(info);

                const badge = document.createElement('span');

                if (student.eligible) {
                    badge.className = 'badge text-bg-success';
                    badge.textContent = 'Select';
                    item.addEventListener('click', function () {
                        selectStudent(student);
                    });
                } else {
                    badge.className = 'badge text-bg-danger';
                    badge.textContent = 'Missing ' + (student.missing || []).join(', ');
                }

                item.appendChild(badge);

                return item;
            }

            function runStudentSearch() {
                const q = searchInput.value.trim();
                const year = yearFilter.value;
                const section = sectionFilter.value;

                if (!q && year === 'All Years' && section === 'All Sections') {
                    results.classList.add('d-none');
                    results.innerHTML = '';
                    hint.textContent = 'Type a name or student # to search the student records.';
                    return;
                }

                const params = new URLSearchParams({ q: q, year: year, section: section });

                fetch(searchUrl + '?' + params.toString(), {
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
                        const students = data.students || [];
                        results.innerHTML = '';

                        if (!students.length) {
                            results.classList.add('d-none');
                            hint.innerHTML = '<span class="text-danger">No matching student record. Refer the student to the registrar.</span>';
                            return;
                        }

                        hint.innerHTML = '<span class="text-muted">Click a student to select. A student without a name, year level, section, or photo cannot be selected.</span>';

                        students.forEach(function (student) {
                            results.appendChild(makeResultItem(student));
                        });

                        results.classList.remove('d-none');
                    })
                    .catch(function () {
                        results.classList.add('d-none');
                        hint.innerHTML = '<span class="text-danger">Could not search student records right now. Try again.</span>';
                    });
            }

            searchInput.addEventListener('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(runStudentSearch, 300);
            });

            yearFilter.addEventListener('change', runStudentSearch);
            sectionFilter.addEventListener('change', runStudentSearch);

            selectedPhotoBtn.addEventListener('click', function () {
                if (!selectedStudent) {
                    return;
                }

                showPhotoModal(selectedStudent);
                photoVerified.disabled = false;
            });

            photoVerified.addEventListener('change', updateSubmitState);

            changeStudentBtn.addEventListener('click', function () {
                clearSelectedStudent();
                searchInput.focus();
            });

            form.addEventListener('reset', function () {
                window.setTimeout(function () {
                    clearSelectedStudent();
                    searchInput.value = '';
                    yearFilter.value = 'All Years';
                    sectionFilter.value = 'All Sections';
                    results.classList.add('d-none');
                    results.innerHTML = '';
                    hint.textContent = 'Type a name or student # to search the student records.';
                }, 0);
            });

            const initialStudent = @json($selectedStudentPayload);

            if (initialStudent && initialStudent.eligible) {
                selectStudent(initialStudent);
            }
        })();
    </script>
    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
