<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\ViolationCatalog;

return new class extends Migration
{
    public function up(): void
    {
        ViolationCatalog::sync();
    }

    public function down(): void
    {
        // Keep shared violation types so rollback cannot remove types already used by cases.
    }
};
