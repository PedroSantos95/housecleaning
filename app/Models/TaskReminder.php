<?php

namespace App\Models;

use App\Jobs\SendTaskReminder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Support\Carbon;

/**
 * The daily email of a member was sent on a day. It is saved just before
 * sending, and a unique index allows one for each member and day.
 *
 * `sent_on` is a calendar day such as `2027-01-05`, in the timezone of the
 * household, kept as text like `Completion::$done_on`.
 *
 * @see SendTaskReminder
 *
 * @property int $id
 * @property int $member_id
 * @property string $sent_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['member_id', 'sent_on'])]
class TaskReminder extends HouseholdOwnedModel {}
