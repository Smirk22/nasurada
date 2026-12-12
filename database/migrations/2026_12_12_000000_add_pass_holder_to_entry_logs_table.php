<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entry_logs', function (Blueprint $table) {
            $table->string('pass_holder_name')->nullable()->after('pass_type');
            $table->string('pass_holder_key')->nullable()->after('pass_holder_name')->index();
        });

        $this->backfillStudentTemporaryPassHolders();
    }

    public function down(): void
    {
        Schema::table('entry_logs', function (Blueprint $table) {
            $table->dropIndex(['pass_holder_key']);
            $table->dropColumn(['pass_holder_name', 'pass_holder_key']);
        });
    }

    /**
     * Existing temporary-pass logs only identify their holder through the RFID
     * tag. Snapshot the name now so tap days can be counted even after a tag is
     * reassigned to another student.
     */
    private function backfillStudentTemporaryPassHolders(): void
    {
        $namesByTag = [];

        DB::table('student_temporary_passes')
            ->orderBy('id')
            ->get(['rfid_tag', 'student_name'])
            ->each(function ($pass) use (&$namesByTag) {
                $tag = $this->normalizeTag($pass->rfid_tag);

                if ($tag !== '') {
                    $namesByTag[$tag] = $pass->student_name;
                }
            });

        if ($namesByTag === []) {
            return;
        }

        DB::table('entry_logs')
            ->where('pass_type', 'student_temporary_pass')
            ->whereNotNull('card_uid')
            ->orderBy('id')
            ->chunkById(200, function ($logs) use ($namesByTag) {
                foreach ($logs as $log) {
                    $tag = $this->normalizeTag($log->card_uid);

                    if (! isset($namesByTag[$tag])) {
                        continue;
                    }

                    DB::table('entry_logs')->where('id', $log->id)->update([
                        'pass_holder_name' => $namesByTag[$tag],
                        'pass_holder_key' => $this->normalizeName($namesByTag[$tag]),
                    ]);
                }
            });
    }

    private function normalizeTag(?string $tag): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $tag));
    }

    private function normalizeName(?string $name): string
    {
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', (string) $name) ?? '';

        return Str::lower(trim(preg_replace('/\s+/', ' ', $cleaned) ?? ''));
    }
};
