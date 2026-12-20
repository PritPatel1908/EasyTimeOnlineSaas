<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('general_configurations')) {
            return;
        }

        DB::table('general_configurations')->updateOrInsert(
            ['key' => 'live_punch_display_mode'],
            [
                'value' => 'live',
                'deleted_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('general_configurations')) {
            DB::table('general_configurations')
                ->where('key', 'live_punch_display_mode')
                ->delete();
        }
    }
};
