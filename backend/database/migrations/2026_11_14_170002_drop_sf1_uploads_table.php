<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sf1_uploads');
    }

    public function down(): void
    {
        Schema::create('sf1_uploads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('teacher_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('original_name');
            $table->string('file_path');
            $table->string('school_year', 20)->nullable();
            $table->string('grade_level')->nullable();
            $table->string('section')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'created_at']);
        });
    }
};
