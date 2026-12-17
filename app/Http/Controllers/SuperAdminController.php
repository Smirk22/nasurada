<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\EntryLog;
use App\Models\GsmStatus;
use App\Models\SentMessage;
use App\Models\Setting;
use App\Models\SimLoad;
use App\Models\Student;
use App\Models\User;
use App\Services\BackupService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminController extends Controller
{
    /** @var array<int, string> */
    private const ROLES = ['SuperAdmin', 'Admin', 'Registrar', 'Security'];

    /** @var array<int, string> */
    private const SIM_CARRIERS = ['Globe', 'Smart', 'DITO', 'TNT', 'GOMO'];

    public function __construct(private readonly BackupService $backups) {}

    public function dashboard(Request $request): View
    {
        $users = User::query()->orderBy('role')->orderBy('name')->get();

        $activityQuery = ActivityLog::withoutAccessActions();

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

        // Keep the tab anchor and the active filters when moving between pages.
        $activities = $activityQuery->latest()->paginate(10)->withQueryString()->fragment('activity');

        $stats = [
            'accounts' => User::count(),
            'superadmins' => User::where('role', 'SuperAdmin')->count(),
            'admins' => User::where('role', 'Admin')->count(),
            'registrars' => User::where('role', 'Registrar')->count(),
            'security' => User::where('role', 'Security')->count(),
            'students' => Student::notArchived()->count(),
            'entries_today' => EntryLog::whereDate('date', today())->count(),
            'alerts_today' => EntryLog::whereDate('date', today())
                ->whereIn('status', ['denied', 'unknown', 'expired'])
                ->count(),
            'locked_accounts' => User::where('must_reset_password', true)
                ->orWhere('locked_until', '>', now())
                ->count(),
        ];

        $analyticsLabels = [];
        $analyticsData = [];

        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i)->toDateString();
            $analyticsLabels[] = now()->subDays($i)->format('M d');
            $analyticsData[] = EntryLog::whereDate('date', $day)->where('status', 'granted')->count();
        }

        $roleBreakdown = collect(self::ROLES)
            ->mapWithKeys(fn (string $role): array => [$role => User::where('role', $role)->count()])
            ->all();

        $backupFiles = $this->backups->all();
        $backupTotalSize = $this->backups->totalSizeHuman();
        $backupDirectory = $this->backups->directory();
        $lastBackup = $backupFiles[0] ?? null;
        $backupStatus = 'never';

        if ($lastBackup) {
            $backupStatus = $lastBackup['created_at']->diffInHours(now()) <= 36 ? 'fresh' : 'stale';
        }

        $backupHistory = ActivityLog::backupHistory()
            ->latest()
            ->limit(20)
            ->get();
        $accessLogs = ActivityLog::accessHistory()
            ->latest()
            ->limit(20)
            ->get();

        $settings = [
            'site_name' => (string) Setting::value('site_name', config('app.name')),
            'backup_keep' => (int) Setting::value('backup_keep', config('backup.keep', 14)),
            'backup_include_photos' => Setting::boolean('backup_include_photos', (bool) config('backup.include_photos', true)),
            'backup_include_env' => Setting::boolean('backup_include_env', (bool) config('backup.include_env', true)),
        ];

        $simLoads = SimLoad::query()
            ->orderByDesc('loaded_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $simLoadTotals = [
            'count' => SimLoad::count(),
            'amount' => (float) SimLoad::sum('amount'),
        ];

        $gsmStatus = GsmStatus::current();
        $lowBalanceThreshold = (float) Setting::value('gsm_low_balance_threshold', 20);

        $smsFilters = [
            'q' => trim((string) $request->input('sms_q', '')),
            'status' => trim((string) $request->input('sms_status', '')),
            'event' => trim((string) $request->input('sms_event', '')),
            'channel' => trim((string) $request->input('sms_channel', '')),
            'from' => trim((string) $request->input('sms_from', '')),
            'to' => trim((string) $request->input('sms_to', '')),
        ];

        $smsLogs = $this->filteredSmsLogsQuery($smsFilters)
            ->with('student')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'sms_page')
            ->withQueryString()
            ->fragment('sms-logs');

        $smsTotals = [
            'total' => SentMessage::count(),
            'sent' => SentMessage::where('status', SentMessage::STATUS_SENT)->count(),
            'failed' => SentMessage::where('status', SentMessage::STATUS_FAILED)->count(),
            'queued' => SentMessage::where('status', SentMessage::STATUS_QUEUED)->count(),
        ];

        return view('superadmin.dashboard', compact(
            'users',
            'activities',
            'stats',
            'analyticsLabels',
            'analyticsData',
            'roleBreakdown',
            'backupFiles',
            'backupTotalSize',
            'backupDirectory',
            'backupStatus',
            'backupHistory',
            'accessLogs',
            'settings',
            'simLoads',
            'simLoadTotals',
            'gsmStatus',
            'lowBalanceThreshold',
            'smsFilters',
            'smsLogs',
            'smsTotals',
        ) + ['simCarriers' => self::SIM_CARRIERS]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'unique:accounts,username'],
            'email' => ['required', 'email', 'max:255', 'unique:accounts,email'],
            'password' => ['required', 'string', Password::default()],
            'role' => ['required', Rule::in(self::ROLES)],
        ]);

        User::create($validated);

        ActivityLog::log(
            'Created Account (Super Admin)',
            "Created account '{$validated['username']}' with role '{$validated['role']}'"
        );

        return $this->accountsRedirect('Staff account created.');
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:100', 'unique:accounts,username,'.$user->id],
            'email' => ['required', 'email', 'max:255', 'unique:accounts,email,'.$user->id],
            'role' => ['required', Rule::in(self::ROLES)],
        ]);

        $this->guardAccount($user, $validated['role']);

        $user->update($validated);

        ActivityLog::log(
            'Updated Account (Super Admin)',
            "Updated '{$user->username}' — role is now '{$user->role}'"
        );

        return $this->accountsRedirect('Account updated.');
    }

    public function generateTemporaryPassword(User $user): RedirectResponse
    {
        $temporaryPassword = Str::password(16);

        $user->forceFill([
            'password' => $temporaryPassword,
            'temporary_password' => $temporaryPassword,
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'must_reset_password' => false,
        ])->save();

        ActivityLog::log(
            'Generated Temporary Password (Super Admin)',
            "Generated a temporary password for '{$user->username}'"
        );

        return $this->accountsRedirect("Temporary password generated for {$user->email}. Copy it from the Temp Password column.");
    }

    public function destroyUser(User $user): RedirectResponse
    {
        $this->guardAccount($user);

        $username = $user->username;
        $user->delete();

        ActivityLog::log(
            'Deleted Account (Super Admin)',
            "Removed account '{$username}' from the system"
        );

        return $this->accountsRedirect('Account deleted.');
    }

    public function storeSimLoad(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'loaded_at' => ['required', 'date'],
            'carrier' => ['required', 'string', Rule::in(self::SIM_CARRIERS)],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000'],
            'description' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date'],
        ], [
            'loaded_at.required' => 'Enter when the SIM load was made.',
            'loaded_at.date' => 'Enter a valid date and time for the load.',
            'carrier.required' => 'Choose the SIM carrier.',
            'carrier.in' => 'Choose a valid carrier (Globe, Smart, DITO, TNT, or GOMO).',
            'amount.required' => 'Enter the load amount.',
            'amount.numeric' => 'The load amount must be a number.',
            'amount.min' => 'The load amount must be at least 1.',
            'amount.max' => 'The load amount is too large.',
            'expires_at.date' => 'Enter a valid expiry date for the load.',
        ]);

        $loadedAt = Carbon::parse($validated['loaded_at']);
        $expiresAt = filled($validated['expires_at'] ?? null)
            ? Carbon::parse($validated['expires_at'])->toDateString()
            : null;

        SimLoad::create([
            'loaded_at' => $loadedAt,
            'carrier' => $validated['carrier'],
            'amount' => $validated['amount'],
            'description' => filled($validated['description'] ?? null) ? trim($validated['description']) : null,
            'expires_at' => $expiresAt,
            'recorded_by' => auth()->user()->username ?? 'superadmin',
            'source' => 'manual',
        ]);

        ActivityLog::log(
            'Recorded SIM Load',
            'Recorded ₱'.number_format((float) $validated['amount'], 2).' '.$validated['carrier']
                .' SIM load for '.$loadedAt->format('M j, Y g:i A')
                .($expiresAt ? ' (expires '.Carbon::parse($expiresAt)->format('M j, Y').')' : '').'.'
        );

        return redirect()->to(route('superadmin.dashboard').'#loads')
            ->with('success', 'SIM load record added to Load History.');
    }

    public function destroySimLoad(SimLoad $simLoad): RedirectResponse
    {
        $details = 'Removed '.$simLoad->carrier.' load of ₱'.number_format((float) $simLoad->amount, 2)
            .' recorded for '.$simLoad->loaded_at?->format('M j, Y g:i A').'.';

        $simLoad->delete();

        ActivityLog::log('Deleted SIM Load Record', $details);

        return redirect()->to(route('superadmin.dashboard').'#loads')
            ->with('success', 'SIM load record removed from Load History.');
    }

    /**
     * Set or clear the expiry date of a recorded SIM load.
     */
    public function updateSimLoadExpiry(Request $request, SimLoad $simLoad): RedirectResponse
    {
        $validated = $request->validate([
            'expires_at' => ['nullable', 'date'],
        ], [
            'expires_at.date' => 'Enter a valid expiry date for the load.',
        ]);

        $expiresAt = filled($validated['expires_at'] ?? null)
            ? Carbon::parse($validated['expires_at'])->toDateString()
            : null;

        $simLoad->update(['expires_at' => $expiresAt]);

        ActivityLog::log(
            'Updated SIM Load Expiry',
            'Set expiry for ₱'.number_format((float) $simLoad->amount, 2).' '.$simLoad->carrier.' load to '
                .($expiresAt ? Carbon::parse($expiresAt)->format('M j, Y') : 'none').'.'
        );

        return redirect()->to(route('superadmin.dashboard').'#loads')
            ->with('success', 'SIM load expiry updated.');
    }

    /**
     * Queue a copy of an SMS log for the GSM modem to send on its next
     * outbox check-in.
     */
    public function resendSmsLog(SentMessage $sentMessage): RedirectResponse
    {
        $copy = SentMessage::create([
            'student_id' => $sentMessage->student_id,
            'recipient' => $sentMessage->recipient,
            'message' => $sentMessage->message,
            'channel' => SentMessage::CHANNEL_GSM,
            'status' => SentMessage::STATUS_QUEUED,
            'event' => $sentMessage->event ?: 'manual',
            'error' => null,
            'sent_at' => now(),
            // Left null so the GSM modem claims it from the outbox endpoint.
            'dispatched_at' => null,
        ]);

        ActivityLog::log(
            'Resent SMS',
            'Queued SMS #'.$copy->id.' to '.$copy->recipient.' (from SMS #'.$sentMessage->id.').'
        );

        return redirect()->to(route('superadmin.dashboard').'#sms-logs')
            ->with('success', 'SMS queued for resend. The GSM modem will send it on its next check-in.');
    }

    /**
     * Download the filtered SMS log history as an Excel-compatible .xls file.
     */
    public function exportSmsLogs(Request $request): StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->input('sms_q', '')),
            'status' => trim((string) $request->input('sms_status', '')),
            'event' => trim((string) $request->input('sms_event', '')),
            'channel' => trim((string) $request->input('sms_channel', '')),
            'from' => trim((string) $request->input('sms_from', '')),
            'to' => trim((string) $request->input('sms_to', '')),
        ];

        $query = $this->filteredSmsLogsQuery($filters)
            ->with('student')
            ->orderByDesc('sent_at')
            ->orderByDesc('id');

        $count = (clone $query)->count();

        ActivityLog::log(
            'Exported SMS Logs',
            "Downloaded {$count} SMS log(s) as an Excel file."
        );

        $filename = 'sms_logs_'.now()->format('Ymd_His').'.xls';

        return response()->streamDownload(function () use ($query) {
            $escape = static function (string|int|float|null $value): string {
                return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
            };

            echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
            echo '<table border="1"><thead><tr>';

            foreach ([
                'Date & Time',
                'Student',
                'Recipient',
                'Event',
                'Channel',
                'Status',
                'Message',
                'Error',
            ] as $heading) {
                echo '<th>'.$escape($heading).'</th>';
            }

            echo '</tr></thead><tbody>';

            $query->chunk(500, function ($logs) use ($escape) {
                foreach ($logs as $log) {
                    $studentName = $log->student
                        ? trim($log->student->first_name.' '.$log->student->last_name)
                        : '';

                    echo '<tr>';
                    echo '<td>'.$escape($log->sent_at?->format('M j, Y g:i A')).'</td>';
                    echo '<td>'.$escape($studentName).'</td>';
                    echo '<td style="mso-number-format:\@">'.$escape($log->recipient).'</td>';
                    echo '<td>'.$escape(ucfirst(str_replace('_', ' ', (string) ($log->event ?: '—')))).'</td>';
                    echo '<td>'.$escape(strtoupper((string) ($log->channel ?: '—'))).'</td>';
                    echo '<td>'.$escape((string) ($log->status ?: '—')).'</td>';
                    echo '<td>'.$escape($log->message).'</td>';
                    echo '<td>'.$escape($log->error ?: '').'</td>';
                    echo '</tr>';
                }
            });

            echo '</tbody></table>';
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    public function updateGsmThreshold(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'low_balance_threshold' => ['required', 'numeric', 'min:0', 'max:100000'],
        ], [
            'low_balance_threshold.required' => 'Enter a low balance threshold amount.',
            'low_balance_threshold.numeric' => 'The threshold must be a number.',
            'low_balance_threshold.min' => 'The threshold cannot be negative.',
        ]);

        Setting::put('gsm_low_balance_threshold', (string) $validated['low_balance_threshold']);

        ActivityLog::log(
            'Updated GSM Low Balance Threshold',
            'Set GSM SIM low balance warning at ₱'.number_format((float) $validated['low_balance_threshold'], 2).'.'
        );

        return redirect()->to(route('superadmin.dashboard').'#loads')
            ->with('success', 'GSM low balance warning updated.');
    }

    /**
     * @param  array{q: string, status: string, event: string, channel: string, from: string, to: string}  $filters
     */
    private function filteredSmsLogsQuery(array $filters)
    {
        return SentMessage::query()
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $search = $filters['q'];

                $query->where(function ($query) use ($search) {
                    $query->where('recipient', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%')
                        ->orWhereHas('student', function ($studentQuery) use ($search) {
                            $studentQuery->where('first_name', 'like', '%'.$search.'%')
                                ->orWhere('middle_name', 'like', '%'.$search.'%')
                                ->orWhere('last_name', 'like', '%'.$search.'%')
                                ->orWhere('student_number', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when(
                in_array($filters['status'], [SentMessage::STATUS_QUEUED, SentMessage::STATUS_SENT, SentMessage::STATUS_FAILED], true),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->when(
                in_array($filters['event'], [SentMessage::EVENT_ENTRY, SentMessage::EVENT_EXIT, SentMessage::EVENT_AUTO_TIMEOUT], true),
                fn ($query) => $query->where('event', $filters['event'])
            )
            ->when(
                in_array($filters['channel'], [SentMessage::CHANNEL_GSM, SentMessage::CHANNEL_API], true),
                fn ($query) => $query->where('channel', $filters['channel'])
            )
            ->when($filters['from'] !== '', function ($query) use ($filters) {
                try {
                    $query->whereDate('sent_at', '>=', Carbon::parse($filters['from'])->toDateString());
                } catch (\Throwable) {
                    // Ignore malformed filter dates.
                }
            })
            ->when($filters['to'] !== '', function ($query) use ($filters) {
                try {
                    $query->whereDate('sent_at', '<=', Carbon::parse($filters['to'])->toDateString());
                } catch (\Throwable) {
                    // Ignore malformed filter dates.
                }
            });
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:100'],
            'backup_keep' => ['required', 'integer', 'min:1', 'max:90'],
            'backup_include_photos' => ['sometimes', 'boolean'],
            'backup_include_env' => ['sometimes', 'boolean'],
        ]);

        Setting::put('site_name', $validated['site_name']);
        Setting::put('backup_keep', $validated['backup_keep']);
        Setting::put('backup_include_photos', $request->boolean('backup_include_photos'));
        Setting::put('backup_include_env', $request->boolean('backup_include_env'));

        ActivityLog::log(
            'Updated System Settings',
            'Updated site name and backup options'
        );

        return redirect()->to(route('superadmin.dashboard').'#settings')
            ->with('success', 'System settings saved.');
    }

    /**
     * Prevent an Admin-style account edit from removing the last Super Admin
     * or from changing/deleting the currently signed-in Super Admin.
     */
    private function guardAccount(User $user, ?string $newRole = null): void
    {
        $isSelf = $user->id === auth()->id();

        if ($isSelf && ($newRole === null || $newRole !== $user->role)) {
            abort(403, 'You cannot change or delete your own Super Admin account.');
        }

        $wasSuperAdmin = $user->role === 'SuperAdmin';
        $remainsSuperAdmin = $newRole === 'SuperAdmin';

        if ($wasSuperAdmin && ! $remainsSuperAdmin && User::where('role', 'SuperAdmin')->count() <= 1) {
            abort(403, 'At least one Super Admin account must remain in the system.');
        }
    }

    private function accountsRedirect(string $message): RedirectResponse
    {
        return redirect()->to(route('superadmin.dashboard').'#accounts')
            ->with('success', $message);
    }
}
