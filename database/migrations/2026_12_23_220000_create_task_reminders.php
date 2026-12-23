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
        Schema::table('members', function (Blueprint $table) {
            // The hour of the daily email, from 0 to 23, in the timezone of
            // the household. Null when it is off.
            $table->unsignedTinyInteger('reminder_hour')->nullable();
        });

        Schema::create('task_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            // A calendar day such as 2027-01-05, in the timezone of the
            // household. Text, like `completions.done_on`.
            $table->string('sent_on', 10);
            $table->timestamps();

            // One reminder a day, also when the command runs twice.
            $table->unique(['member_id', 'sent_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_reminders');

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('reminder_hour');
        });
    }
};
