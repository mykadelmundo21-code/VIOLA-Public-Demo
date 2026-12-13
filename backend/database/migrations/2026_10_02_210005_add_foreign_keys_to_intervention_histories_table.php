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
        Schema::table('intervention_histories', function (Blueprint $table) {
            $table->foreign(['intervention_id'])->references(['id'])->on('interventions')->onUpdate('no action')->onDelete('cascade');
            $table->foreign(['modified_by'])->references(['id'])->on('users')->onUpdate('no action')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('intervention_histories', function (Blueprint $table) {
            $table->dropForeign('intervention_histories_intervention_id_foreign');
            $table->dropForeign('intervention_histories_modified_by_foreign');
        });
    }
};
