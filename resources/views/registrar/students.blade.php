<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Records - IETI</title>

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

        .rfid-code {
            font-family: var(--bs-font-monospace);
            font-size: .78rem;
            letter-spacing: .02em;
        }

        .page-card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 .125rem .5rem rgba(0, 0, 0, .06);
        }

        .modal-content {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, .18);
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
<body class="bg-gray-100 font-sans min-h-screen">

    <div class="flex min-h-screen">
        {{-- 1. Sidebar Navigation --}}
        @include('partials.sidebar')

        {{-- 2. Main Content Area --}}
        <main class="flex-1 p-3 p-md-4 p-lg-5">

            @if(session('success'))
                <div class="alert alert-success d-flex align-items-center gap-2 shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill"></i>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if($errors->any() && old('form_context') !== 'add')
                <div class="alert alert-danger d-flex align-items-center gap-2 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <!-- Action Header -->
            <div class="card page-card mb-4">
                <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h1 class="h4 fw-bold text-dark mb-1">
                            <i class="bi bi-people-fill text-success me-1"></i> Student Records
                        </h1>
                        <p class="text-muted small mb-0">Manage enrollments, edit information, assign RFID tags, or trigger semester reset.</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-ieti fw-semibold" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="bi bi-person-plus-fill me-1"></i> Add New Student
                        </button>
                        <button type="button" class="btn btn-outline-danger fw-semibold" data-bs-toggle="modal" data-bs-target="#endSemesterModal">
                            <i class="bi bi-calendar-x me-1"></i> End of Semester
                        </button>
                    </div>
                </div>
            </div>

            <!-- Filters & Search -->
            <div class="card page-card mb-4">
                <div class="card-body p-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div class="btn-group" role="group" aria-label="Semester activator">
                            @foreach($semesters as $sem)
                                <a href="{{ route('registrar.students', array_merge(request()->except(['semester', 'page', 'section']), ['semester' => $sem])) }}"
                                   class="btn {{ $activeSemester === $sem ? 'btn-ieti' : 'btn-outline-secondary' }} fw-semibold">
                                    {{ $sem }}
                                    <span class="badge {{ $activeSemester === $sem ? 'text-bg-light text-dark' : 'text-bg-secondary' }} ms-1">
                                        {{ $semesterCounts[$sem] ?? 0 }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                        <p class="small text-muted mb-0">
                            Showing <strong>{{ $students->total() }}</strong> {{ $students->total() === 1 ? 'student' : 'students' }}
                            in <strong>{{ $activeSemester }}</strong>.
                        </p>
                    </div>

                    <form method="GET" action="{{ route('registrar.students') }}" class="row g-2 align-items-center">
                        <input type="hidden" name="semester" value="{{ $activeSemester }}">
                        <div class="col-12 col-lg">
                            <div class="input-group">
                                <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search Name or Student #..." class="form-control">
                            </div>
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <select name="year" id="filter_year" class="form-select">
                                <option value="All Years" {{ request('year', 'All Years') === 'All Years' ? 'selected' : '' }}>All Years</option>
                                <option value="1" {{ request('year') == '1' ? 'selected' : '' }}>Year 1</option>
                                <option value="2" {{ request('year') == '2' ? 'selected' : '' }}>Year 2</option>
                                <option value="3" {{ request('year') == '3' ? 'selected' : '' }}>Year 3</option>
                                <option value="4" {{ request('year') == '4' ? 'selected' : '' }}>Year 4</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <select name="section" id="filter_section" class="form-select">
                                <option value="All Sections">All Sections</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-auto">
                            <button type="submit" class="btn btn-dark fw-semibold w-100">
                                <i class="bi bi-funnel me-1"></i> Filter
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Student Records Table -->
            <div class="card page-card overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4 py-3">Student #</th>
                                <th class="py-3">Name</th>
                                <th class="py-3">Course / Year / Sec</th>
                                <th class="py-3">RFID Tag</th>
                                <th class="py-3">Status</th>
                                <th class="py-3 pe-4 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($students as $student)
                                <tr>
                                    <td class="ps-4 fw-semibold text-dark">{{ $student->student_number ?? 'N/A' }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if($student->photo)
                                                <img src="{{ asset('storage/' . ltrim($student->photo, '/')) }}" alt="{{ $student->first_name }} {{ $student->last_name }}" class="rounded-circle object-fit-cover" style="width:34px;height:34px;">
                                            @else
                                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success fw-bold" style="width:34px;height:34px;">
                                                    {{ strtoupper(substr($student->first_name, 0, 1)) }}{{ strtoupper(substr($student->last_name, 0, 1)) }}
                                                </span>
                                            @endif
                                            <span class="fw-medium text-dark">{{ trim(implode(' ', array_filter([$student->first_name, $student->middle_name, $student->last_name, $student->suffix]))) }}</span>
                                        </div>
                                    </td>
                                    <td class="text-secondary">{{ $student->course }} &middot; Year {{ $student->year_level }} &middot; {{ $student->section }}</td>
                                    <td>
                                        @if($student->rfid_tag)
                                            <span class="badge text-bg-success rfid-code">{{ $student->rfid_tag }}</span>
                                        @else
                                            <span class="badge text-bg-warning">Unassigned</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill {{ $student->status === 'Enrolled' ? 'text-bg-success' : 'text-bg-danger' }}">
                                            {{ $student->status }}
                                        </span>
                                    </td>
                                    <td class="pe-4 text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" onclick="editStudent({{ json_encode($student) }})" class="btn btn-sm btn-outline-primary" title="Edit / RFID">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" title="Archive"
                                                    data-bs-toggle="modal" data-bs-target="#archiveStudentModal"
                                                    data-student-name="{{ $student->first_name }} {{ $student->last_name }}"
                                                    data-archive-url="{{ route('registrar.students.archive', $student->id) }}">
                                                <i class="bi bi-archive"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-5 text-center text-muted">
                                        <i class="bi bi-inbox fs-3 d-block mb-2 text-secondary"></i>
                                        No student records found for {{ $activeSemester }}.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination footer --}}
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3 border-top bg-white">
                    <p class="small text-muted mb-0">
                        @if ($students->total() > 0)
                            Showing <strong>{{ $students->firstItem() }}</strong>–<strong>{{ $students->lastItem() }}</strong>
                            of <strong>{{ $students->total() }}</strong> student record{{ $students->total() === 1 ? '' : 's' }}
                        @else
                            No student records found for {{ $activeSemester }}.
                        @endif
                    </p>

                    {{ $students->onEachSide(1)->links('pagination::bootstrap-5') }}
                </div>
            </div>

        </main>
    </div>

    <!-- Add Student Modal -->
    <div class="modal fade" id="addModal" tabindex="-1" aria-labelledby="addModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="addStudentForm" action="{{ route('registrar.students.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="form_context" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="addModalLabel">Add New Student</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if (old('form_context') === 'add' && $errors->any())
                            <div class="alert alert-danger d-flex align-items-start gap-2 py-2" role="alert">
                                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                                <div>
                                    @foreach ($errors->all() as $error)
                                        <div class="small">{{ $error }}</div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <p class="small text-muted mb-3"><span class="text-danger fw-bold">*</span> Required fields</p>

                        <!-- Student Number -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="add_student_number">Student Number (3 Letters + Numbers) <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                name="student_number"
                                id="add_student_number"
                                placeholder="{{ $latestStudentNumber ? 'e.g., '.$latestStudentNumber : 'e.g., MAR87654320' }}"
                                value="{{ old('student_number') }}"
                                inputmode="text"
                                autocomplete="off"
                                required
                                class="form-control text-uppercase student-number-input"
                            >
                            @if ($latestStudentNumber)
                                <div class="form-text">Most recent student number entered: <span class="font-monospace fw-semibold">{{ $latestStudentNumber }}</span></div>
                            @endif
                            <div class="text-danger small hidden" id="add_student_error">Must be 3 letters followed by numbers (e.g., {{ $latestStudentNumber ?: 'MAR87654320' }})</div>
                            <div class="text-danger small mt-1 d-none" id="add_student_duplicate_error"></div>
                            @error('student_number')
                                <div class="text-danger small mt-1" id="add_student_server_error">{{ $message }}</div>
                            @enderror
                        </div>

                        <!-- Name -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_first_name">First Name <span class="text-danger">*</span></label>
                                <input type="text" name="first_name" id="add_first_name" placeholder="First Name" value="{{ old('first_name') }}" required class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="add_first_error">Letters only (no numbers)</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_middle_name">Middle Name <span class="fw-normal text-muted">(optional)</span></label>
                                <input type="text" name="middle_name" id="add_middle_name" placeholder="Middle Name" value="{{ old('middle_name') }}" class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="add_middle_error">Letters only (no numbers)</div>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_last_name">Last Name <span class="text-danger">*</span></label>
                                <input type="text" name="last_name" id="add_last_name" placeholder="Last Name" value="{{ old('last_name') }}" required class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="add_last_error">Letters only (no numbers)</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_suffix">Suffix <span class="fw-normal text-muted">(optional)</span></label>
                                <input type="text" name="suffix" id="add_suffix" placeholder="e.g., Jr., III" value="{{ old('suffix') }}" maxlength="20" class="form-control">
                            </div>
                        </div>

                        <!-- Course -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="add_course">Course <span class="text-danger">*</span></label>
                            <select name="course" id="add_course" required class="form-select">
                                <option value="">-- Select Course --</option>
                                @foreach(($courses ?? ['BSIT' => 'BSIT (Bachelor of Science in Information Technology)']) as $courseCode => $courseLabel)
                                    <option value="{{ $courseCode }}" @selected(old('course') === $courseCode)>{{ $courseLabel }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="btn btn-link btn-sm px-0 mt-1 text-success fw-semibold" id="add_course_toggle">
                                <i class="bi bi-plus-circle me-1"></i> Add course
                            </button>
                            <div class="d-none mt-1" id="add_course_wrap">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="add_course_input" class="form-control" placeholder="e.g., BSBA" maxlength="50" autocomplete="off">
                                    <button type="button" class="btn btn-ieti" id="add_course_save">Save</button>
                                </div>
                                <div class="small text-muted mt-1">Adds a new course to the dropdown.</div>
                                <div class="small text-danger mt-1 d-none" id="add_course_error"></div>
                            </div>
                        </div>

                        <!-- Year Level, Semester & Section -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_year_level">Year Level <span class="text-danger">*</span></label>
                                <select name="year_level" id="add_year_level" required class="form-select">
                                    <option value="">-- Select Year --</option>
                                    <option value="1" @selected((string) old('year_level') === '1')>1st Year</option>
                                    <option value="2" @selected((string) old('year_level') === '2')>2nd Year</option>
                                    <option value="3" @selected((string) old('year_level') === '3')>3rd Year</option>
                                    <option value="4" @selected((string) old('year_level') === '4')>4th Year</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="add_semester">Semester <span class="text-danger">*</span></label>
                                <select name="semester" id="add_semester" required class="form-select" disabled>
                                    <option value="">-- Select Year First --</option>
                                    @foreach(($semesters ?? ['1st Semester','2nd Semester']) as $sem)
                                        <option value="{{ $sem }}" @selected(old('semester') === $sem)>{{ $sem }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="add_section">Section <span class="text-danger">*</span></label>
                            <select name="section" id="add_section" required class="form-select" disabled>
                                <option value="">-- Select Semester First --</option>
                            </select>
                            <button type="button" class="btn btn-link btn-sm px-0 mt-1 text-success fw-semibold" id="add_section_toggle" disabled>
                                <i class="bi bi-plus-circle me-1"></i> Add section
                            </button>
                            <div class="d-none mt-1" id="add_section_wrap">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="add_section_input" class="form-control" placeholder="e.g., S1D1" maxlength="20" autocomplete="off">
                                    <button type="button" class="btn btn-ieti" id="add_section_save">Save</button>
                                </div>
                                <div class="small text-muted mt-1">Adds to the selected year level and semester.</div>
                                <div class="small text-danger mt-1 d-none" id="add_section_error"></div>
                            </div>
                        </div>

                        <!-- Phone Number -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="add_phone_number">Phone Number <span class="text-danger">*</span></label>
                            <input type="tel" name="phone_number" id="add_phone_number" placeholder="e.g., 09171234567" value="{{ old('phone_number') }}" required class="form-control" autocomplete="off">
                            <div class="text-danger small hidden" id="add_phone_error">Enter a valid PH mobile number (e.g., 09171234567 or +639171234567)</div>
                            <div class="form-text">Receives an SMS confirmation when the student enters the school premises.</div>
                        </div>

                        <!-- RFID Tag -->
                        <div class="rfid-picker" id="add_rfid_picker">
                            <label class="form-label small fw-semibold text-secondary" for="add_rfid_tag">RFID Tag <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" name="rfid_tag" id="add_rfid_tag" placeholder="Scan an RFID tag to assign it" value="{{ old('rfid_tag') }}" class="form-control" autocomplete="off" readonly>
                                <button type="button" class="btn btn-outline-secondary" id="add_rfid_toggle" aria-label="Show RFID scan options">
                                    <i class="bi bi-chevron-down"></i>
                                </button>
                            </div>
                            <div class="text-danger small mt-1 d-none" id="add_rfid_required_error">Scan an RFID tag to assign it.</div>
                            @error('rfid_tag')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                            <div class="rfid-dropdown d-none" id="add_rfid_dropdown">
                                <div class="p-2">
                                    <button type="button" class="btn btn-ieti btn-sm w-100 fw-semibold" id="scan_rfid_btn">
                                        <i class="bi bi-upc-scan me-1"></i> Scan an RFID
                                    </button>
                                    <input type="text" id="scan_rfid_input" class="form-control form-control-sm mt-2 d-none" placeholder="Scan the card, then press Enter" autocomplete="off">
                                    <div class="small text-muted mt-1 d-none" id="scan_rfid_hint">Waiting for an RFID scan...</div>
                                    <div class="small text-danger mt-2 d-none" id="add_rfid_warning"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Student Photo -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="add_photo">Student Photo <span class="text-danger">*</span></label>
                            <input type="file" name="photo" id="add_photo" accept="image/jpeg,image/png,image/webp" required class="form-control">
                            <div class="form-text">Required. Clear photo of the student's face (JPG, PNG, or WebP, max 2 MB).</div>
                            <div class="text-danger small mt-1 d-none" id="add_photo_error">A student photo is required.</div>
                            @error('photo')
                                <div class="text-danger small mt-1">{{ $message }}</div>
                            @enderror
                            <img id="add_photo_preview" src="" alt="Student photo preview" class="mt-2 rounded border d-none" style="width:80px;height:80px;object-fit:cover;">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ieti fw-semibold">Save Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Student / RFID Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="editForm" method="POST" onsubmit="return validateEditForm()">
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="editModalLabel">Edit Student &amp; RFID Tag</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Student Number -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="edit_student_number">Student Number (3 Letters + Numbers)</label>
                            <input type="text" id="edit_student_number" name="student_number" inputmode="text" autocomplete="off" required class="form-control text-uppercase student-number-input">
                            <div class="text-danger small hidden" id="edit_student_error">Must be 3 letters followed by numbers (e.g., MAR87654320)</div>
                        </div>

                        <!-- Name -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_first_name">First Name</label>
                                <input type="text" id="edit_first_name" name="first_name" required class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="edit_first_error">Letters only (no numbers)</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_middle_name">Middle Name <span class="fw-normal text-muted">(optional)</span></label>
                                <input type="text" id="edit_middle_name" name="middle_name" class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="edit_middle_error">Letters only (no numbers)</div>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_last_name">Last Name</label>
                                <input type="text" id="edit_last_name" name="last_name" required class="form-control name-letters-input">
                                <div class="text-danger small hidden" id="edit_last_error">Letters only (no numbers)</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_suffix">Suffix <span class="fw-normal text-muted">(optional)</span></label>
                                <input type="text" id="edit_suffix" name="suffix" placeholder="e.g., Jr., III" maxlength="20" class="form-control">
                            </div>
                        </div>

                        <!-- Course -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="edit_course">Course</label>
                            <select id="edit_course" name="course" required class="form-select">
                                <option value="">-- Select Course --</option>
                                @foreach(($courses ?? ['BSIT' => 'BSIT (Bachelor of Science in Information Technology)']) as $courseCode => $courseLabel)
                                    <option value="{{ $courseCode }}">{{ $courseLabel }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Year Level, Semester & Section -->
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_year_level">Year Level</label>
                                <select id="edit_year_level" name="year_level" required class="form-select">
                                    <option value="">-- Select Year --</option>
                                    <option value="1">1st Year</option>
                                    <option value="2">2nd Year</option>
                                    <option value="3">3rd Year</option>
                                    <option value="4">4th Year</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold text-secondary" for="edit_semester">Semester</label>
                                <select id="edit_semester" name="semester" required class="form-select" disabled>
                                    <option value="">-- Select Year First --</option>
                                    @foreach(($semesters ?? ['1st Semester','2nd Semester']) as $sem)
                                        <option value="{{ $sem }}">{{ $sem }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="edit_section">Section</label>
                            <select id="edit_section" name="section" required class="form-select" disabled>
                                <option value="">-- Select Semester First --</option>
                            </select>
                            <button type="button" class="btn btn-link btn-sm px-0 mt-1 text-success fw-semibold" id="edit_section_toggle" disabled>
                                <i class="bi bi-plus-circle me-1"></i> Add section
                            </button>
                            <div class="d-none mt-1" id="edit_section_wrap">
                                <div class="input-group input-group-sm">
                                    <input type="text" id="edit_section_input" class="form-control" placeholder="e.g., S1D1" maxlength="20" autocomplete="off">
                                    <button type="button" class="btn btn-ieti" id="edit_section_save">Save</button>
                                </div>
                                <div class="small text-muted mt-1">Adds to the selected year level and semester.</div>
                                <div class="small text-danger mt-1 d-none" id="edit_section_error"></div>
                            </div>
                        </div>

                        <!-- Phone Number -->
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary" for="edit_phone_number">Phone Number</label>
                            <input type="tel" id="edit_phone_number" name="phone_number" placeholder="e.g., 09171234567" class="form-control phone-number-input" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" autocomplete="off">
                            <div class="text-danger small hidden" id="edit_phone_error">Enter an 11-digit PH mobile number (e.g., 09171234567)</div>
                        </div>

                        <!-- RFID Tag Assignment -->
                        <div class="rfid-picker mb-3" id="edit_rfid_picker">
                            <label class="form-label small fw-semibold text-secondary" for="edit_rfid_tag">RFID Tag Assignment</label>
                            <div class="input-group">
                                <input type="text" id="edit_rfid_tag" name="rfid_tag" placeholder="Scan an RFID tag to assign it" class="form-control" autocomplete="off" readonly>
                                <button type="button" class="btn btn-outline-secondary" id="edit_rfid_toggle" aria-label="Show RFID scan options">
                                    <i class="bi bi-chevron-down"></i>
                                </button>
                            </div>
                            <div class="rfid-dropdown d-none" id="edit_rfid_dropdown">
                                <div class="p-2">
                                    <button type="button" class="btn btn-ieti btn-sm w-100 fw-semibold" id="edit_scan_rfid_btn">
                                        <i class="bi bi-upc-scan me-1"></i> Scan an RFID
                                    </button>
                                    <input type="text" id="edit_scan_rfid_input" class="form-control form-control-sm mt-2 d-none" placeholder="Scan the card, then press Enter" autocomplete="off">
                                    <div class="small text-muted mt-1 d-none" id="edit_scan_rfid_hint">Waiting for an RFID scan...</div>
                                    <div class="small text-danger mt-2 d-none" id="edit_rfid_warning"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Status -->
                        <div>
                            <label class="form-label small fw-semibold text-secondary" for="edit_status">Status</label>
                            <select id="edit_status" name="status" required class="form-select">
                                <option value="Enrolled">Enrolled</option>
                                <option value="Unenrolled">Unenrolled</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-ieti fw-semibold">Update Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- End of Semester Confirmation Modal -->
    <div class="modal fade" id="endSemesterModal" tabindex="-1" aria-labelledby="endSemesterModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('registrar.students.unenrollAll') }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-danger" id="endSemesterModalLabel">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i> End the current semester?
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            This will affect <strong>{{ $totalStudents }}</strong> active student record{{ $totalStudents === 1 ? '' : 's' }}:
                        </p>
                        <ul class="small text-secondary mb-0">
                            <li>Every active student will be marked <strong>Unenrolled</strong>.</li>
                            <li>All <strong>{{ count($assignedRfidOwners) }}</strong> active RFID tags will be cleared.</li>
                        </ul>
                        <p class="text-danger small fw-semibold mt-3 mb-0">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger fw-semibold">Yes, end semester</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Archive Student Confirmation Modal -->
    <div class="modal fade" id="archiveStudentModal" tabindex="-1" aria-labelledby="archiveStudentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="archiveStudentForm" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-warning-emphasis" id="archiveStudentModalLabel">
                            <i class="bi bi-archive-fill me-2"></i> Archive student record
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            Archive <strong id="archiveStudentName">this student</strong>?
                        </p>
                        <p class="text-secondary small mb-0">
                            The record will be removed from the active student list and moved to the
                            <strong>Archived</strong> tab of the registrar dashboard. Their RFID tag remains assigned to them.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning fw-semibold">Yes, archive student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Bootstrap JS (modals) --}}
    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>

    @include('partials.rfid-duplicate-modal')

    <!-- Modal Logic & Validation -->
    <script>
        function openModal(id) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
        }

        document.getElementById('archiveStudentModal')?.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            if (!button) {
                return;
            }

            document.getElementById('archiveStudentName').textContent = button.dataset.studentName || 'this student';
            document.getElementById('archiveStudentForm').action = button.dataset.archiveUrl;
        });

        function closeModal(id) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).hide();
        }

        const rfidScanModeUrl = '{{ route('registrar.rfid.scan-mode') }}';
        const rfidScanModeCancelUrl = '{{ route('registrar.rfid.scan-mode.cancel') }}';
        const rfidScanLatestUrl = '{{ route('registrar.rfid.scan-latest') }}';
        const csrfToken = document.querySelector('#addModal input[name="_token"]').value;
        const studentNumberCheckUrl = @json(route('registrar.students.check-number'));
        const addStudentForm = document.getElementById('addStudentForm');
        const addStudentDuplicateError = document.getElementById('add_student_duplicate_error');
        let addFormSubmitting = false;
        let addFormChecking = false;

        const assignedRfidOwners = @json($assignedRfidOwners ?? []);
        let activeRfidPicker = null;

        function normalizeRfid(value) {
            return (value || '').replace(/\s+/g, '').toUpperCase();
        }

        // Registration scan mode: while armed, the API captures taps for the
        // registrar instead of adding them to the guard's live entry feed.
        // Only one picker can be armed at a time because the server keeps a
        // single registration context.
        let rfidPollTimer = null;
        let rfidPolling = false;
        let registrationScanArmed = false;
        let lastScanNonce = null;

        function parseJsonResponse(response) {
            return response.ok ? response.json() : null;
        }

        function fetchLatestRfid() {
            return fetch(rfidScanLatestUrl, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            }).then(parseJsonResponse).catch(function () {
                return null;
            });
        }

        function beginRegistrationScan() {
            fetch(rfidScanModeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            }).then(function (response) {
                registrationScanArmed = response.ok;
                startRfidPolling();
            }).catch(function () {
                startRfidPolling();
            });
        }

        function cancelRegistrationScan() {
            stopRfidPolling();

            if (!registrationScanArmed) {
                return;
            }

            registrationScanArmed = false;

            fetch(rfidScanModeCancelUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            }).catch(function () {
                // ignore network errors
            });
        }

        function startRfidPolling() {
            stopRfidPolling();

            rfidPolling = true;
            lastScanNonce = null;

            rfidPollTimer = setInterval(function () {
                if (!rfidPolling || !activeRfidPicker) {
                    return;
                }

                fetchLatestRfid().then(function (latest) {
                    if (!rfidPolling || !activeRfidPicker || !latest || !latest.uid || latest.nonce === lastScanNonce) {
                        return;
                    }

                    lastScanNonce = latest.nonce;
                    registrationScanArmed = false;
                    stopRfidPolling();
                    activeRfidPicker.commit(latest.uid, latest.owner);
                });
            }, 1000);
        }

        function stopRfidPolling() {
            rfidPolling = false;

            if (rfidPollTimer) {
                clearInterval(rfidPollTimer);
                rfidPollTimer = null;
            }
        }

        function createRfidPicker(config) {
            const picker = {
                container: document.getElementById(config.container),
                input: document.getElementById(config.input),
                toggle: document.getElementById(config.toggle),
                dropdown: document.getElementById(config.dropdown),
                scanBtn: document.getElementById(config.scanBtn),
                scanInput: document.getElementById(config.scanInput),
                scanHint: document.getElementById(config.scanHint),
                warning: document.getElementById(config.warning),
                modal: document.getElementById(config.modal),
                scanCommitTimer: null,
                allowedTag: '',

                clearWarning: function () {
                    picker.warning.textContent = '';
                    picker.warning.classList.add('d-none');
                },

                showWarning: function (message) {
                    picker.warning.textContent = message;
                    picker.warning.classList.remove('d-none');
                    picker.openDropdown();
                },

                openDropdown: function () {
                    picker.dropdown.classList.remove('d-none');
                },

                closeDropdown: function () {
                    picker.dropdown.classList.add('d-none');
                    picker.scanInput.classList.add('d-none');
                    picker.scanHint.classList.add('d-none');
                    picker.clearWarning();

                    if (activeRfidPicker === picker) {
                        cancelRegistrationScan();
                    }
                },

                reset: function () {
                    clearTimeout(picker.scanCommitTimer);
                    picker.dropdown.classList.add('d-none');
                    picker.scanInput.value = '';
                    picker.scanInput.classList.add('d-none');
                    picker.scanHint.classList.add('d-none');
                    picker.clearWarning();
                },

                commit: function (value, owner) {
                    if (activeRfidPicker === picker) {
                        cancelRegistrationScan();
                    }

                    const tag = normalizeRfid(value);

                    if (!tag) {
                        return false;
                    }

                    // The student being edited already owns their current tag,
                    // so that tag should not be reported as a duplicate.
                    const assignedOwner = tag === picker.allowedTag
                        ? ''
                        : (owner || assignedRfidOwners[tag]);

                    if (assignedOwner) {
                        picker.input.value = '';
                        picker.scanInput.value = '';
                        picker.scanInput.classList.add('d-none');
                        picker.scanHint.classList.add('d-none');
                        picker.showWarning(tag + ' is already assigned to ' + assignedOwner + '.');
                        showRfidDuplicateModal(tag + ' is already assigned to ' + assignedOwner + '. Please scan a different RFID tag.');

                        return false;
                    }

                    picker.clearWarning();
                    picker.input.value = tag;
                    picker.scanInput.value = '';
                    picker.scanInput.classList.add('d-none');
                    picker.scanHint.classList.add('d-none');
                    picker.dropdown.classList.add('d-none');

                    return true;
                },

                scheduleScanCommit: function (input) {
                    clearTimeout(picker.scanCommitTimer);
                    picker.scanCommitTimer = setTimeout(function () {
                        if (normalizeRfid(input.value)) {
                            picker.commit(input.value);
                        }
                    }, 400);
                }
            };

            picker.input.addEventListener('click', picker.openDropdown);
            picker.input.addEventListener('input', function () {
                picker.clearWarning();
                picker.scheduleScanCommit(picker.input);
            });
            picker.input.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                event.preventDefault();
                picker.commit(picker.input.value);
            });
            picker.toggle.addEventListener('click', function (event) {
                event.preventDefault();

                if (picker.dropdown.classList.contains('d-none')) {
                    picker.openDropdown();
                } else {
                    picker.closeDropdown();
                }
            });
            picker.scanBtn.addEventListener('click', function () {
                activeRfidPicker = picker;
                picker.clearWarning();
                picker.scanInput.value = '';
                picker.scanInput.classList.remove('d-none');
                picker.scanHint.classList.remove('d-none');
                picker.scanInput.focus();
                beginRegistrationScan();
            });
            picker.scanInput.addEventListener('input', function () {
                picker.clearWarning();

                if (activeRfidPicker === picker) {
                    cancelRegistrationScan();
                }

                picker.scheduleScanCommit(picker.scanInput);
            });
            picker.scanInput.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                event.preventDefault();

                if (activeRfidPicker === picker) {
                    cancelRegistrationScan();
                }

                picker.commit(picker.scanInput.value);
            });

            picker.modal.addEventListener('shown.bs.modal', function () {
                activeRfidPicker = picker;
                beginRegistrationScan();
            });
            picker.modal.addEventListener('hidden.bs.modal', function () {
                picker.reset();

                if (activeRfidPicker === picker) {
                    cancelRegistrationScan();
                    activeRfidPicker = null;
                }
            });

            return picker;
        }

        const addRfidPicker = createRfidPicker({
            container: 'add_rfid_picker',
            modal: 'addModal',
            input: 'add_rfid_tag',
            toggle: 'add_rfid_toggle',
            dropdown: 'add_rfid_dropdown',
            scanBtn: 'scan_rfid_btn',
            scanInput: 'scan_rfid_input',
            scanHint: 'scan_rfid_hint',
            warning: 'add_rfid_warning'
        });

        const editRfidPicker = createRfidPicker({
            container: 'edit_rfid_picker',
            modal: 'editModal',
            input: 'edit_rfid_tag',
            toggle: 'edit_rfid_toggle',
            dropdown: 'edit_rfid_dropdown',
            scanBtn: 'edit_scan_rfid_btn',
            scanInput: 'edit_scan_rfid_input',
            scanHint: 'edit_scan_rfid_hint',
            warning: 'edit_rfid_warning'
        });

        document.addEventListener('click', function (event) {
            [addRfidPicker, editRfidPicker].forEach(function (picker) {
                if (!picker.dropdown.classList.contains('d-none') && !picker.container.contains(event.target)) {
                    picker.closeDropdown();
                }
            });
        });

        const SECTIONS_BY_YEAR_SEMESTER = @json($sectionsByYearSemester ?? []);
        const ACTIVE_SEMESTER = @json($activeSemester);

        function allSectionsForSemester(semester) {
            const out = [];
            Object.values(SECTIONS_BY_YEAR_SEMESTER || {}).forEach(function (bySem) {
                ((bySem || {})[semester] || []).forEach(function (s) { out.push(s); });
            });
            return Array.from(new Set(out));
        }

        function sectionsForYearSemesterValue(year, semester) {
            const yearKey = String(year || '');
            const semKey = String(semester || '');
            const byYear = SECTIONS_BY_YEAR_SEMESTER[yearKey] || SECTIONS_BY_YEAR_SEMESTER[Number(yearKey)] || {};
            return byYear[semKey] || [];
        }

        function populateSectionOptions(yearSelect, semesterSelect, sectionSelect, selectedSection) {
            const year = String(yearSelect?.value || '');
            const semester = String(semesterSelect?.value || '');
            const sections = (year && semester) ? sectionsForYearSemesterValue(year, semester) : [];

            sectionSelect.innerHTML = '';

            const placeholder = document.createElement('option');
            placeholder.value = '';
            if (!year) {
                placeholder.textContent = '-- Select Year First --';
            } else if (!semester) {
                placeholder.textContent = '-- Select Semester First --';
            } else {
                placeholder.textContent = '-- Select Section --';
            }
            sectionSelect.appendChild(placeholder);

            sections.forEach(function (section) {
                const option = document.createElement('option');
                option.value = section;
                option.textContent = section;
                sectionSelect.appendChild(option);
            });

            sectionSelect.disabled = !(year && semester) || sections.length === 0;

            if (selectedSection && sections.includes(selectedSection)) {
                sectionSelect.value = selectedSection;
            } else {
                sectionSelect.value = '';
            }
        }

        function populateFilterSectionOptions(selectedSection) {
            const filterYear = document.getElementById('filter_year');
            const filterSection = document.getElementById('filter_section');
            if (!filterYear || !filterSection) return;

            const year = String(filterYear.value || '');
            let sections = [];
            if (year && year !== 'All Years') {
                const bySem = SECTIONS_BY_YEAR_SEMESTER[year] || SECTIONS_BY_YEAR_SEMESTER[String(Number(year))] || {};
                sections = bySem[ACTIVE_SEMESTER] || [];
            } else {
                sections = allSectionsForSemester(ACTIVE_SEMESTER);
            }

            filterSection.innerHTML = '';

            const allOption = document.createElement('option');
            allOption.value = 'All Sections';
            allOption.textContent = 'All Sections';
            filterSection.appendChild(allOption);

            sections.forEach(function (section) {
                const option = document.createElement('option');
                option.value = section;
                option.textContent = section;
                filterSection.appendChild(option);
            });

            if (selectedSection && selectedSection !== 'All Sections' && sections.includes(selectedSection)) {
                filterSection.value = selectedSection;
            } else {
                filterSection.value = 'All Sections';
            }
        }

        const addYearLevel = document.getElementById('add_year_level');
        const addSemester = document.getElementById('add_semester');
        const addSection = document.getElementById('add_section');
        const editYearLevel = document.getElementById('edit_year_level');
        const editSemester = document.getElementById('edit_semester');
        const editSection = document.getElementById('edit_section');
        const filterYear = document.getElementById('filter_year');
        const addSectionStoreUrl = @json(route('registrar.sections.store'));

        const addCourse = document.getElementById('add_course');
        const addCourseWrap = document.getElementById('add_course_wrap');
        const addCourseToggle = document.getElementById('add_course_toggle');
        const addCourseInput = document.getElementById('add_course_input');
        const addCourseSave = document.getElementById('add_course_save');
        const addCourseError = document.getElementById('add_course_error');
        const addCourseStoreUrl = @json(route('registrar.courses.store'));

        function showCourseError(message) {
            if (!addCourseError) return;
            addCourseError.textContent = message;
            addCourseError.classList.toggle('d-none', !message);
        }

        function addCourseOption(course, label) {
            if (!addCourse) return;

            let option = Array.from(addCourse.options).find(function (item) {
                return item.value === course;
            });

            if (!option) {
                option = document.createElement('option');
                option.value = course;
                addCourse.appendChild(option);
            }

            option.textContent = label || course;

            // Keep the edit dropdown in sync without reloading the page.
            const editCourse = document.getElementById('edit_course');
            if (editCourse && !Array.from(editCourse.options).some(function (item) {
                return item.value === course;
            })) {
                const editOption = document.createElement('option');
                editOption.value = course;
                editOption.textContent = label || course;
                editCourse.appendChild(editOption);
            }
        }

        async function saveCourse() {
            const course = (addCourseInput?.value || '').trim().toUpperCase();
            showCourseError('');

            if (!course) {
                showCourseError('Course is required.');
                return;
            }

            if (!/^[A-Z0-9 .&()\/-]+$/.test(course)) {
                showCourseError('Course may contain letters, numbers, spaces, and basic punctuation only.');
                return;
            }

            if (addCourseSave) addCourseSave.disabled = true;

            try {
                const response = await fetch(addCourseStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ course: course })
                });

                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    const message = data?.message || (data?.errors?.course?.[0]) || 'Could not add course.';
                    showCourseError(message);
                    return;
                }

                addCourseOption(data.course, data.courses?.[data.course]);
                addCourse.value = data.course;
                addCourseInput.value = '';
                addCourseWrap?.classList.add('d-none');
            } catch (e) {
                showCourseError('Could not add course. Please try again.');
            } finally {
                if (addCourseSave) addCourseSave.disabled = false;
            }
        }

        addCourseToggle?.addEventListener('click', function () {
            addCourseWrap?.classList.toggle('d-none');
            showCourseError('');

            if (addCourseWrap && !addCourseWrap.classList.contains('d-none')) {
                addCourseInput.value = '';
                addCourseInput?.focus();
            }
        });

        addCourseInput?.addEventListener('input', function () {
            this.value = this.value.toUpperCase().replace(/[^A-Z0-9 .&()\/-]/g, '');
        });

        addCourseInput?.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                saveCourse();
            }
        });

        addCourseSave?.addEventListener('click', saveCourse);

        function syncSemesterState(yearSelect, semesterSelect, sectionSelect) {
            const hasYear = !!yearSelect.value;
            semesterSelect.disabled = !hasYear;
            if (!hasYear) {
                semesterSelect.value = '';
            }
            // When year changes, clear semester/section selection to enforce dependency.
            populateSectionOptions(yearSelect, semesterSelect, sectionSelect);
        }

        function setupSectionAdder(config) {
            const yearSelect = document.getElementById(config.yearId);
            const semesterSelect = document.getElementById(config.semesterId);
            const sectionSelect = document.getElementById(config.sectionId);
            const toggle = document.getElementById(config.toggleId);
            const wrap = document.getElementById(config.wrapId);
            const input = document.getElementById(config.inputId);
            const saveBtn = document.getElementById(config.saveId);
            const error = document.getElementById(config.errorId);

            if (!yearSelect || !semesterSelect || !sectionSelect || !toggle || !wrap || !input || !saveBtn || !error) return null;

            function showError(message) {
                error.textContent = message;
                error.classList.toggle('d-none', !message);
            }

            function setEnabledState() {
                const hasYear = !!yearSelect.value;
                const hasSemester = !!semesterSelect.value;
                semesterSelect.disabled = !hasYear;
                toggle.disabled = !(hasYear && hasSemester);
                saveBtn.disabled = false;
                if (!hasYear) {
                    semesterSelect.value = '';
                }
                if (!(hasYear && hasSemester)) {
                    wrap.classList.add('d-none');
                    input.value = '';
                    showError('');
                }
            }

            toggle.addEventListener('click', function () {
                if (toggle.disabled) return;
                wrap.classList.toggle('d-none');
                showError('');
                if (!wrap.classList.contains('d-none')) input.focus();
            });

            yearSelect.addEventListener('change', function () {
                // Require re-selecting semester when year changes.
                semesterSelect.value = '';
                setEnabledState();
                populateSectionOptions(yearSelect, semesterSelect, sectionSelect);
                showError('');
            });

            semesterSelect.addEventListener('change', function () {
                setEnabledState();
                populateSectionOptions(yearSelect, semesterSelect, sectionSelect);
                showError('');
            });

            async function saveSection() {
                const year = String(yearSelect.value || '');
                const semester = String(semesterSelect.value || '');
                const section = input.value.trim().toUpperCase();
                showError('');

                if (!year) {
                    showError('Select a year level first.');
                    return;
                }
                if (!semester) {
                    showError('Select a semester first.');
                    return;
                }
                if (!section) {
                    showError('Section is required.');
                    return;
                }
                if (!/^[A-Z0-9-]+$/.test(section)) {
                    showError('Section may contain letters, numbers, and hyphens only.');
                    return;
                }

                saveBtn.disabled = true;
                try {
                    const response = await fetch(addSectionStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ year_level: year, semester: semester, section: section })
                    });

                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        const msg = data?.message || (data?.errors?.section?.[0]) || (data?.errors?.semester?.[0]) || (data?.errors?.year_level?.[0]) || 'Could not add section.';
                        showError(msg);
                        return;
                    }

                    // Update local cache (year -> semester -> sections)
                    const yKey = String(year);
                    if (!SECTIONS_BY_YEAR_SEMESTER[yKey]) SECTIONS_BY_YEAR_SEMESTER[yKey] = {};
                    SECTIONS_BY_YEAR_SEMESTER[yKey][semester] = data.sections || sectionsForYearSemesterValue(year, semester);

                    // If backend returned the full map, prefer it.
                    if (data.sections_by_year_semester && typeof data.sections_by_year_semester === 'object') {
                        Object.keys(data.sections_by_year_semester).forEach(function (k) {
                            SECTIONS_BY_YEAR_SEMESTER[k] = data.sections_by_year_semester[k];
                        });
                    }

                    populateSectionOptions(yearSelect, semesterSelect, sectionSelect, section);
                    input.value = '';
                    wrap.classList.add('d-none');
                    populateFilterSectionOptions(filterYear?.value || 'All Sections');
                } catch (e) {
                    showError('Could not add section. Please try again.');
                } finally {
                    saveBtn.disabled = false;
                }
            }

            saveBtn.addEventListener('click', saveSection);
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    saveSection();
                }
            });
            input.addEventListener('input', function () {
                input.value = input.value.toUpperCase().replace(/[^A-Z0-9-]/g, '');
            });

            setEnabledState();
            populateSectionOptions(yearSelect, semesterSelect, sectionSelect);

            return {
                sync() {
                    setEnabledState();
                    wrap.classList.add('d-none');
                    input.value = '';
                    showError('');
                    saveBtn.disabled = false;
                }
            };
        }

        const addSectionAdder = setupSectionAdder({
            yearId: 'add_year_level',
            semesterId: 'add_semester',
            sectionId: 'add_section',
            toggleId: 'add_section_toggle',
            wrapId: 'add_section_wrap',
            inputId: 'add_section_input',
            saveId: 'add_section_save',
            errorId: 'add_section_error'
        });

        @if (old('form_context') === 'add')
            populateSectionOptions(addYearLevel, addSemester, addSection, @json(old('section')));
        @endif

        const editSectionAdder = setupSectionAdder({
            yearId: 'edit_year_level',
            semesterId: 'edit_semester',
            sectionId: 'edit_section',
            toggleId: 'edit_section_toggle',
            wrapId: 'edit_section_wrap',
            inputId: 'edit_section_input',
            saveId: 'edit_section_save',
            errorId: 'edit_section_error'
        });

        filterYear?.addEventListener('change', function () {
            populateFilterSectionOptions();
        });

        populateFilterSectionOptions(@json(request('section', 'All Sections')));

        function editStudent(student) {
            document.getElementById('editForm').action = '/registrar/students/' + student.id;
            document.getElementById('edit_student_number').value = student.student_number || '';
            enforceStudentNumberFormat(document.getElementById('edit_student_number'));
            document.getElementById('edit_first_name').value = student.first_name || '';
            enforceNameFormat(document.getElementById('edit_first_name'));
            const editMiddleName = document.getElementById('edit_middle_name');
            if (editMiddleName) { editMiddleName.value = student.middle_name || ''; enforceNameFormat(editMiddleName); }
            document.getElementById('edit_last_name').value = student.last_name || '';
            enforceNameFormat(document.getElementById('edit_last_name'));
            const editSuffix = document.getElementById('edit_suffix');
            if (editSuffix) { editSuffix.value = student.suffix || ''; }
            document.getElementById('edit_course').value = student.course || 'BSIT';
            document.getElementById('edit_year_level').value = student.year_level || '';
            document.getElementById('edit_semester').value = student.semester || '';
            populateSectionOptions(editYearLevel, editSemester, editSection, student.section || '');
            editSectionAdder?.sync();
            // If semester was empty (legacy records), keep section disabled until semester is chosen.
            if (!document.getElementById('edit_semester').value) {
                populateSectionOptions(editYearLevel, editSemester, editSection, '');
            }
            document.getElementById('edit_phone_number').value = student.phone_number || '';
            enforcePhoneNumberFormat(document.getElementById('edit_phone_number'));
            document.getElementById('edit_rfid_tag').value = student.rfid_tag || '';
            editRfidPicker.allowedTag = normalizeRfid(student.rfid_tag || '');
            editRfidPicker.reset();
            document.getElementById('edit_status').value = student.status || 'Enrolled';
            openModal('editModal');
        }

        // Live input mask: only allow 3 letters followed by numbers.
        function enforceStudentNumberFormat(input) {
            const raw = input.value.toUpperCase();
            let letters = '';
            let digits = '';

            for (const ch of raw) {
                if (letters.length < 3) {
                    if (/[A-Z]/.test(ch)) letters += ch;
                } else if (/[0-9]/.test(ch)) {
                    digits += ch;
                }
            }

            const formatted = letters + digits;
            if (input.value !== formatted) {
                input.value = formatted;
            }
        }

        document.querySelectorAll('.student-number-input').forEach(function (input) {
            input.addEventListener('input', function () {
                enforceStudentNumberFormat(input);
            });
            input.addEventListener('paste', function () {
                setTimeout(function () { enforceStudentNumberFormat(input); }, 0);
            });
            enforceStudentNumberFormat(input);
        });

        // Live filter: names may contain letters, spaces, hyphens, and apostrophes only.
        function enforceNameFormat(input) {
            const cleaned = input.value.replace(/[^a-zA-Z\s'-]/g, '');
            if (input.value !== cleaned) {
                input.value = cleaned;
            }
        }

        document.querySelectorAll('.name-letters-input').forEach(function (input) {
            input.addEventListener('input', function () {
                enforceNameFormat(input);
            });
            input.addEventListener('paste', function () {
                setTimeout(function () { enforceNameFormat(input); }, 0);
            });
            enforceNameFormat(input);
        });

        // Live filter: phone numbers accept digits only and stop at 11 digits.
        // A stored +63 number is converted to its 0-prefixed 11-digit form.
        function enforcePhoneNumberFormat(input) {
            let digits = input.value.replace(/\D/g, '');

            if (digits.length > 2 && digits.startsWith('63')) {
                digits = '0' + digits.slice(2);
            }

            const formatted = digits.slice(0, 11);
            if (input.value !== formatted) {
                input.value = formatted;
            }
        }

        document.querySelectorAll('.phone-number-input').forEach(function (input) {
            input.addEventListener('input', function () {
                enforcePhoneNumberFormat(input);
            });
            input.addEventListener('paste', function () {
                setTimeout(function () { enforcePhoneNumberFormat(input); }, 0);
            });
        });

        // Preview the photo chosen in the Add Student form.
        const addPhotoField = document.getElementById('add_photo');
        if (addPhotoField) {
            addPhotoField.addEventListener('change', function () {
                const preview = document.getElementById('add_photo_preview');
                const file = this.files && this.files[0];

                if (!preview) {
                    return;
                }

                if (!file) {
                    preview.src = '';
                    preview.classList.add('d-none');
                    return;
                }

                preview.src = URL.createObjectURL(file);
                preview.classList.remove('d-none');
            });
        }

        // Validation for Add Form
        function validateAddForm() {
            let valid = true;
            const studentNumberInput = document.getElementById('add_student_number');
            // CSS text-uppercase only changes appearance — normalize the real value before submit.
            const studentNum = studentNumberInput.value.trim().toUpperCase();
            studentNumberInput.value = studentNum;
            const firstName = document.getElementById('add_first_name').value;
            const lastName = document.getElementById('add_last_name').value;

            // Validate Student Number (3 letters followed by numbers)
            const studentRegex = /^[A-Z]{3}\d+$/;
            if (!studentRegex.test(studentNum)) {
                document.getElementById('add_student_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('add_student_error').classList.add('hidden');
            }

            // Validate First Name (letters only)
            const nameRegex = /^[a-zA-Z\s\'-]+$/;
            if (!nameRegex.test(firstName)) {
                document.getElementById('add_first_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('add_first_error').classList.add('hidden');
            }

            // Validate Last Name (letters only)
            if (!nameRegex.test(lastName)) {
                document.getElementById('add_last_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('add_last_error').classList.add('hidden');
            }

            // Validate Phone Number (required, PH mobile format)
            const addPhone = document.getElementById('add_phone_number').value.trim();
            const phoneRegex = /^(?:\+?63|0)9\d{9}$/;
            if (addPhone === '' || !phoneRegex.test(addPhone)) {
                document.getElementById('add_phone_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('add_phone_error').classList.add('hidden');
            }

            // Validate RFID Tag (required)
            const addRfid = document.getElementById('add_rfid_tag').value.trim();
            const rfidRequiredError = document.getElementById('add_rfid_required_error');
            if (addRfid === '') {
                rfidRequiredError.classList.remove('d-none');
                valid = false;
            } else {
                rfidRequiredError.classList.add('d-none');
            }

            // Validate Student Photo (required)
            const addPhotoInput = document.getElementById('add_photo');
            const photoError = document.getElementById('add_photo_error');
            if (!addPhotoInput.files || addPhotoInput.files.length === 0) {
                photoError.classList.remove('d-none');
                valid = false;
            } else {
                photoError.classList.add('d-none');
            }

            return valid;
        }

        function showAddStudentDuplicateError(message) {
            if (!addStudentDuplicateError) {
                return;
            }

            addStudentDuplicateError.textContent = message || '';
            addStudentDuplicateError.classList.toggle('d-none', !message);
        }

        async function handleAddStudentSubmit(event) {
            event.preventDefault();

            if (addFormSubmitting || !addStudentForm) {
                return;
            }

            if (addFormChecking) {
                return;
            }

            if (!addStudentForm.reportValidity()) {
                return;
            }

            if (!validateAddForm()) {
                return;
            }

            addFormChecking = true;

            const studentNumberInput = document.getElementById('add_student_number');
            const studentNumber = studentNumberInput.value.trim().toUpperCase();
            const submitButton = addStudentForm.querySelector('button[type="submit"]');

            showAddStudentDuplicateError('');

            if (submitButton) {
                submitButton.disabled = true;
            }

            try {
                const response = await fetch(
                    studentNumberCheckUrl + '?student_number=' + encodeURIComponent(studentNumber),
                    {
                        headers: { 'Accept': 'application/json' },
                        cache: 'no-store'
                    }
                );

                if (!response.ok) {
                    throw new Error('check failed');
                }

                const data = await response.json();

                if (data.exists) {
                    showAddStudentDuplicateError(data.message || 'This student number already exists in the system.');
                    studentNumberInput.focus();

                    return;
                }

                if (studentNumberInput.value.trim().toUpperCase() !== studentNumber) {
                    showAddStudentDuplicateError('');

                    return;
                }

                addFormSubmitting = true;
                addStudentForm.submit();
            } catch (e) {
                showAddStudentDuplicateError('Could not verify the student number right now. Please try again.');
            } finally {
                addFormChecking = false;

                if (!addFormSubmitting && submitButton) {
                    submitButton.disabled = false;
                }
            }
        }

        addStudentForm?.addEventListener('submit', handleAddStudentSubmit);

        document.getElementById('add_student_number')?.addEventListener('input', function () {
            showAddStudentDuplicateError('');
            document.getElementById('add_student_server_error')?.remove();
        });

        // Validation for Edit Form
        function validateEditForm() {
            let valid = true;
            const studentNumberInput = document.getElementById('edit_student_number');
            // CSS text-uppercase only changes appearance — normalize the real value before submit.
            const studentNum = studentNumberInput.value.trim().toUpperCase();
            studentNumberInput.value = studentNum;
            const firstName = document.getElementById('edit_first_name').value;
            const lastName = document.getElementById('edit_last_name').value;

            // Validate Student Number (3 letters followed by numbers)
            const studentRegex = /^[A-Z]{3}\d+$/;
            if (!studentRegex.test(studentNum)) {
                document.getElementById('edit_student_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('edit_student_error').classList.add('hidden');
            }

            // Validate First Name (letters only)
            const nameRegex = /^[a-zA-Z\s\'-]+$/;
            if (!nameRegex.test(firstName)) {
                document.getElementById('edit_first_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('edit_first_error').classList.add('hidden');
            }

            // Validate Last Name (letters only)
            if (!nameRegex.test(lastName)) {
                document.getElementById('edit_last_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('edit_last_error').classList.add('hidden');
            }

            // Validate Phone Number (optional, 11-digit PH mobile format)
            const editPhone = document.getElementById('edit_phone_number').value.trim();
            const phoneRegex = /^09\d{9}$/;
            if (editPhone !== '' && !phoneRegex.test(editPhone)) {
                document.getElementById('edit_phone_error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('edit_phone_error').classList.add('hidden');
            }

            return valid;
        }

        @if (old('form_context') === 'add' && $errors->any())
            openModal('addModal');
        @endif
    </script>

    @include('partials.auto-refresh')
    @include('partials.idle-logout')

</body>
</html>
