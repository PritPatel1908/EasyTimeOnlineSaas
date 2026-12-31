<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->boolean('allow_backdated_short_leave')->default(false);
            $table->unsignedInteger('backdated_short_leave_day_limit')->nullable();
            $table->boolean('allow_advanced_short_leave')->default(true);
            $table->boolean('add_extra_limit_for_female_employees')->default(false);
            $table->decimal('extra_maximum_hours_of_short_leaves', 8, 2)->nullable();
            $table->decimal('extra_maximum_hours_of_short_leaves_allowed_per_application', 8, 2)->nullable();
            $table->unsignedInteger('extra_maximum_occurrence_of_short_leave_in_a_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn([
                'allow_backdated_short_leave',
                'backdated_short_leave_day_limit',
                'allow_advanced_short_leave',
                'add_extra_limit_for_female_employees',
                'extra_maximum_hours_of_short_leaves',
                'extra_maximum_hours_of_short_leaves_allowed_per_application',
                'extra_maximum_occurrence_of_short_leave_in_a_month',
            ]);
        });
    }
};
