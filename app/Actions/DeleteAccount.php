<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteAccount
{
    /**
     * Delete the account. Its member stays, without an account, while someone
     * else still uses the household. Otherwise nobody could ever open the
     * household again, so it is deleted with its records.
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $household = $user->member?->household;

            $user->delete();

            if ($household?->members()->whereNotNull('user_id')->doesntExist()) {
                $household->delete();
            }
        });
    }
}
