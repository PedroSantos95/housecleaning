<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            // Whether overdue tasks are worth more.
            $table->boolean('overdue_bonus')->default(false);
        });

        Schema::table('completions', function (Blueprint $table) {
            // The part of `points` that was a bonus for an overdue task.
            $table->unsignedSmallInteger('bonus_points')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('completions', function (Blueprint $table) {
            $table->dropColumn('bonus_points');
        });

        Schema::table('households', function (Blueprint $table) {
            $table->dropColumn('overdue_bonus');
        });
    }
};
