import type {
    ActivityRecord,
    ListedCompletion,
    ListedTask,
    PointsProposal,
    Task,
    TaskInterval,
} from '@/types/task';
import { daysBetween, formatDay, weekdayOf } from './dates.ts';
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

/** What a task is worth, for example «8 + 3 pontos» with a bonus. */
export function formatPoints(points: number, bonus = 0): string {
    if (bonus > 0) {
        return t('task.points_with_bonus', { points, bonus });
    }

    return points === 1
        ? t('task.points_one')
        : t('task.points_other', { count: points });
}

/** When a task was last done and by whom. */
export function describeLastDone(
    task: Pick<ListedTask, 'last_done_on' | 'last_done_by'>,
    today: string,
): string {
    if (task.last_done_on === null) {
        return t('completion.never');
    }

    const name = task.last_done_by ?? '';

    return task.last_done_on === today
        ? t('completion.last_today', { name })
        : t('completion.last', { day: formatDay(task.last_done_on), name });
}

/** Name a day up to today, for example «Ontem, 04/01/2027». */
export function describePastDay(day: string, today: string): string {
    const weekday = weekdayOf(day);
    const name =
        { 0: t('day.today'), 1: t('day.yesterday') }[daysBetween(day, today)] ??
        weekday.charAt(0).toUpperCase() + weekday.slice(1);

    return `${name}, ${formatDay(day)}`;
}

/** The records of each day, in the order they come. */
export function groupByDay<T extends { done_on: string }>(
    completions: T[],
): { day: string; completions: T[] }[] {
    const days = [...new Set(completions.map((done) => done.done_on))];

    return days.map((day) => ({
        day,
        completions: completions.filter((done) => done.done_on === day),
    }));
}

/**
 * The bonus in a record, whose it is and who entered it, for example «com 3 de
 * bónus · Ana · registado por Pedro». A list with the records of one person
 * leaves out the name.
 */
export function describeRecord(
    completion: Pick<
        ListedCompletion,
        'bonus_points' | 'member_name' | 'logged_by_name'
    >,
    showsMember: boolean,
): string {
    const { bonus_points, member_name, logged_by_name } = completion;

    return [
        bonus_points > 0
            ? t('completion.with_bonus', { count: bonus_points })
            : null,
        showsMember ? member_name : null,
        logged_by_name === null
            ? null
            : t('completion.logged_by', { name: logged_by_name }),
    ]
        .filter((part) => part !== null)
        .join(' · ');
}

/** How long ago something happened, for example «há 5 min» or «há 2 dias». */
export function describeAgo(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const days = Math.floor(hours / 24);

    if (minutes < 1) {
        return t('ago.now');
    }

    if (hours < 1) {
        return t('ago.minutes', { count: minutes });
    }

    if (days < 1) {
        return t('ago.hours', { count: hours });
    }

    return days === 1 ? t('ago.day') : t('ago.days', { count: days });
}

/**
 * A record in the recent activity, for example «Ana · registado por Pedro ·
 * feita a 04/01/2027 · há 5 min».
 */
export function describeActivity(
    record: Pick<
        ActivityRecord,
        | 'bonus_points'
        | 'member_name'
        | 'logged_by_name'
        | 'for_day'
        | 'minutes_ago'
    >,
): string {
    return [
        describeRecord(record, true),
        record.for_day === null
            ? null
            : t('activity.for_day', { day: formatDay(record.for_day) }),
        describeAgo(record.minutes_ago),
    ]
        .filter((part) => part !== null)
        .join(' · ');
}

/** How far a due day is from today, for example «há 3 dias» or «amanhã». */
export function describeDueDistance(nextDueOn: string, today: string): string {
    const days = daysBetween(today, nextDueOn);

    switch (days) {
        case -1:
            return t('due.yesterday');
        case 0:
            return t('due.today');
        case 1:
            return t('due.tomorrow');
        default:
            return days < 0
                ? t('due.days_ago', { count: -days })
                : t('due.in_days', { count: days });
    }
}

/** When a task is due again. The server works out the day. */
export function describeDue(nextDueOn: string, today: string): string {
    if (nextDueOn === today) {
        return t('completion.due_today');
    }

    return t(
        nextDueOn < today ? 'completion.overdue' : 'completion.due_later',
        {
            day: formatDay(nextDueOn),
        },
    );
}

/**
 * How a proposal ended, for example «Aceite por Pedro · 05/01/2027». Empty
 * while it is open.
 */
export function describeOutcome(
    proposal: Pick<PointsProposal, 'status' | 'decided_by_name' | 'decided_on'>,
): string {
    if (proposal.status === 'open') {
        return '';
    }

    const outcome = t(`proposal.${proposal.status}`);
    const day = formatDay(proposal.decided_on ?? '');

    // A closed one was not decided by anyone.
    return proposal.status === 'closed' || proposal.decided_by_name === null
        ? t('proposal.outcome', { outcome, day })
        : t('proposal.outcome_by', {
              outcome,
              name: proposal.decided_by_name,
              day,
          });
}
