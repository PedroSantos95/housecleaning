import type { Member } from './household';
import type { ListedCompletion } from './task';

/** Who led a day, from `CompletionReport::dayLeaders()`. */
export type LedDay = {
    /** For example `2027-01-05`. */
    day: string;
    /** The ids of the members. More than one when they tied. */
    leaders: number[];
};

/** A record in the detail of a day. */
export type CalendarRecord = Pick<
    ListedCompletion,
    'id' | 'name' | 'emoji' | 'points' | 'bonus_points' | 'logged_by_name'
>;

/** A day with who did what on it, from `App\Support\CalendarMonth`. */
export type CalendarDay = LedDay & {
    /** Who has records, with the most points first. */
    members: { id: number; points: number; records: CalendarRecord[] }[];
};

/** A member as the calendar shows them. */
export type CalendarMember = Pick<Member, 'id' | 'name' | 'color' | 'emoji'>;
