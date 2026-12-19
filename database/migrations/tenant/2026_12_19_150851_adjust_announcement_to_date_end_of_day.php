<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('announcements')
            ->select(['id', 'to_date'])
            ->orderBy('id')
            ->chunkById(500, function ($announcements): void {
                foreach ($announcements as $announcement) {
                    $endDate = Carbon::parse($announcement->to_date);

                    if ($endDate->format('H:i:s') !== '00:00:00') {
                        continue;
                    }

                    DB::table('announcements')
                        ->where('id', $announcement->id)
                        ->update(['to_date' => $endDate->endOfDay()->format('Y-m-d H:i:s')]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Do not truncate explicit end times added after this migration.
    }
};
