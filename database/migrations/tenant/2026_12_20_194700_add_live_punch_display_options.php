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

        $oldMode = DB::table('general_configurations')
            ->where('key', 'live_punch_display_mode')
            ->value('value');
        $values = [
            'live_punch_show_live' => $oldMode === null || $oldMode === 'live' ? '1' : '0',
            'live_punch_show_late' => $oldMode === 'late' ? '1' : '0',
            'live_punch_show_early' => $oldMode === 'early' ? '1' : '0',
        ];

        foreach ($values as $key => $value) {
            DB::table('general_configurations')->updateOrInsert(
                ['key' => $key],
                [
                    'value' => $value,
                    'deleted_at' => null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('general_configurations')) {
            DB::table('general_configurations')
                ->whereIn('key', [
                    'live_punch_show_live',
                    'live_punch_show_late',
                    'live_punch_show_early',
                ])
                ->delete();
        }
    }
};
