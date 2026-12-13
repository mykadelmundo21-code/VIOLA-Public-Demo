<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $existingType = DB::table('violation_types')
            ->whereRaw('LOWER(name) = ?', ['others'])
            ->first();

        if ($existingType) {
            DB::table('violation_types')
                ->where('id', $existingType->id)
                ->update([
                    'name' => 'Others',
                    'category' => 'Other',
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            return;
        }

        DB::table('violation_types')->insert([
            'name' => 'Others',
            'category' => 'Other',
            'description' => 'Use this type when the reported violation is not listed.',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep the shared catalog option so rollback cannot remove a type already used by a case.
    }
};
