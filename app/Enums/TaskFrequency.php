<?php

namespace App\Enums;

/**
 * The intervals the admin can choose, in days. A task stores the number in
 * `interval_days`. Keep in step with `resources/js/lib/tasks.ts`.
 */
enum TaskFrequency: int
{
    case Daily = 1;
    case Weekly = 7;
    case Biweekly = 15;
    case Monthly = 30;
    case Quarterly = 90;
}
