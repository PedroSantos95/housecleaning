import type { MemberColor } from '@/types';

/**
 * Background and readable text for each colour in `App\Enums\MemberColor`.
 * The values are in `resources/css/app.css`.
 */
export const memberColorClasses: Record<MemberColor, string> = {
    blue: 'bg-member-blue text-member-foreground',
    orange: 'bg-member-orange text-member-foreground',
    green: 'bg-member-green text-member-foreground',
    pink: 'bg-member-pink text-member-foreground',
    yellow: 'bg-member-yellow text-member-foreground',
    purple: 'bg-member-purple text-member-foreground',
    teal: 'bg-member-teal text-member-foreground',
    red: 'bg-member-red text-member-foreground',
    brown: 'bg-member-brown text-member-foreground',
    gray: 'bg-member-gray text-member-foreground',
};
