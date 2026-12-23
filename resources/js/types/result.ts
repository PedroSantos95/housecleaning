import type { LedDay } from './calendar';
import type { Standing } from './standing';

/** How a closed month ended, from `App\Models\MonthResult`. */
export type MonthResult = {
    id: number;
    /** For example `2027-01`. */
    month: string;
    /** What the winner got, or null when the admin had not said. */
    prize: string | null;
    /** With the names and colours of that time. Whoever leads won. */
    standings: Standing[];
};

type RecapTask = { id: number; name: string; emoji: string | null };

/** What stood out in a month. Everything that ties is in the lists. */
export type RecapHighlights = {
    mostDone: { count: number; tasks: RecapTask[] };
    /** The most points a member made in a day. */
    bestDay: { points: number; days: { memberId: number; day: string }[] };
    /** The record with the most points, and who did it. */
    mostValuable: {
        points: number;
        tasks: (RecapTask & { memberIds: number[] })[];
    };
    /** The day with the most tasks. */
    busiestDay: { count: number; points: number; days: string[] };
};

export type RecapStanding = Standing & {
    taskCount: number;
    /** The first one when several tie. Null without points. */
    bestDay: { day: string; points: number } | null;
};

/** The recap of a closed month, from `App\Support\MonthRecap`. */
export type MonthRecap = {
    result: Omit<MonthResult, 'standings'> & { standings: RecapStanding[] };
    /** What the whole household did. */
    taskCount: number;
    /** Null in a month without records. */
    highlights: RecapHighlights | null;
    days: LedDay[];
    /** What the viewer did in the month before, when there is one. */
    previous: { month: string; points: number; taskCount: number } | null;
};
