<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('students')
            ->orderBy('id')
            ->chunkById(100, function ($students): void {
                foreach ($students as $student) {
                    DB::table('student_enrollments')->insert([
                        'student_id' => $student->id,
                        'school_year' => $student->school_year,
                        'grade_level' => $student->grade_level,
                        'section' => $student->section,
                        'teacher_id' => $student->teacher_id,
                        'status' => $student->status,
                        'created_at' => $student->created_at,
                        'updated_at' => $student->updated_at,
                    ]);
                }
            });

        DB::table('violations')
            ->whereNull('enrollment_id')
            ->orderBy('id')
            ->chunkById(100, function ($violations): void {
                foreach ($violations as $violation) {
                    $enrollmentId = DB::table('student_enrollments')
                        ->where('student_id', $violation->student_id)
                        ->value('id');

                    if (! $enrollmentId) {
                        throw new RuntimeException(
                            "Could not find an enrollment for violation {$violation->id}."
                        );
                    }

                    DB::table('violations')
                        ->where('id', $violation->id)
                        ->update(['enrollment_id' => $enrollmentId]);
                }
            });

        DB::table('interventions')
            ->whereNull('enrollment_id')
            ->orderBy('id')
            ->chunkById(100, function ($interventions): void {
                foreach ($interventions as $intervention) {
                    $enrollmentId = DB::table('student_enrollments')
                        ->where('student_id', $intervention->student_id)
                        ->value('id');

                    if (! $enrollmentId) {
                        throw new RuntimeException(
                            "Could not find an enrollment for intervention {$intervention->id}."
                        );
                    }

                    DB::table('interventions')
                        ->where('id', $intervention->id)
                        ->update(['enrollment_id' => $enrollmentId]);
                }
            });

        Schema::table('violations', function (Blueprint $table) {
            $table->foreign('enrollment_id')
                ->references('id')
                ->on('student_enrollments')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('enrollment_id')
                ->nullable(false)
                ->change();
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->foreign('enrollment_id')
                ->references('id')
                ->on('student_enrollments')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('enrollment_id')
                ->nullable(false)
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            $table->dropForeign(['enrollment_id']);
            $table->unsignedBigInteger('enrollment_id')
                ->nullable()
                ->change();
        });

        Schema::table('violations', function (Blueprint $table) {
            $table->dropForeign(['enrollment_id']);
            $table->unsignedBigInteger('enrollment_id')
                ->nullable()
                ->change();
        });
    }
};
