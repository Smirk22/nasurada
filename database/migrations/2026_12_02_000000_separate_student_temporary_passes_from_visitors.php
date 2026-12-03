<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_temporary_passes')) {
            Schema::create('student_temporary_passes', function (Blueprint $table) {
                $table->id();
                $table->string('student_name');
                $table->string('id_type');
                $table->string('id_number');
                $table->string('visiting_department');
                $table->string('reason');
                $table->string('rfid_tag')->unique();
                $table->timestamp('removed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('entry_logs', 'pass_type')) {
            Schema::table('entry_logs', function (Blueprint $table) {
                $table->string('pass_type')->nullable()->after('card_uid');
            });
        }

        $studentVisitorIds = [];

        if (Schema::hasTable('visitors') && Schema::hasColumn('visitors', 'reason')) {
            $studentPasses = DB::table('visitors')
                ->whereNotNull('reason')
                ->get();

            foreach ($studentPasses as $pass) {
                $tag = $this->normalizeTag($pass->rfid_tag);

                DB::table('student_temporary_passes')->updateOrInsert(
                    ['rfid_tag' => $tag],
                    [
                        'student_name' => $pass->visitor_name,
                        'id_type' => $pass->id_type,
                        'id_number' => $pass->id_number,
                        'visiting_department' => $pass->visiting_department,
                        'reason' => $pass->reason,
                        'removed_at' => $pass->removed_at,
                        'created_at' => $pass->created_at,
                        'updated_at' => $pass->updated_at,
                    ]
                );

                DB::table('entry_logs')
                    ->where('visitor_id', $pass->id)
                    ->whereNull('card_uid')
                    ->update(['card_uid' => $tag]);

                $studentVisitorIds[] = $pass->id;
            }

            if ($studentVisitorIds !== []) {
                DB::table('entry_logs')
                    ->whereIn('visitor_id', $studentVisitorIds)
                    ->update(['pass_type' => 'student_temporary_pass']);
            }

            DB::table('visitors')->whereNotNull('reason')->delete();

            Schema::table('visitors', function (Blueprint $table) {
                $table->dropColumn('reason');
            });
        }

        if (Schema::hasColumn('entry_logs', 'visitor_id')) {
            // Preserve the card UID for old visitor scans before dropping the
            // foreign key. After this migration, logs identify temporary passes
            // by tag plus pass_type instead of a visitor_id column.
            $visitorTags = DB::table('visitors')
                ->whereNotNull('rfid_tag')
                ->pluck('rfid_tag', 'id');

            DB::table('entry_logs')
                ->whereNotNull('visitor_id')
                ->orderBy('id')
                ->chunkById(200, function ($logs) use ($visitorTags) {
                    foreach ($logs as $log) {
                        $updates = [];

                        if ($log->pass_type === null) {
                            $updates['pass_type'] = 'visitor';
                        }

                        if ($log->card_uid === null && isset($visitorTags[$log->visitor_id])) {
                            $updates['card_uid'] = $this->normalizeTag($visitorTags[$log->visitor_id]);
                        }

                        if ($updates !== []) {
                            DB::table('entry_logs')->where('id', $log->id)->update($updates);
                        }
                    }
                });

            Schema::table('entry_logs', function (Blueprint $table) {
                $table->dropConstrainedForeignId('visitor_id');
            });
        }

        $this->normalizeStoredTags();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('visitors', 'reason')) {
            Schema::table('visitors', function (Blueprint $table) {
                $table->string('reason')->nullable()->after('visiting_department');
            });
        }

        if (Schema::hasTable('student_temporary_passes')) {
            $passes = DB::table('student_temporary_passes')->get();

            foreach ($passes as $pass) {
                DB::table('visitors')->updateOrInsert(
                    ['rfid_tag' => $pass->rfid_tag],
                    [
                        'visitor_name' => $pass->student_name,
                        'id_type' => $pass->id_type,
                        'id_number' => $pass->id_number,
                        'visiting_department' => $pass->visiting_department,
                        'reason' => $pass->reason,
                        'removed_at' => $pass->removed_at,
                        'created_at' => $pass->created_at,
                        'updated_at' => $pass->updated_at,
                    ]
                );
            }

            Schema::dropIfExists('student_temporary_passes');
        }

        if (! Schema::hasColumn('entry_logs', 'visitor_id')) {
            Schema::table('entry_logs', function (Blueprint $table) {
                $table->foreignId('visitor_id')->nullable()->constrained()->nullOnDelete();
            });
        }

        if (Schema::hasColumn('entry_logs', 'pass_type')) {
            Schema::table('entry_logs', function (Blueprint $table) {
                $table->dropColumn('pass_type');
            });
        }
    }

    private function normalizeTag(?string $tag): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $tag));
    }

    private function normalizeStoredTags(): void
    {
        DB::table('visitors')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $normalized = $this->normalizeTag($row->rfid_tag);

                if ($normalized !== $row->rfid_tag) {
                    DB::table('visitors')->where('id', $row->id)->update(['rfid_tag' => $normalized]);
                }
            }
        });

        DB::table('student_temporary_passes')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $normalized = $this->normalizeTag($row->rfid_tag);

                if ($normalized !== $row->rfid_tag) {
                    DB::table('student_temporary_passes')->where('id', $row->id)->update(['rfid_tag' => $normalized]);
                }
            }
        });

        DB::table('entry_logs')->whereNotNull('card_uid')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $normalized = $this->normalizeTag($row->card_uid);

                if ($normalized !== $row->card_uid) {
                    DB::table('entry_logs')->where('id', $row->id)->update(['card_uid' => $normalized]);
                }
            }
        });
    }
};
