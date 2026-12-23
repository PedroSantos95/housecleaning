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
