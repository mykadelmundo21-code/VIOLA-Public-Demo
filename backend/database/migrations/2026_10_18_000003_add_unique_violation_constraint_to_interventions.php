<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicate = DB::table('interventions')
            ->select('violation_id')
            ->groupBy('violation_id')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate) {
            throw new RuntimeException(
                'Cannot enforce one intervention per violation while duplicate intervention records exist. Resolve duplicates before rerunning this migration.'
            );
        }

        Schema::table('interventions', function (Blueprint $table) {
            $table->unique('violation_id');
        });
    }

    public function down(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            $table->dropUnique(['violation_id']);
        });
    }
};
