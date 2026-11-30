<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('jitsi_room')->nullable()->unique();
        });

        DB::table('events')
            ->whereNull('jitsi_room')
            ->orderBy('id')
            ->chunkById(100, function ($events): void {
                foreach ($events as $event) {
                    DB::table('events')
                        ->where('id', $event->id)
                        ->update(['jitsi_room' => 'easytime-'.$event->id.'-'.Str::lower(Str::random(32))]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropUnique(['jitsi_room']);
            $table->dropColumn('jitsi_room');
        });
    }
};
