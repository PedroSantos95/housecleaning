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
        Schema::create('points_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained();
            // Who proposed it.
            $table->foreignId('member_id')->constrained();
            $table->unsignedSmallInteger('points');
            $table->string('reason', 200)->nullable();
            // A case of App\Enums\ProposalStatus.
            $table->string('status', 20);
            // Set when it stops being open, whatever the reason.
            $table->foreignId('decided_by_member_id')->nullable()->constrained('members');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'status']);
            $table->index(['task_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('points_proposals');
    }
};
