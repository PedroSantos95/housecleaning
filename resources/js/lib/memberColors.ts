import type { MemberColor } from '@/types';
import type { TranslationKey } from './i18n.ts';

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

/** The palette, in the order it is handed out. */
export const memberColors = Object.keys(memberColorClasses) as MemberColor[];

export const memberColorLabels: Record<MemberColor, TranslationKey> = {
    blue: 'member.color_blue',
    orange: 'member.color_orange',
    green: 'member.color_green',
    pink: 'member.color_pink',
    yellow: 'member.color_yellow',
    purple: 'member.color_purple',
    teal: 'member.color_teal',
    red: 'member.color_red',
    brown: 'member.color_brown',
    gray: 'member.color_gray',
};
