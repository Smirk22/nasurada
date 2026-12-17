<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visitor's Temporary Pass - IETI SEVS</title>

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

        .id-type-select {
            position: relative;
        }

        .id-type-trigger {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            padding-right: .75rem;
            text-align: left;
            background-color: #fff;
            background-image: none;
            cursor: pointer;
        }

        .id-type-trigger.is-invalid {
            border-color: #dc3545;
        }

        .id-type-caret {
            font-size: .75rem;
            color: #6c757d;
            transition: transform .15s ease;
        }

        .id-type-trigger[aria-expanded="true"] .id-type-caret {
            transform: rotate(180deg);
        }

        /* Anchored to the field so it stays directly below it and moves with
           the page while scrolling. */
        .id-type-list {
            position: absolute;
            top: calc(100% + .25rem);
            left: 0;
            right: 0;
            z-index: 1090;
            margin: 0;
            padding: .25rem 0;
            list-style: none;
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: .5rem;
            box-shadow: 0 .5rem 1.5rem rgba(0, 0, 0, .15);
            max-height: 320px;
            overflow-y: auto;
            overscroll-behavior: contain;
        }

        .id-type-list[hidden] {
            display: none;
        }

        .id-type-option {
            padding: .5rem .75rem;
            font-size: .95rem;
            color: #212529;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .id-type-option:hover,
        .id-type-option.is-active {
            background-color: #e9f5ee;
            color: var(--ieti-green);
        }

        .id-type-option[aria-selected="true"] {
            font-weight: 600;
            background-color: #e9f5ee;
            color: var(--ieti-green);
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
                        <i class="bi bi-person-vcard text-success me-2"></i>Visitor's Temporary Pass
                    </h1>
                    <p class="text-muted small mb-0">Register a temporary pass for visitors and assign an RFID tag.</p>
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

                <div class="row g-4">
                    <div class="col-12">
                        <div class="card page-card" data-live-region="visitor-temp-pass-list">
                            <div class="card-body p-4">
                                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                                    <div>
                                        <h2 class="h5 fw-bold text-dark mb-1">
                                            <i class="bi bi-clock-history text-success me-2"></i>Visitor Temporary Pass List
                                        </h2>
                                        <p class="text-muted small mb-0">Full list of visitor temporary pass scans. Records are kept across days.</p>
                                    </div>
                                    <span class="badge text-bg-light border text-secondary align-self-start align-self-md-center">
                                        {{ $visitorPasses->count() }} {{ \Illuminate\Support\Str::plural('record', $visitorPasses->count()) }}
                                    </span>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th scope="col" class="ps-3 small text-uppercase text-secondary fw-semibold">Date</th>
                                                <th scope="col" class="small text-uppercase text-secondary fw-semibold">Visitor</th>
                                                <th scope="col" class="small text-uppercase text-secondary fw-semibold">RFID Tag</th>
                                                <th scope="col" class="small text-uppercase text-secondary fw-semibold">Status</th>
                                                <th scope="col" class="small text-uppercase text-secondary fw-semibold">Time In</th>
                                                <th scope="col" class="pe-3 small text-uppercase text-secondary fw-semibold">Time Out</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($visitorPasses as $pass)
                                                <tr>
                                                    <td class="ps-3 small text-secondary">
                                                        {{ $pass->date ? \Carbon\Carbon::parse($pass->date)->format('M d, Y') : '—' }}
                                                    </td>
                                                    <td>
                                                        <div class="fw-semibold text-dark">{{ $pass->visitor->visitor_name ?? 'Unknown' }}</div>
                                                        <div class="small text-muted">
                                                            {{ $pass->visitor->visiting_department ? ucwords(str_replace('_', ' ', $pass->visitor->visiting_department)) : '—' }}
                                                        </div>
                                                    </td>
                                                    <td>
                                                        @if($pass->visitor?->rfid_tag)
                                                            <span class="badge text-bg-light border font-monospace">{{ $pass->visitor->rfid_tag }}</span>
                                                        @else
                                                            <span class="text-muted">—</span>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if($pass->time_out)
                                                            <span class="badge text-bg-secondary">Out</span>
                                                        @else
                                                            <span class="badge text-bg-success">In</span>
                                                        @endif
                                                    </td>
                                                    <td class="small text-secondary">{{ $pass->time_in ? \Carbon\Carbon::parse($pass->time_in)->format('h:i:s A') : '—' }}</td>
                                                    <td class="pe-3 small text-secondary">{{ $pass->time_out ? \Carbon\Carbon::parse($pass->time_out)->format('h:i:s A') : '—' }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="6" class="text-center py-4 text-muted small">
                                                        <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                                        No visitor temporary passes recorded yet.
                                                    </td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card page-card">
                            <div class="card-body p-4">
                                <h2 class="h5 fw-bold text-dark mb-3">
                                    <i class="bi bi-person-vcard text-success me-2"></i>Register Temporary Pass
                                </h2>

                                <form id="temporaryPassForm" action="{{ route('guard.visitor.store') }}" method="POST" class="row g-3">
                                    @csrf

                                    <!-- Full Name -->
                                    <div class="col-12">
                                        <label class="form-label small fw-semibold text-secondary" for="visitor_name">Full Name</label>
                                        <input type="text" name="visitor_name" id="visitor_name" required
                                               class="form-control" placeholder="Visitor name"
                                               autocomplete="name" data-letters-only>
                                    </div>

                                    <!-- ID Type & Number -->
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-semibold text-secondary" for="id_type_trigger">ID Type</label>
                                        <div class="id-type-select" id="id_type_field">
                                            <input type="hidden" name="id_type" id="id_type" value="">
                                            <button type="button" class="form-select id-type-trigger" id="id_type_trigger"
                                                    aria-haspopup="listbox" aria-expanded="false" aria-controls="id_type_list"
                                                    aria-required="true">
                                                <span class="id-type-label text-muted" id="id_type_label">Select ID</span>
                                                <i class="bi bi-chevron-down id-type-caret" aria-hidden="true"></i>
                                            </button>
                                            <ul class="id-type-list" id="id_type_list" role="listbox" aria-label="ID Type" hidden>
                                                <li role="option" class="id-type-option" data-value="national_id" tabindex="-1">National ID (PhilSys)</li>
                                                <li role="option" class="id-type-option" data-value="umid" tabindex="-1">UMID (Unified Multi-Purpose ID)</li>
                                                <li role="option" class="id-type-option" data-value="drivers_license" tabindex="-1">Driver's License</li>
                                                <li role="option" class="id-type-option" data-value="passport" tabindex="-1">Passport</li>
                                                <li role="option" class="id-type-option" data-value="postal_id" tabindex="-1">Postal ID</li>
                                                <li role="option" class="id-type-option" data-value="voters_id" tabindex="-1">Voter's ID / Certification</li>
                                                <li role="option" class="id-type-option" data-value="prc_id" tabindex="-1">PRC ID</li>
                                                <li role="option" class="id-type-option" data-value="philhealth_id" tabindex="-1">PhilHealth ID</li>
                                                <li role="option" class="id-type-option" data-value="pagibig_id" tabindex="-1">Pag-IBIG ID</li>
                                                <li role="option" class="id-type-option" data-value="sss_id" tabindex="-1">SSS ID</li>
                                                <li role="option" class="id-type-option" data-value="gsis_id" tabindex="-1">GSIS ID</li>
                                                <li role="option" class="id-type-option" data-value="tin_id" tabindex="-1">TIN ID</li>
                                                <li role="option" class="id-type-option" data-value="senior_citizen_id" tabindex="-1">Senior Citizen ID</li>
                                                <li role="option" class="id-type-option" data-value="pwd_id" tabindex="-1">PWD ID</li>
                                                <li role="option" class="id-type-option" data-value="solo_parent_id" tabindex="-1">Solo Parent ID</li>
                                                <li role="option" class="id-type-option" data-value="barangay_id" tabindex="-1">Barangay ID</li>
                                                <li role="option" class="id-type-option" data-value="company_id" tabindex="-1">Company / Employee ID</li>
                                                <li role="option" class="id-type-option" data-value="school_id" tabindex="-1">School / Student ID</li>
                                                <li role="option" class="id-type-option" data-value="acr_icard" tabindex="-1">ACR I-Card</li>
                                                <li role="option" class="id-type-option" data-value="ofw_id" tabindex="-1">OFW / OWWA ID</li>
                                                <li role="option" class="id-type-option" data-value="sirb" tabindex="-1">Seafarer's Book (SIRB)</li>
                                                <li role="option" class="id-type-option" data-value="registration_card" tabindex="-1">Registration Card</li>
                                            </ul>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label small fw-semibold text-secondary" for="id_number">ID Number</label>
                                        <input type="text" name="id_number" id="id_number" required
                                               class="form-control" placeholder="ID #"
                                               inputmode="text" autocomplete="off" data-id-number>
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
                                            <i class="bi bi-check2-circle me-1"></i>Issue Temporary Pass
                                        </button>
                                        <button type="reset" class="btn btn-outline-secondary fw-semibold flex-fill">
                                            Clear
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            </main>
        </div>
    </div>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

    @include('partials.rfid-duplicate-modal')

    <!-- Visitor RFID Picker -->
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

        // Custom ID Type dropdown. It is positioned below the field when it
        // opens and is kept fixed in the viewport so scrolling the page does
        // not move it while it is open.
        (function initIdTypeDropdown() {
            const field = document.getElementById('id_type_field');
            const trigger = document.getElementById('id_type_trigger');
            const hiddenInput = document.getElementById('id_type');
            const label = document.getElementById('id_type_label');
            const list = document.getElementById('id_type_list');

            if (!field || !trigger || !hiddenInput || !label || !list) {
                return;
            }

            const options = Array.from(list.querySelectorAll('.id-type-option'));
            let activeIndex = -1;

            function setActive(index) {
                if (!options.length) {
                    return;
                }

                activeIndex = (index + options.length) % options.length;

                options.forEach(function (option, optionIndex) {
                    option.classList.toggle('is-active', optionIndex === activeIndex);
                });

                if (options[activeIndex]) {
                    options[activeIndex].scrollIntoView({ block: 'nearest' });
                }
            }

            function selectOption(option) {
                if (!option) {
                    return;
                }

                hiddenInput.value = option.dataset.value;
                label.textContent = option.textContent.trim();
                label.classList.remove('text-muted');
                trigger.classList.remove('is-invalid');

                options.forEach(function (item) {
                    item.setAttribute('aria-selected', item === option ? 'true' : 'false');
                });

                close();
            }

            function open() {
                list.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');

                const selectedIndex = options.findIndex(function (option) {
                    return option.dataset.value === hiddenInput.value;
                });

                setActive(selectedIndex >= 0 ? selectedIndex : 0);
            }

            function close() {
                list.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
                activeIndex = -1;
                options.forEach(function (option) {
                    option.classList.remove('is-active');
                });
            }

            trigger.addEventListener('click', function (event) {
                event.preventDefault();

                if (list.hidden) {
                    open();
                } else {
                    close();
                }
            });

            trigger.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();

                    if (list.hidden) {
                        open();
                        return;
                    }

                    setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
                } else if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();

                    if (list.hidden) {
                        open();
                    } else {
                        selectOption(options[activeIndex]);
                    }
                } else if (event.key === 'Escape') {
                    close();
                }
            });

            options.forEach(function (option) {
                option.addEventListener('click', function () {
                    selectOption(option);
                });
            });

            list.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    setActive(activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
                } else if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    selectOption(options[activeIndex]);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    close();
                    trigger.focus();
                }
            });

            // Close on outside click only.
            document.addEventListener('click', function (event) {
                if (!list.hidden && !field.contains(event.target) && !list.contains(event.target)) {
                    close();
                }
            });

            // The hidden input is not checked by native "required" validation,
            // so block submission until an ID type is chosen.
            visitorForm.addEventListener('submit', function (event) {
                if (!hiddenInput.value) {
                    event.preventDefault();
                    trigger.classList.add('is-invalid');
                    open();
                    trigger.focus();
                }
            });

            visitorForm.addEventListener('reset', function () {
                hiddenInput.value = '';
                label.textContent = 'Select ID';
                label.classList.add('text-muted');
                trigger.classList.remove('is-invalid');
                options.forEach(function (option) {
                    option.setAttribute('aria-selected', 'false');
                });
                close();
            });
        })();

        // Full Name accepts letters (plus spaces and common name punctuation).
        const visitorNameField = document.querySelector('[data-letters-only]');
        const visitorIdNumberField = document.querySelector('[data-id-number]');

        if (visitorNameField) {
            visitorNameField.addEventListener('input', function () {
                this.value = this.value.replace(/[^\p{L}\s.'-]/gu, '');
            });
        }

        // ID Number accepts letters, digits, spaces and hyphens so government IDs
        // such as passports, PRC IDs and UMIDs can be entered.
        if (visitorIdNumberField) {
            visitorIdNumberField.addEventListener('input', function () {
                this.value = this.value.replace(/[^A-Za-z0-9\s-]/g, '');
            });
        }
    </script>
    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
