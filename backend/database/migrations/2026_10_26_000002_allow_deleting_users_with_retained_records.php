<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('violations', function (Blueprint $table) {
            $table->dropForeign('violations_reported_by_foreign');
            $table->unsignedBigInteger('reported_by')->nullable()->change();
        });

        Schema::table('violations', function (Blueprint $table) {
            $table->foreign('reported_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->dropForeign('interventions_recorded_by_foreign');
            $table->unsignedBigInteger('recorded_by')->nullable()->change();
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->foreign('recorded_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('violations', function (Blueprint $table) {
            $table->dropForeign('violations_reported_by_foreign');
            $table->foreign('reported_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->dropForeign('interventions_recorded_by_foreign');
            $table->foreign('recorded_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }
};
