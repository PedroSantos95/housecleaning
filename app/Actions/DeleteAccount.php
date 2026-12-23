<?php

namespace App\Actions;

use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteAccount
{
    /**
     * Delete the account. Its member stays, without an account, while someone
     * else still uses the household. Otherwise nobody could ever open the
     * household again, so it is deleted with its records.
     *
     * The admin cannot leave a household that others still use, because it
     * would be left without one.
     *
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $member = $user->member;
            // The lock keeps anyone from joining in the meantime.
            $household = Household::query()->lockForUpdate()->find($member?->household_id);

            if ($member?->isAdmin() && $household?->members()->whereNotNull('user_id')->whereKeyNot($member->id)->exists()) {
                throw ValidationException::withMessages(['account' => __('delete_account.admin')]);
            }

            $user->delete();

            if ($household?->members()->whereNotNull('user_id')->doesntExist()) {
                $household->delete();
            }
        });
    }
}
