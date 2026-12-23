import type { Member } from './household';

/** The place of a member in a month, from `App\Support\Leaderboard`. */
export type Standing = Pick<Member, 'id' | 'name' | 'color' | 'emoji'> & {
    points: number;
    /** Shared by members with the same points. */
    position: number;
    /** More than one member can lead. Nobody does without points. */
    isLeader: boolean;
    /** Whether they left the household. Their records still count. */
    isRemoved: boolean;
};

/** A task a member did in the month. */
export type DoneTask = {
    id: number;
    name: string;
    emoji: string | null;
    /** How many times. */
    count: number;
    /** What all of them brought. */
    points: number;
};

/** A badge of a member, from `App\Support\Badges`. */
export type EarnedBadge = {
    key: string;
    emoji: string;
    name: string;
    description: string;
    /** A day in the household, such as `2027-01-05`. */
    earned_on: string;
};

export type ListedStanding = Standing & {
    tasks: DoneTask[];
    /** Days in a row with records, up to today or yesterday. */
    streak: number;
    badges: EarnedBadge[];
};
