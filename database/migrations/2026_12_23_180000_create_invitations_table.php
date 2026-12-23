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
            $table->timestamp('removed_at')->nullable();
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_id')->constrained('members')->cascadeOnDelete();
            // The existing place this invitation hands over. Null for an
            // invitation that adds a new member.
            $table->foreignId('member_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // The invitation to accept once the email is verified. Without a
            // foreign key, because SQLite would rebuild the users table.
            $table->unsignedBigInteger('invitation_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('invitation_id');
        });

        Schema::dropIfExists('invitations');

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('removed_at');
        });
    }
};
