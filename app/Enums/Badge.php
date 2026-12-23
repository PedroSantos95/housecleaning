<?php

namespace App\Enums;

use App\Support\Badges;

/**
 * What a member can earn once for steady work. The values are stored, so do
 * not rename or remove one. `Badges` says when each one is earned.
 *
 * A new case needs its rule there and `badge.<value>` and
 * `badge.<value>_text` in the translation files. Nothing else.
 *
 * @see Badges
 */
enum Badge: string
{
    case FirstTask = 'first_task';
    case WeekStreak = 'week_streak';
    case MonthStreak = 'month_streak';
    case TenInADay = 'ten_in_a_day';
    case EveryFrequency = 'every_frequency';
    case MonthWinner = 'month_winner';

    public function emoji(): string
    {
        return match ($this) {
            self::FirstTask => '🌱',
            self::WeekStreak => '🔥',
            self::MonthStreak => '🌟',
            self::TenInADay => '⚡',
            self::EveryFrequency => '🧩',
            self::MonthWinner => '🏆',
        };
    }

    public function label(): string
    {
        return __("badge.{$this->value}");
    }

    /** What the member did to earn it. */
    public function description(): string
    {
        return __("badge.{$this->value}_text");
    }
}
