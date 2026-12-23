import type { Task, TaskInterval } from '@/types/task';
import { t } from './i18n.ts';
import type { TranslationKey } from './i18n.ts';

export type TaskFrequency = {
    days: TaskInterval;
    label: TranslationKey;
    hint: TranslationKey;
};

/** The choices of `App\Enums\TaskFrequency`, from most to least often. */
export const taskFrequencies: TaskFrequency[] = [
    { days: 1, label: 'task.daily', hint: 'task.daily_hint' },
    { days: 7, label: 'task.weekly', hint: 'task.weekly_hint' },
    { days: 15, label: 'task.biweekly', hint: 'task.biweekly_hint' },
    { days: 30, label: 'task.monthly', hint: 'task.monthly_hint' },
    { days: 90, label: 'task.quarterly', hint: 'task.quarterly_hint' },
];

/** The frequencies that have tasks, each with its own in the given order. */
export function groupByFrequency<T extends Pick<Task, 'interval_days'>>(
    tasks: T[],
): (TaskFrequency & { tasks: T[] })[] {
    return taskFrequencies
        .map((frequency) => ({
            ...frequency,
            tasks: tasks.filter(
                (task) => task.interval_days === frequency.days,
            ),
        }))
        .filter((group) => group.tasks.length > 0);
}

export function formatPoints(points: number): string {
    return points === 1
        ? t('task.points_one')
        : t('task.points_other', { count: points });
}
