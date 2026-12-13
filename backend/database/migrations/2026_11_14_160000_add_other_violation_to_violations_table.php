<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->string('other_violation', 255)->nullable()->after('violation_type_id');
        });

        DB::table('violations')
            ->select('id', 'description')
            ->whereNotNull('description')
            ->orderBy('id')
            ->chunkById(100, function ($violations): void {
                foreach ($violations as $violation) {
                    if (preg_match('/^\s*Other violation:\s*(.+?)(?:\r?\n|$)/iu', $violation->description, $matches) !== 1) {
                        continue;
                    }

                    $otherViolation = trim($matches[1]);

                    if ($otherViolation !== '') {
                        DB::table('violations')
                            ->where('id', $violation->id)
                            ->update(['other_violation' => $otherViolation]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->dropColumn('other_violation');
        });
    }
};
