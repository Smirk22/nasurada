<?php

/**
 * Prints whether the columns the newest code needs actually exist in the
 * local SQLite database. Run it after ops\migrate-database.bat.
 */

$database = __DIR__.'/../database/database.sqlite';

if (! file_exists($database)) {
    echo 'Database file not found: '.$database.PHP_EOL;
    exit(1);
}

$pdo = new PDO('sqlite:'.$database);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$required = [
    'student_temporary_passes' => ['student_id', 'registered_at', 'tap_reset_at', 'photo_verified_at', 'photo_verified_by'],
    'entry_logs' => ['pass_holder_key'],
    'students' => ['semester', 'middle_name', 'suffix', 'archived_at', 'archived_rfid_tag', 'photo_hash'],
    'sms_logs' => ['channel', 'status', 'event', 'error', 'dispatched_at'],
    'sim_loads' => ['source', 'source_ref', 'expires_at'],
    'gsm_statuses' => ['device', 'modem_ready', 'sim_status', 'signal', 'carrier', 'balance', 'last_sms_status'],
];

$missing = 0;

echo 'Database: '.realpath($database).PHP_EOL;
echo PHP_EOL;

foreach ($required as $table => $columns) {
    try {
        $names = $pdo->query("PRAGMA table_info({$table})")
            ->fetchAll(PDO::FETCH_COLUMN, 1);
    } catch (Throwable $e) {
        echo $table.': table missing'.PHP_EOL;
        $missing++;
        continue;
    }

    foreach ($columns as $column) {
        if (in_array($column, $names, true)) {
            echo $table.'.'.$column.': OK'.PHP_EOL;
        } else {
            echo $table.'.'.$column.': MISSING'.PHP_EOL;
            $missing++;
        }
    }
}

echo PHP_EOL;

if ($missing === 0) {
    echo 'All required columns are present.'.PHP_EOL;
    exit(0);
}

echo $missing.' required column(s) are missing. Run: php artisan migrate --force'.PHP_EOL;
exit(1);
