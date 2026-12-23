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
        Schema::create('member_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained();
            // A case of `App\Enums\Badge`, so a new one needs no migration.
            $table->string('badge', 40);
            // The calendar day in the timezone of the household.
            $table->date('earned_on');
            // Null while its owner has not seen it.
            $table->timestamp('announced_at')->nullable();

            // A badge is earned once, also when two requests arrive together.
            $table->unique(['member_id', 'badge']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('member_badges');
    }
};
