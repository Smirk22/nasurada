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

                <div class="row g-3 g-lg-4 mb-4">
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
                        <p class="text-muted small mb-3">
                            A student may use a temporary pass for up to
                            <strong>{{ $maxTapDays }} tap days</strong>. Once the limit is reached,
                            the same student name can no longer be registered.
                        </p>

                        <form id="temporaryPassForm" action="{{ route('guard.temporary-pass.store') }}" method="POST" class="row g-3">
                            @csrf

                            <!-- Full Name -->
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-secondary" for="student_name">Student Name</label>
                                <input type="text" name="student_name" id="student_name" required
                                       class="form-control" placeholder="Student name" autocomplete="name" data-letters-only>
                            </div>

                            <!-- ID Type & Number -->
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold text-secondary" for="id_type">ID Type</label>
                                <select name="id_type" id="id_type" required class="form-select">
                                    <option value="">Select ID</option>
                                    <option value="school_id">School ID</option>
                                    <option value="student_id">Student ID</option>
                                    <option value="national_id">National ID</option>
                                    <option value="drivers_license">Driver's License</option>
                                    <option value="passport">Passport</option>
                                    <option value="registration_card">Registration Card</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small fw-semibold text-secondary" for="id_number">ID Number</label>
                                <input type="text" name="id_number" id="id_number" required
                                       class="form-control" placeholder="ID #"
                                       inputmode="numeric" pattern="[0-9]*" data-numbers-only>
                            </div>

                            <!-- Visiting -->
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-secondary" for="visiting_department">Visiting</label>
                                <select name="visiting_department" id="visiting_department" required class="form-select">
                                    <option value="">Department</option>
                                    <option value="registrar">Registrar</option>
                                    <option value="admin">Administration</option>
                                    <option value="faculty">Faculty</option>
                                </select>
                            </div>

                            <!-- Reason -->
                            <div class="col-12">
                                <label class="form-label small fw-semibold text-secondary" for="reason">Reason</label>
                                <select name="reason" id="reason" required class="form-select">
                                    <option value="">Select reason</option>
                                    <option value="loss_of_rfid">Loss of RFID</option>
                                    <option value="loss_of_id">Loss of ID</option>
                                    <option value="forgot_id">Forgot ID</option>
                                    <option value="forgot_rfid">Forgot RFID</option>
                                    <option value="enrolling">Enrolling</option>
                                </select>
                            </div>

                            <!-- Available RFID Tag -->
                            <div class="col-12 rfid-picker">
                                <label class="form-label small fw-semibold text-secondary" for="temporary_pass_rfid_tag">Assign RFID Tag</label>
                                <div class="input-group">
                                    <input type="text" name="rfid_tag" id="temporary_pass_rfid_tag" placeholder="Scan an RFID tag to fill this" class="form-control" autocomplete="off" readonly required>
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
                                <button type="submit" class="btn btn-ieti fw-semibold flex-fill">
                                    <i class="bi bi-check2-circle me-1"></i>Issue Student Temporary Pass
                                </button>
                                <button type="reset" class="btn btn-outline-secondary fw-semibold flex-fill">
                                    Clear
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Student Temporary Pass List -->
                <div class="card page-card">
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
                                    <th class="py-3">Visiting</th>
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
                                        $nameKey = \App\Models\StudentTemporaryPass::normalizeName($pass->student_name);
                                        $tapDays = $tapDayCounts[$nameKey] ?? 0;
                                        $limitReached = $tapDays >= $maxTapDays;
                                    @endphp
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="student-avatar">
                                                    {{ strtoupper(substr($pass->student_name, 0, 1)) }}
                                                </span>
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
                                            {{ ucfirst(str_replace('_', ' ', $pass->visiting_department)) }}
                                        </td>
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
                                            {{ $pass->created_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                        </td>
                                        <td class="pe-4 text-end">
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
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="py-5 text-center text-muted">
                                            <i class="bi bi-person-plus fs-3 d-block mb-2"></i>
                                            No student temporary passes yet. Register a student using the form above.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-center mt-3 px-3 pb-3">
                        {{ $visitors->onEachSide(1)->links('pagination::bootstrap-5') }}
                    </div>
                </div>

            </main>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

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
                window.alert('This rfid is already registered');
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
    @include('partials.idle-logout')

</body>
</html>
