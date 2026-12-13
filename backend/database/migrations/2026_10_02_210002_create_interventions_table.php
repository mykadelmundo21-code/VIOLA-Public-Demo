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
        Schema::create('interventions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('student_id')->index();
            $table->unsignedBigInteger('violation_id')->index();
            $table->unsignedBigInteger('recorded_by')->index('interventions_recorded_by_foreign');
            $table->string('intervention_type');
            $table->text('reason')->nullable();
            $table->date('start_date');
            $table->date('follow_up_date')->nullable();
            $table->enum('status', ['scheduled', 'active', 'completed'])->default('scheduled')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('interventions');
    }
};
