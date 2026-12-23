/** The cases of `App\Enums\TaskFrequency`, in days. */
export type TaskInterval = 1 | 7 | 15 | 30 | 90;

export type Task = {
    id: number;
    name: string;
    emoji: string | null;
    points: number;
    interval_days: TaskInterval;
};

/** A task in a list, with its last completion. Days are like `2027-01-05`. */
export type ListedTask = Task & {
    last_done_on: string | null;
    last_done_by: string | null;
    next_due_on: string;
};
