<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->unsignedBigInteger('enrollment_id')
                ->nullable()
                ->after('student_id')
                ->index();
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->unsignedBigInteger('enrollment_id')
                ->nullable()
                ->after('student_id')
                ->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            $table->dropColumn('enrollment_id');
        });

        Schema::table('violations', function (Blueprint $table) {
            $table->dropColumn('enrollment_id');
        });
    }
};
