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
        Schema::table('interventions', function (Blueprint $table) {
            $table->foreign(['recorded_by'])->references(['id'])->on('users')->onUpdate('no action')->onDelete('restrict');
            $table->foreign(['student_id'])->references(['id'])->on('students')->onUpdate('no action')->onDelete('cascade');
            $table->foreign(['violation_id'])->references(['id'])->on('violations')->onUpdate('no action')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            $table->dropForeign('interventions_recorded_by_foreign');
            $table->dropForeign('interventions_student_id_foreign');
            $table->dropForeign('interventions_violation_id_foreign');
        });
    }
};
