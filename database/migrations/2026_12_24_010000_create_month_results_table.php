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
        Schema::create('month_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            // The first day of the month, like `monthly_prizes.month`.
            $table->date('month');
            $table->string('prize', 120)->nullable();
            // Copies, so nothing that changes later reaches the result.
            $table->json('standings');
            $table->timestamp('closed_at');

            // A month is closed once, also when two requests arrive together.
            $table->unique(['household_id', 'month']);
        });

        Schema::table('members', function (Blueprint $table) {
            // The latest month whose result this member put away on Hoje.
            $table->date('dismissed_month')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('dismissed_month');
        });

        Schema::dropIfExists('month_results');
    }
};
