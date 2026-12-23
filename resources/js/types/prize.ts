/** The prize of a month, from `App\Models\MonthlyPrize`. */
export type MonthPrize = {
    /** For example `2027-01`. */
    month: string;
    /** What the admin wrote, or null while there is none. */
    description: string | null;
    /** When it last changed, in UTC. */
    updated_at: string | null;
};
