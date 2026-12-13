<?php

use App\Support\ViolationCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ViolationCatalog::sync();
    }

    public function down(): void
    {
        // Keep catalog entries and case references intact when rolling back.
    }
};
