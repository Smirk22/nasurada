<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin - {{ $settings['site_name'] }}</title>
    <script src="{{ asset('vendor/tailwind/tailwind.js') }}"></script>
    <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
    <style>
        .bg-ieti-green { background-color: #064e29; }
        .text-ieti-green { color: #064e29; }
        .inner-scroll { scrollbar-width: thin; }
        .inner-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
        .inner-scroll::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 9999px; }
        .sa-tab-link.is-active { background: #ffffff; color: #064e29; font-weight: 700; box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08); }
    </style>
</head>
<body class="bg-gray-100 font-sans">

<div class="flex min-h-screen">
    @include('partials.sidebar')

    <div class="flex-1 flex flex-col min-w-0">
        <header class="bg-white shadow px-8 py-6 border-b border-gray-200 shrink-0">
            <div class="flex flex-wrap justify-between items-center gap-3">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800">Super Admin Control Center</h1>
                    <p class="text-sm text-gray-500 mt-1">Full system overview, accounts, audit trail, backups and settings.</p>
                </div>
                <div class="text-right">
                    <span class="inline-block px-3 py-1 rounded-full bg-indigo-100 text-indigo-800 text-xs font-bold uppercase tracking-wide">Super Admin</span>
                    <p class="text-xs text-gray-500 mt-1">{{ auth()->user()->name }} ({{ auth()->user()->username }})</p>
                </div>
            </div>
        </header>

        <main class="flex-1 px-8 py-6 flex flex-col gap-4">
            @if(session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-xl shadow-sm shrink-0">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl shadow-sm shrink-0 text-sm">
                    {{ $errors->first() }}
                </div>
            @endif

            <!-- Tabs moved to the sidebar under Control Center -->

            <!-- Overview -->
            <section id="tab-overview" class="flex flex-col gap-4">
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 shrink-0">
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Accounts</span>
                        <div class="text-3xl font-extrabold text-ieti-green mt-1" data-live-region="sa-accounts-count">{{ $stats['accounts'] }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">All staff</span>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Super Admins</span>
                        <div class="text-3xl font-extrabold text-indigo-600 mt-1" data-live-region="sa-superadmins-count">{{ $stats['superadmins'] }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">Highest privilege</span>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Students</span>
                        <div class="text-3xl font-extrabold text-blue-600 mt-1" data-live-region="sa-students-count">{{ $stats['students'] }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">Enrolled & unenrolled</span>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Entries Today</span>
                        <div class="text-3xl font-extrabold text-emerald-700 mt-1" data-live-region="sa-entries-today">{{ $stats['entries_today'] }}</div>
                        <span class="text-xs text-gray-500 mt-1 font-medium">All scan statuses</span>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <span class="text-xs font-semibold text-gray-500 uppercase">Alerts Today</span>
                        <div class="text-3xl font-extrabold text-red-600 mt-1" data-live-region="sa-alerts-today">{{ $stats['alerts_today'] }}</div>
                        <span class="text-xs text-red-600 mt-1 font-medium">Denied / unknown / expired</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 shrink-0">
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <h2 class="text-lg font-bold text-gray-800">Granted Entries (Last 7 Days)</h2>
                        <p class="text-xs text-gray-500">System-wide gate activity.</p>
                        <div class="relative h-64 mt-2">
                            <canvas id="saEntriesChart"
                                    data-live-chart="saEntriesChart"
                                    data-chart-labels='@json($analyticsLabels)'
                                    data-chart-data='@json($analyticsData)'></canvas>
                        </div>
                    </div>
                    <div class="bg-white rounded-xl p-4 shadow border border-gray-100">
                        <h2 class="text-lg font-bold text-gray-800">Staff by Role</h2>
                        <p class="text-xs text-gray-500">Account distribution across the system.</p>
                        <div class="relative h-64 mt-2">
                            <canvas id="saRolesChart"
                                    data-live-chart="saRolesChart"
                                    data-chart-labels='{{ json_encode(array_keys($roleBreakdown)) }}'
                                    data-chart-data='{{ json_encode(array_values($roleBreakdown)) }}'></canvas>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100">
                    <h2 class="text-lg font-bold text-gray-800">System Health</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-gray-500">Locked Accounts</p>
                            <p class="mt-1 text-sm font-bold text-gray-800" data-live-region="sa-locked-accounts">{{ $stats['locked_accounts'] }}</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-gray-500">Latest Backup</p>
                            <p class="mt-1 text-sm font-bold text-gray-800" data-live-region="sa-latest-backup">
                                {{ $backupFiles ? $backupFiles[0]['created_at']->diffForHumans() : 'Never' }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Accounts -->
            <section id="tab-accounts" class="hidden flex-col gap-4">
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-3">
                    <div class="flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">Full Account & Role Management</h2>
                            <p class="text-xs text-gray-500">Manage every account, including Admins and other Super Admins.</p>
                        </div>
                        <button onclick="openSaModal('saAddUserModal')" class="bg-ieti-green hover:bg-green-800 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                            + Create Account
                        </button>
                    </div>

                    <div class="overflow-x-auto" data-live-region="sa-accounts-table">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-gray-50">
                                <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase font-semibold">
                                    <th class="p-3">Name</th>
                                    <th class="p-3">Username</th>
                                    <th class="p-3">Email</th>
                                    <th class="p-3">Role</th>
                                    <th class="p-3">Status</th>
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
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full
                                                {{ $user->role === 'SuperAdmin' ? 'bg-indigo-100 text-indigo-800' : ($user->role === 'Admin' ? 'bg-purple-100 text-purple-800' : ($user->role === 'Registrar' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800')) }}">
                                                {{ $user->role ?? 'Registrar' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-xs">
                                            @if($user->must_reset_password)
                                                <span class="px-2 py-1 rounded-full bg-red-100 text-red-800 font-semibold">Locked — reset required</span>
                                            @elseif($user->locked_until && $user->locked_until->isFuture())
                                                <span class="px-2 py-1 rounded-full bg-orange-100 text-orange-800 font-semibold">Locked until {{ $user->locked_until->format('g:i A') }}</span>
                                            @else
                                                <span class="px-2 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Active</span>
                                            @endif
                                        </td>
                                        <td class="p-3">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <button type="button" title="Generate temporary password" onclick="openTempPasswordModal({{ $user->id }}, {{ json_encode($user->email) }})" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-ieti-green hover:bg-green-800 text-white shadow-sm transition">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4" aria-hidden="true"><path fill-rule="evenodd" d="M15.75 1.5a6.75 6.75 0 0 0-6.651 7.906c.067.39-.032.717-.221.906l-6.5 6.499a3 3 0 0 0-.849 2.121v2.818h2.818a3 3 0 0 0 2.121-.85l6.499-6.5c.19-.189.517-.288.906-.22A6.75 6.75 0 1 0 15.75 1.5Zm0 3a.75.75 0 0 0 0 1.5A2.25 2.25 0 0 1 18 8.25a.75.75 0 0 0 1.5 0 3.75 3.75 0 0 0-3.75-3.75Z" clip-rule="evenodd" /></svg>
                                                </button>
                                                @if($user->temporary_password)
                                                    <code class="px-2 py-1 bg-amber-50 border border-amber-200 rounded text-xs font-mono text-amber-900 select-all">{{ $user->temporary_password }}</code>
                                                @else
                                                    <span class="text-xs text-gray-400">None</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="p-3 text-center whitespace-nowrap">
                                            <button onclick="editSaUser({{ json_encode($user) }})" class="text-blue-600 hover:text-blue-800 text-xs font-semibold">Edit Role</button>
                                            <form action="{{ route('superadmin.users.destroy', $user->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete {{ $user->username }}? This cannot be undone.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-800 text-xs font-semibold ml-2">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- Load History -->
            <section id="tab-loads" class="hidden flex-col gap-4">
                @php
                    $latestLoad = $simLoads->first();
                    $latestExpiry = $latestLoad?->expires_at;
                    $latestDays = $latestExpiry
                        ? (int) floor((strtotime($latestExpiry->toDateString()) - strtotime(today()->toDateString())) / 86400)
                        : null;
                @endphp

                <!-- SIM Load Expiry view -->
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-4">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">SIM Load Expiry</h2>
                            <p class="text-xs text-gray-500">When the latest recorded SIM load will expire.</p>
                        </div>
                        @if($latestExpiry !== null)
                            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $latestDays < 0 ? 'bg-red-100 text-red-700' : ($latestDays <= 3 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-50 text-emerald-700') }}">
                                {{ $latestDays < 0 ? 'Expired' : ($latestDays === 0 ? 'Expires today' : 'Expires in '.$latestDays.' day'.($latestDays === 1 ? '' : 's')) }}
                            </span>
                        @else
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-500">No expiry set</span>
                        @endif
                    </div>

                    @if($latestLoad)
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                                <p class="text-[11px] font-semibold uppercase text-gray-500">Latest Load</p>
                                <p class="mt-1 text-sm font-bold text-gray-800">₱{{ number_format((float) $latestLoad->amount, 2) }} &middot; {{ $latestLoad->carrier }}</p>
                                <p class="text-[11px] text-gray-400">{{ $latestLoad->loaded_at?->format('M j, Y g:i A') }}</p>
                            </div>
                            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                                <p class="text-[11px] font-semibold uppercase text-gray-500">Expiry Date</p>
                                @if($latestExpiry)
                                    <p class="mt-1 text-sm font-bold {{ $latestDays < 0 ? 'text-red-600' : ($latestDays <= 3 ? 'text-amber-700' : 'text-emerald-700') }}">{{ $latestExpiry->format('M j, Y') }}</p>
                                    <p class="text-[11px] text-gray-400">{{ $latestDays < 0 ? abs($latestDays).' day'.(abs($latestDays) === 1 ? '' : 's').' ago' : 'in '.$latestDays.' day'.($latestDays === 1 ? '' : 's') }}</p>
                                @else
                                    <p class="mt-1 text-sm font-bold text-gray-400">Not set</p>
                                    <p class="text-[11px] text-gray-400">Use the Expires column below to set it.</p>
                                @endif
                            </div>
                            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                                <p class="text-[11px] font-semibold uppercase text-gray-500">Load / Promo</p>
                                <p class="mt-1 text-sm font-bold text-gray-800">{{ $latestLoad->description ?: '—' }}</p>
                            </div>
                            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                                <p class="text-[11px] font-semibold uppercase text-gray-500">Recorded By</p>
                                <p class="mt-1 text-sm font-bold text-gray-800">{{ $latestLoad->recorded_by ?: '—' }}</p>
                            </div>
                        </div>
                        @if($latestDays !== null && $latestDays <= 3)
                            <div class="rounded-xl border px-3 py-2 text-xs {{ $latestDays < 0 ? 'border-red-200 bg-red-50 text-red-700' : 'border-amber-200 bg-amber-50 text-amber-900' }}">
                                {{ $latestDays < 0 ? 'The latest SIM load has expired. Record the new load or update the expiry date.' : 'The latest SIM load will expire soon. Reload or set the new expiry date.' }}
                            </div>
                        @endif
                    @else
                        <p class="text-sm text-gray-400">No SIM load records yet. Record a load to see its expiry here.</p>
                    @endif
                </div>

                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-4">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">SIM Card Load History</h2>
                            <p class="text-xs text-gray-500">Record and review every load made for the GSM module's SIM card: when it was loaded, how much, and which carrier.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">{{ $simLoadTotals['count'] }} load{{ $simLoadTotals['count'] === 1 ? '' : 's' }}</span>
                            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">Total ₱{{ number_format($simLoadTotals['amount'], 2) }}</span>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('superadmin.loads.store') }}" class="rounded-xl border border-gray-100 bg-gray-50 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 items-end">
                        @csrf
                        <div>
                            <label for="load_loaded_at" class="block text-xs font-semibold text-gray-600 uppercase mb-1">When Loaded</label>
                            <input type="datetime-local" id="load_loaded_at" name="loaded_at" required value="{{ old('loaded_at', now()->format('Y-m-d\TH:i')) }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="load_carrier" class="block text-xs font-semibold text-gray-600 uppercase mb-1">Carrier</label>
                            <select id="load_carrier" name="carrier" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">Select carrier</option>
                                @foreach($simCarriers as $carrier)
                                    <option value="{{ $carrier }}" @selected(old('carrier') === $carrier)>{{ $carrier }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="load_amount" class="block text-xs font-semibold text-gray-600 uppercase mb-1">Load Amount (₱)</label>
                            <input type="number" id="load_amount" name="amount" required min="1" step="0.01" inputmode="decimal" placeholder="e.g., 100" value="{{ old('amount') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="load_description" class="block text-xs font-semibold text-gray-600 uppercase mb-1">Load / Promo <span class="font-normal normal-case text-gray-400">(optional)</span></label>
                            <input type="text" id="load_description" name="description" maxlength="255" placeholder="e.g., Regular load, Magic Data" value="{{ old('description') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="load_expires_at" class="block text-xs font-semibold text-gray-600 uppercase mb-1">Expires On <span class="font-normal normal-case text-gray-400">(optional)</span></label>
                            <input type="date" id="load_expires_at" name="expires_at" value="{{ old('expires_at') }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <button type="submit" class="w-full px-4 py-2 bg-ieti-green hover:bg-green-800 text-white rounded-lg text-sm font-semibold">Save Load Record</button>
                        </div>
                    </form>
                </div>

                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-3">
                    <div>
                        <h3 class="text-base font-bold text-gray-800">Load History</h3>
                        <p class="text-xs text-gray-500">Newest loads are listed first. Showing up to 100 recent records.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-gray-50">
                                <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase font-semibold">
                                    <th class="p-3">Date &amp; Time Loaded</th>
                                    <th class="p-3">Carrier</th>
                                    <th class="p-3">Load Amount</th>
                                    <th class="p-3">Load / Promo</th>
                                    <th class="p-3">Expires</th>
                                    <th class="p-3">Recorded By</th>
                                    <th class="p-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-sm">
                                @forelse($simLoads as $simLoad)
                                    @php
                                        $carrierClass = match($simLoad->carrier) {
                                            'Globe' => 'bg-blue-100 text-blue-800',
                                            'Smart' => 'bg-red-100 text-red-800',
                                            'DITO' => 'bg-yellow-100 text-yellow-800',
                                            'TNT' => 'bg-orange-100 text-orange-800',
                                            'GOMO' => 'bg-purple-100 text-purple-800',
                                            default => 'bg-gray-100 text-gray-700',
                                        };
                                    @endphp
                                    <tr class="hover:bg-gray-50 transition">
                                        <td class="p-3 text-gray-700">{{ $simLoad->loaded_at?->format('M j, Y g:i A') }}</td>
                                        <td class="p-3">
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $carrierClass }}">{{ $simLoad->carrier }}</span>
                                        </td>
                                        <td class="p-3 font-semibold text-gray-800">₱{{ number_format((float) $simLoad->amount, 2) }}</td>
                                        <td class="p-3 text-gray-600">{{ $simLoad->description ?: '—' }}</td>
                                        <td class="p-3">
                                            @php
                                                $rowExpiry = $simLoad->expires_at;
                                                $rowDays = $rowExpiry
                                                    ? (int) floor((strtotime($rowExpiry->toDateString()) - strtotime(today()->toDateString())) / 86400)
                                                    : null;
                                            @endphp
                                            @if($rowExpiry)
                                                <div class="text-xs font-semibold text-gray-800">{{ $rowExpiry->format('M j, Y') }}</div>
                                                <span class="inline-block mt-1 px-2 py-0.5 text-[11px] font-semibold rounded-full {{ $rowDays < 0 ? 'bg-red-100 text-red-700' : ($rowDays <= 3 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                                                    {{ $rowDays < 0 ? 'Expired' : ($rowDays === 0 ? 'Expires today' : 'In '.$rowDays.' day'.($rowDays === 1 ? '' : 's')) }}
                                                </span>
                                            @else
                                                <span class="text-xs text-gray-400">No expiry set</span>
                                            @endif
                                            <form method="POST" action="{{ route('superadmin.loads.expiry', $simLoad) }}" class="flex items-center gap-1 mt-1.5">
                                                @csrf
                                                @method('PATCH')
                                                <input type="date" name="expires_at" value="{{ $simLoad->expires_at?->toDateString() }}" class="border border-gray-200 rounded px-1.5 py-0.5 text-[11px]" aria-label="Expiry date for {{ $simLoad->carrier }} load">
                                                <button type="submit" class="text-[11px] font-semibold text-blue-600 hover:text-blue-800">Save</button>
                                            </form>
                                        </td>
                                        <td class="p-3 text-xs text-gray-500">{{ $simLoad->recorded_by ?: '—' }}</td>
                                        <td class="p-3 text-center">
                                            <form action="{{ route('superadmin.loads.destroy', $simLoad) }}" method="POST" class="inline" onsubmit="return confirm('Delete this load record?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-red-600 hover:text-red-800 text-xs font-semibold">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="p-6 text-center text-sm text-gray-400">No SIM load records yet. Add the first load above.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SMS Logs -->
            <section id="tab-sms-logs" class="hidden flex-col gap-4">
                @php($smsExportQuery = array_filter([
                    'sms_q' => $smsFilters['q'],
                    'sms_status' => $smsFilters['status'],
                    'sms_event' => $smsFilters['event'],
                    'sms_channel' => $smsFilters['channel'],
                    'sms_from' => $smsFilters['from'],
                    'sms_to' => $smsFilters['to'],
                ], fn ($value) => $value !== ''))
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-4">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800">SMS Logs</h2>
                            <p class="text-xs text-gray-500">Every parent notification queued or sent through the GSM modem. Resending queues the message for the modem's next check-in.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ $smsTotals['total'] }} total</span>
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">{{ $smsTotals['sent'] }} sent</span>
                            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">{{ $smsTotals['queued'] }} queued</span>
                            <span class="rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">{{ $smsTotals['failed'] }} failed</span>
                        </div>
                    </div>

                    <form method="GET" action="{{ route('superadmin.dashboard') }}#sms-logs" class="flex flex-wrap items-end gap-3">
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Search</label>
                            <input type="text" name="sms_q" value="{{ $smsFilters['q'] }}" placeholder="Student, number, or message" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Status</label>
                            <select name="sms_status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">All statuses</option>
                                @foreach(['queued' => 'Queued', 'sent' => 'Sent', 'failed' => 'Failed'] as $value => $label)
                                    <option value="{{ $value }}" @selected($smsFilters['status'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Event</label>
                            <select name="sms_event" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">All events</option>
                                @foreach(['entry' => 'Entry', 'exit' => 'Exit', 'auto_timeout' => 'Auto timeout'] as $value => $label)
                                    <option value="{{ $value }}" @selected($smsFilters['event'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Channel</label>
                            <select name="sms_channel" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">All channels</option>
                                @foreach(['gsm' => 'GSM', 'api' => 'API (old)'] as $value => $label)
                                    <option value="{{ $value }}" @selected($smsFilters['channel'] === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">From</label>
                            <input type="date" name="sms_from" value="{{ $smsFilters['from'] }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">To</label>
                            <input type="date" name="sms_to" value="{{ $smsFilters['to'] }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <button type="submit" class="px-4 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Filter</button>
                        @if(array_filter($smsFilters, fn ($value) => $value !== '') !== [])
                            <a href="{{ route('superadmin.dashboard') }}#sms-logs" class="px-3 py-2 text-sm text-gray-500 hover:underline">Clear</a>
                        @endif
                        <a href="{{ route('superadmin.sms-logs.export', $smsExportQuery) }}" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50">Export SMS Logs (Excel)</a>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-gray-50">
                                <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase font-semibold">
                                    <th class="p-3">Date &amp; Time</th>
                                    <th class="p-3">Student</th>
                                    <th class="p-3">Recipient</th>
                                    <th class="p-3">Event</th>
                                    <th class="p-3">Channel</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Message</th>
                                    <th class="p-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-sm">
                                @forelse($smsLogs as $sms)
                                    @php($smsStatus = $sms->status ?: 'sent')
                                    <tr class="hover:bg-gray-50 transition align-top">
                                        <td class="p-3 text-xs text-gray-600 whitespace-nowrap">{{ $sms->sent_at?->format('M j, Y g:i A') }}</td>
                                        <td class="p-3 text-gray-700">{{ $sms->student ? trim($sms->student->first_name.' '.$sms->student->last_name) : '—' }}</td>
                                        <td class="p-3 font-mono text-xs text-gray-600">{{ $sms->recipient }}</td>
                                        <td class="p-3 text-gray-600">{{ $sms->event ? ucfirst(str_replace('_', ' ', $sms->event)) : '—' }}</td>
                                        <td class="p-3 text-xs font-semibold uppercase text-gray-500">{{ $sms->channel ?: '—' }}</td>
                                        <td class="p-3">
                                            <span class="px-2 py-1 text-xs font-semibold rounded-full {{ $smsStatus === 'sent' ? 'bg-emerald-100 text-emerald-800' : ($smsStatus === 'failed' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">{{ ucfirst($smsStatus) }}</span>
                                        </td>
                                        <td class="p-3 text-xs text-gray-600 max-w-[20rem] whitespace-normal break-words">
                                            {{ $sms->message }}
                                            @if($sms->error)
                                                <div class="text-red-600 mt-1">{{ $sms->error }}</div>
                                            @endif
                                        </td>
                                        <td class="p-3 text-center">
                                            <form action="{{ route('superadmin.sms-logs.resend', $sms) }}" method="POST" class="inline" onsubmit="return confirm('Queue this SMS for resending through the GSM modem?');">
                                                @csrf
                                                <button type="submit" class="text-blue-600 hover:text-blue-800 text-xs font-semibold">Resend</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="p-6 text-center text-sm text-gray-400">No SMS logs match these filters.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-center pt-3 border-t border-gray-100">
                        {{ $smsLogs->onEachSide(1)->links() }}
                    </div>
                </div>
            </section>

            <!-- Audit Log -->
            <section id="tab-activity" class="hidden flex-col gap-4">
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-3">
                    <div>
                        <h2 class="text-lg font-bold text-gray-800">System-Wide Audit Log</h2>
                        <p class="text-xs text-gray-500">Every staff action recorded across all dashboards.</p>
                    </div>

                    <form method="GET" action="{{ route('superadmin.dashboard') }}#activity" class="flex flex-wrap items-end gap-3">
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Search</label>
                            <input type="text" name="q" value="{{ request('q') }}" placeholder="User, action or details" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Role</label>
                            <select name="role" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">All roles</option>
                                @foreach(['SuperAdmin', 'Admin', 'Registrar', 'Security'] as $role)
                                    <option value="{{ $role }}" {{ request('role') === $role ? 'selected' : '' }}>{{ $role }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="px-4 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Filter</button>
                        @if(request('q') || request('role'))
                            <a href="{{ route('superadmin.dashboard') }}#activity" class="px-4 py-2 text-sm text-gray-500 hover:underline">Clear</a>
                        @endif
                    </form>

                    <div class="divide-y divide-gray-100 max-h-[32rem] overflow-y-auto pr-2 inner-scroll" data-live-region="sa-activity-list">
                        @forelse($activities as $act)
                            <div class="py-3 flex justify-between items-center text-sm">
                                <div class="flex items-center space-x-3">
                                    <span class="font-bold text-xs px-2.5 py-1 rounded-md
                                        {{ strtolower($act->role) === 'superadmin' ? 'bg-indigo-100 text-indigo-800' : (strtolower($act->role) === 'admin' ? 'bg-purple-100 text-purple-800' : (strtolower($act->role) === 'registrar' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800')) }}">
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

                    <div class="flex justify-center pt-3 border-t border-gray-100" data-live-region="sa-activity-pagination">
                        {{ $activities->onEachSide(1)->links() }}
                    </div>
                </div>
            </section>

            <!-- Access Logs -->
            <section id="tab-access" class="hidden flex-col gap-4">
                @include('partials.access-logs')
            </section>

            <!-- Backups -->
            <section id="tab-backups" class="hidden flex-col gap-4">
                <div class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-4">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-bold text-gray-800">Database Backups</h2>
                                @if($backupStatus === 'fresh')
                                    <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-green-100 text-green-800">Up to date</span>
                                @elseif($backupStatus === 'stale')
                                    <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-orange-100 text-orange-800">Backup overdue</span>
                                @else
                                    <span class="px-2 py-0.5 text-[11px] font-semibold rounded-full bg-red-100 text-red-800">No backup yet</span>
                                @endif
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                ZIP snapshots of the SQLite database @if($settings['backup_include_photos']), student photos @endif @if($settings['backup_include_env']), and .env @endif.
                            </p>
                        </div>
                        <button type="button" onclick="openSaModal('saBackupCreateModal')" class="bg-ieti-green hover:bg-green-800 text-white font-semibold px-4 py-2 rounded-lg text-sm transition">
                            + Backup Now
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" data-live-region="sa-backup-stats">
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-gray-500">Last Backup</p>
                            <p class="mt-1 text-sm font-bold text-gray-800">{{ $backupFiles ? $backupFiles[0]['created_at']->diffForHumans() : 'Never' }}</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-gray-500">Storage Used</p>
                            <p class="mt-1 text-sm font-bold text-gray-800">{{ $backupTotalSize }}</p>
                            <p class="text-[11px] text-gray-500">{{ count($backupFiles) }} archive(s)</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                            <p class="text-[11px] font-semibold uppercase text-gray-500">Retention</p>
                            <p class="mt-1 text-sm font-bold text-gray-800">Keep {{ $settings['backup_keep'] }} newest</p>
                        </div>
                    </div>

                    @if($errors->has('backup'))
                        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first('backup') }}</div>
                    @endif

                    @if(count($backupFiles))
                        <div class="overflow-x-auto" data-live-region="sa-backups-table">
                            <table class="w-full text-left border-collapse">
                                <thead class="bg-gray-50">
                                    <tr class="border-b border-gray-100 text-xs text-gray-500 uppercase font-semibold">
                                        <th class="p-3">Created</th>
                                        <th class="p-3">File</th>
                                        <th class="p-3">Size</th>
                                        <th class="p-3 text-center">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-sm">
                                    @foreach($backupFiles as $backup)
                                        <tr class="hover:bg-gray-50 transition">
                                            <td class="p-3 text-gray-700 whitespace-nowrap">
                                                <div>{{ $backup['created_at']->format('M j, Y g:i A') }}</div>
                                                <div class="text-[11px] text-gray-400">{{ $backup['created_at']->diffForHumans() }}</div>
                                            </td>
                                            <td class="p-3 font-mono text-xs text-gray-600 break-all">{{ $backup['name'] }}</td>
                                            <td class="p-3 text-gray-600 whitespace-nowrap">{{ $backup['size_human'] }}</td>
                                            <td class="p-3 text-center whitespace-nowrap">
                                                <a href="{{ route('superadmin.backups.download', $backup['name']) }}" class="text-blue-600 hover:text-blue-800 text-xs font-semibold">Download</a>
                                                <button type="button" class="text-ieti-green hover:text-green-800 text-xs font-semibold ml-2" onclick="openBackupAction('saBackupRestoreModal', 'saBackupRestoreForm', {{ json_encode($backup['name']) }}, 'restore')">Restore</button>
                                                <button type="button" class="text-red-600 hover:text-red-800 text-xs font-semibold ml-2" onclick="openBackupAction('saBackupDeleteModal', 'saBackupDeleteForm', {{ json_encode($backup['name']) }}, 'delete')">Delete</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="text-center border border-dashed border-gray-200 rounded-xl py-8 px-4">
                            <p class="text-sm font-semibold text-gray-700">No backups yet</p>
                            <p class="text-xs text-gray-400 mt-1">Create a snapshot before making major system changes.</p>
                        </div>
                    @endif

                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 space-y-1">
                        <p>Backups are stored on this computer in <code class="font-mono">{{ $backupDirectory }}</code>. Download copies regularly.</p>
                        <p>Restoring replaces the live database; a safety snapshot is saved first and you will be signed out.</p>
                    </div>
                </div>

                @include('partials.backup-history')
            </section>

            <!-- Settings -->
            <section id="tab-settings" class="hidden flex-col gap-4">
                <form method="POST" action="{{ route('superadmin.settings.update') }}" class="bg-white rounded-2xl p-5 shadow border border-gray-100 flex flex-col gap-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <h2 class="text-lg font-bold text-gray-800">Application Settings</h2>
                        <p class="text-xs text-gray-500">Changes apply immediately across every dashboard.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Site Name</label>
                            <input type="text" name="site_name" value="{{ old('site_name', $settings['site_name']) }}" required maxlength="100" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <p class="text-[11px] text-gray-400 mt-1">Shown in page titles and the sidebar.</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Backups to Keep</label>
                            <input type="number" name="backup_keep" value="{{ old('backup_keep', $settings['backup_keep']) }}" required min="1" max="90" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <p class="text-[11px] text-gray-400 mt-1">Older archives are pruned automatically.</p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <label class="flex items-start space-x-3 p-3 rounded-xl border border-gray-100 bg-gray-50 cursor-pointer">
                            <input type="checkbox" name="backup_include_photos" value="1" {{ $settings['backup_include_photos'] ? 'checked' : '' }} class="mt-0.5 h-4 w-4 accent-green-700">
                            <span>
                                <span class="block text-sm font-semibold text-gray-800">Include student photos in backups</span>
                                <span class="block text-xs text-gray-500">Keeps stored photos recoverable with the database.</span>
                            </span>
                        </label>
                        <label class="flex items-start space-x-3 p-3 rounded-xl border border-gray-100 bg-gray-50 cursor-pointer">
                            <input type="checkbox" name="backup_include_env" value="1" {{ $settings['backup_include_env'] ? 'checked' : '' }} class="mt-0.5 h-4 w-4 accent-green-700">
                            <span>
                                <span class="block text-sm font-semibold text-gray-800">Include .env in backups</span>
                                <span class="block text-xs text-gray-500">Required to decrypt two-factor secrets. Keep archives private.</span>
                            </span>
                        </label>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="px-5 py-2 bg-ieti-green text-white rounded-lg text-sm font-semibold hover:opacity-90">Save Settings</button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</div>

<!-- Create Account Modal -->
<div id="saAddUserModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Create Staff Account</h3>
        <form action="{{ route('superadmin.users.store') }}" method="POST" class="space-y-3">
            @csrf
            <input type="text" name="name" placeholder="Full Name" required class="w-full border p-2 rounded text-sm">
            <input type="text" name="username" placeholder="Username" required class="w-full border p-2 rounded text-sm">
            <input type="email" name="email" placeholder="Email Address" required class="w-full border p-2 rounded text-sm">
            <input type="password" name="password" placeholder="Password" required class="w-full border p-2 rounded text-sm">
            <p class="text-xs text-gray-500">Strong password: at least 12 characters with uppercase, lowercase, number and symbol.</p>
            <div>
                <label class="text-xs text-gray-500 font-semibold">Assign Role</label>
                <select name="role" class="w-full border p-2 rounded text-sm mt-1">
                    @foreach(['SuperAdmin', 'Admin', 'Registrar', 'Security'] as $role)
                        <option value="{{ $role }}">{{ $role }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex justify-end space-x-2 mt-4">
                <button type="button" onclick="closeSaModal('saAddUserModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Create Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Account Modal -->
<div id="saEditUserModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Edit Account</h3>
        <form id="saEditUserForm" method="POST" class="space-y-3">
            @csrf
            @method('PUT')
            <input type="text" id="sa_edit_name" name="name" placeholder="Full Name" required class="w-full border p-2 rounded text-sm">
            <input type="text" id="sa_edit_username" name="username" placeholder="Username" required class="w-full border p-2 rounded text-sm">
            <input type="email" id="sa_edit_email" name="email" placeholder="Email Address" required class="w-full border p-2 rounded text-sm">
            <div>
                <label class="text-xs text-gray-500 font-semibold">Assign Role</label>
                <select id="sa_edit_role" name="role" class="w-full border p-2 rounded text-sm mt-1">
                    @foreach(['SuperAdmin', 'Admin', 'Registrar', 'Security'] as $role)
                        <option value="{{ $role }}">{{ $role }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex justify-end space-x-2 mt-4">
                <button type="button" onclick="closeSaModal('saEditUserModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Update Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Temporary Password Modal -->
<div id="saTempPasswordModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800">Generate temporary password?</h3>
        <p class="text-sm text-gray-600 mt-2">A new strong temporary password will be created for <strong id="saTempPasswordEmail"></strong>. The user will be asked to set a new password on their next login.</p>
        <p class="text-xs font-semibold text-red-600 mt-2">The user's current password will stop working immediately. They must sign in with this temporary password and set a new one.</p>
        <form id="saTempPasswordForm" method="POST" class="flex justify-end space-x-2 mt-5">
            @csrf
            <button type="button" onclick="closeSaModal('saTempPasswordModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Generate Password</button>
        </form>
    </div>
</div>

<!-- Backup Create Modal -->
<div id="saBackupCreateModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800">Create backup now?</h3>
        <p class="text-sm text-gray-600 mt-2">This creates a ZIP snapshot of the live database and may take a moment.</p>
        <form action="{{ route('superadmin.backups.store') }}" method="POST" class="flex justify-end gap-2 mt-5">
            @csrf
            <button type="button" onclick="closeSaModal('saBackupCreateModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Create Backup</button>
        </form>
    </div>
</div>

<!-- Backup Delete Modal -->
<div id="saBackupDeleteModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800">Delete this backup?</h3>
        <p class="text-sm text-gray-600 mt-2"><code id="saBackupDeleteName" class="font-mono text-xs bg-gray-100 px-1.5 py-0.5 rounded"></code> will be permanently removed.</p>
        <form id="saBackupDeleteForm" method="POST" class="flex justify-end gap-2 mt-5">
            @csrf
            @method('DELETE')
            <button type="button" onclick="closeSaModal('saBackupDeleteModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button type="submit" class="px-4 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded-lg font-semibold">Delete Backup</button>
        </form>
    </div>
</div>

<!-- Backup Restore Modal -->
<div id="saBackupRestoreModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl">
        <h3 class="text-lg font-bold text-gray-800">Restore from backup?</h3>
        <p class="text-sm text-gray-600 mt-2">This replaces the live database with <code id="saBackupRestoreName" class="font-mono text-xs bg-gray-100 px-1.5 py-0.5 rounded"></code>. A safety snapshot is saved first and you will be signed out.</p>
        <form id="saBackupRestoreForm" method="POST" class="space-y-3 mt-4">
            @csrf
            <div>
                <label class="text-xs font-semibold text-gray-600">Type <span class="font-mono">RESTORE</span> to confirm</label>
                <input type="text" name="confirmation" required autocomplete="off" class="mt-1 w-full border p-2 rounded text-sm font-mono" placeholder="RESTORE">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeSaModal('saBackupRestoreModal')" class="px-4 py-2 text-sm text-gray-500 hover:bg-gray-100 rounded-lg">Cancel</button>
                <button type="submit" class="px-4 py-2 text-sm bg-ieti-green text-white rounded-lg font-semibold">Restore System</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Tab handling (kept in sync with the URL hash)
    const saTabs = ['overview', 'accounts', 'loads', 'sms-logs', 'activity', 'access', 'backups', 'settings'];

    function activateSaTab(name) {
        const active = saTabs.includes(name) ? name : 'overview';
        saTabs.forEach(function (tab) {
            const section = document.getElementById('tab-' + tab);
            if (section) section.classList.toggle('hidden', tab !== active);
        });
        document.querySelectorAll('[data-sa-tab]').forEach(function (link) {
            const isActive = link.getAttribute('data-sa-tab') === active;
            link.classList.toggle('is-active', isActive);
            if (isActive) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    function syncSaTab() {
        activateSaTab(window.location.hash.replace('#', ''));
    }

    window.addEventListener('hashchange', syncSaTab);
    document.querySelectorAll('[data-sa-tab]').forEach(function (link) {
        link.addEventListener('click', function () { setTimeout(syncSaTab, 0); });
    });
    syncSaTab();

    // Modals
    function openSaModal(id) { document.getElementById(id).classList.remove('hidden'); }
    function closeSaModal(id) { document.getElementById(id).classList.add('hidden'); }

    function editSaUser(user) {
        document.getElementById('saEditUserForm').action = '/superadmin/users/' + user.id;
        document.getElementById('sa_edit_name').value = user.name || '';
        document.getElementById('sa_edit_username').value = user.username || '';
        document.getElementById('sa_edit_email').value = user.email || '';
        document.getElementById('sa_edit_role').value = user.role || 'Registrar';
        openSaModal('saEditUserModal');
    }

    function openTempPasswordModal(id, email) {
        document.getElementById('saTempPasswordForm').action = '/superadmin/users/' + id + '/temporary-password';
        document.getElementById('saTempPasswordEmail').textContent = email;
        openSaModal('saTempPasswordModal');
    }

    function openBackupAction(modalId, formId, fileName, action) {
        const name = String(fileName);
        if (action === 'restore') {
            document.getElementById('saBackupRestoreName').textContent = name;
            document.getElementById(formId).action = '/superadmin/backups/' + encodeURIComponent(name) + '/restore';
        } else {
            document.getElementById('saBackupDeleteName').textContent = name;
            document.getElementById(formId).action = '/superadmin/backups/' + encodeURIComponent(name);
        }
        openSaModal(modalId);
    }

    // Charts
    const saEntriesLabels = @json($analyticsLabels);
    const saEntriesData = @json($analyticsData);
    const saRoleLabels = @json(array_keys($roleBreakdown));
    const saRoleData = @json(array_values($roleBreakdown));

    window.__sevsCharts = window.__sevsCharts || {};

    if (document.getElementById('saEntriesChart')) {
        window.__sevsCharts.saEntriesChart = new Chart(document.getElementById('saEntriesChart'), {
            type: 'bar',
            data: {
                labels: saEntriesLabels,
                datasets: [{
                    label: 'Granted entries',
                    data: saEntriesData,
                    backgroundColor: '#047857',
                    borderRadius: 6,
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
        });
    }

    if (document.getElementById('saRolesChart')) {
        window.__sevsCharts.saRolesChart = new Chart(document.getElementById('saRolesChart'), {
            type: 'doughnut',
            data: {
                labels: saRoleLabels,
                datasets: [{
                    data: saRoleData,
                    backgroundColor: ['#4f46e5', '#7e22ce', '#047857', '#d97706'],
                }],
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
        });
    }
</script>
    @include('partials.live-update')
    @include('partials.idle-logout')

</body>
</html>
