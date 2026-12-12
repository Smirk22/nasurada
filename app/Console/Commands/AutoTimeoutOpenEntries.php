<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\EntryLog;
use Illuminate\Console\Command;

class AutoTimeoutOpenEntries extends Command
{
    protected $signature = 'entry-logs:auto-timeout {--date= : Date to close (Y-m-d). Defaults to today.} {--time=22:00:00 : Time to record as time_out.}';

    protected $description = 'Automatically time out students who timed in but did not time out (e.g., at school closing time).';

    public function handle(): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $time = $this->option('time') ?: '22:00:00';

        $query = EntryLog::query()
            ->whereDate('date', $date)
            ->where('status', 'granted')
            ->whereNotNull('student_id')
            ->whereNotNull('time_in')
            ->whereNull('time_out');

        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info("No open entry logs to auto-timeout for {$date}.");

            return self::SUCCESS;
        }

        $query->update(['time_out' => $time]);

        ActivityLog::create([
            'user_name' => 'System',
            'role' => 'System',
            'action' => 'Auto Timed Out Open Entries',
            'details' => "Automatically timed out {$count} student entry log(s) for {$date} at {$time} (school closing).",
        ]);

        $this->info("Auto-timed out {$count} entry log(s) for {$date} at {$time}.");

        return self::SUCCESS;
    }
}