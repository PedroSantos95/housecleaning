<?php

namespace App\Enums;

/**
 * The palette for members, in the order it is handed out. The database holds
 * the key. The values for light and dark mode are the `--member-*` variables
 * in `resources/css/app.css`.
 */
enum MemberColor: string
{
    case Blue = 'blue';
    case Orange = 'orange';
    case Green = 'green';
    case Pink = 'pink';
    case Yellow = 'yellow';
    case Purple = 'purple';
    case Teal = 'teal';
    case Red = 'red';
    case Brown = 'brown';
    case Gray = 'gray';

    /**
     * @param  iterable<self>  $taken
     */
    public static function firstFree(iterable $taken): ?self
    {
        $taken = [...$taken];

        return array_find(self::cases(), fn (self $color): bool => ! in_array($color, $taken, true));
    }
}
