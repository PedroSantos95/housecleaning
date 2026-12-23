import type { Member } from './household';

/** Who led a day, from `CompletionReport::dayLeaders()`. */
export type LedDay = {
    /** For example `2027-01-05`. */
    day: string;
    /** The ids of the members. More than one when they tied. */
    leaders: number[];
};

/** A member as the calendar shows them. */
export type CalendarMember = Pick<Member, 'id' | 'name' | 'color' | 'emoji'>;
