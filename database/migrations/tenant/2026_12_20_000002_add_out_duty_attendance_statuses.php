<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('status_masters')->insert([
            [
                'code' => 'POD',
                'alias' => 'POD',
                'description' => 'Present in the first half and on out duty in the second half.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'ODP',
                'alias' => 'ODP',
                'description' => 'On out duty in the first half and present in the second half.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'AOD',
                'alias' => 'AOD',
                'description' => 'Absent in the first half and on out duty in the second half.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'ODA',
                'alias' => 'ODA',
                'description' => 'On out duty in the first half and absent in the second half.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        // Keep status masters because attendance records may already reference them.
    }
};
