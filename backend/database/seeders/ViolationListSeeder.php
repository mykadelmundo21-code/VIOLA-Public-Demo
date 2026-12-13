<?php

namespace Database\Seeders;

use App\Support\ViolationCatalog;
use Illuminate\Database\Seeder;

class ViolationListSeeder extends Seeder
{
    public function run(): void
    {
        ViolationCatalog::sync();
    }
}
