<?php

namespace App\Policies;

/**
 * Members read the tasks and the admin manages them.
 */
class TaskPolicy extends HouseholdOwnedPolicy {}
