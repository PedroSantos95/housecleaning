<?php

namespace App\Actions;

use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateHousehold
{
    /**
     * Create a household with the person as its admin. The database refuses a
     * second membership for the same user, and then nothing is created.
     */
    public function handle(User $user, string $name): Household
    {
        return DB::transaction(function () use ($user, $name): Household {
            $household = Household::create(['name' => $name]);

            $member = $household->members()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => MemberRole::Admin,
                'color' => $household->nextColor(),
            ]);

            $user->setRelation('member', $member);

            return $household;
        });
    }
}
