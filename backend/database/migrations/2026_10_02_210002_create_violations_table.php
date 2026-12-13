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
        Schema::create('violations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('violation_type_id')->index('violations_violation_type_id_foreign');
            $table->unsignedBigInteger('reported_by')->index('violations_reported_by_foreign');
            $table->dateTime('incident_at');
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->enum('status', ['reported', 'under_review', 'resolved', 'closed'])->default('reported')->index();
            $table->timestamps();

            $table->index(['student_id', 'incident_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('violations');
    }
};
