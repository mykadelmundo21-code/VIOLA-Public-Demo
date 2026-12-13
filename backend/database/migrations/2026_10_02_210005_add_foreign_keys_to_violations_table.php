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
            $table->foreign(['reported_by'])->references(['id'])->on('users')->onUpdate('no action')->onDelete('restrict');
            $table->foreign(['student_id'])->references(['id'])->on('students')->onUpdate('no action')->onDelete('cascade');
            $table->foreign(['violation_type_id'])->references(['id'])->on('violation_types')->onUpdate('no action')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->dropForeign('violations_reported_by_foreign');
            $table->dropForeign('violations_student_id_foreign');
            $table->dropForeign('violations_violation_type_id_foreign');
        });
    }
};
