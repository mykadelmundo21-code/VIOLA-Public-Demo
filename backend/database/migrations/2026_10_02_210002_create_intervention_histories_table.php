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
        Schema::create('intervention_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('intervention_id');
            $table->unsignedBigInteger('modified_by')->nullable()->index('intervention_histories_modified_by_foreign');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();

            $table->index(['intervention_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('intervention_histories');
    }
};
