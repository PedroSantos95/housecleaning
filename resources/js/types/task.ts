/** The cases of `App\Enums\TaskFrequency`, in days. */
export type TaskInterval = 1 | 7 | 15 | 30 | 90;

export type Task = {
    id: number;
    name: string;
    emoji: string | null;
    points: number;
    interval_days: TaskInterval;
};
