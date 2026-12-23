import type { MemberColor } from './household';

export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type AppVariant = 'header' | 'sidebar';

/** Something to celebrate for a moment, from the `celebration` or `badges` flash. */
export type Celebration = {
    /** Of the member it is about. */
    color: MemberColor;
    /** Short, such as «+8» or an emoji. */
    highlight: string;
    title: string | null;
    /** With confetti and for longer. */
    isBig: boolean;
};

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** The completion that «Anular» in the message removes. */
    undo?: number | null;
};
