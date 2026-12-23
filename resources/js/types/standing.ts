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

export type ListedStanding = Standing & { tasks: DoneTask[] };
