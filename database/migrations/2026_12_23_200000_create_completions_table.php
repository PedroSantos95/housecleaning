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
        Schema::create('completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            // No delete rule, so a task or a member with records stays.
            $table->foreignId('task_id')->constrained();
            // Who earns the points, and who entered the record.
            $table->foreignId('member_id')->constrained();
            $table->foreignId('logged_by_member_id')->constrained('members');
            // The task as it was at that moment.
            $table->string('task_name');
            $table->unsignedSmallInteger('points');
            // The calendar day in the timezone of the household.
            $table->date('done_on');
            $table->string('idempotency_key', 64);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['household_id', 'done_on']);
            $table->index(['task_id', 'done_on']);
            // A repeated request finds the record of the first one.
            $table->unique(['logged_by_member_id', 'task_id', 'idempotency_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('completions');
    }
};
