import type { Standing } from '@/types/standing';
import { daysLeftInMonth } from './dates.ts';
import { t } from './i18n.ts';

/** Whether anyone has points. Without them nobody has a position to show. */
export function hasPoints(standings: Pick<Standing, 'isLeader'>[]): boolean {
    return standings.some((standing) => standing.isLeader);
}

/** The first members, and also the viewer when they are further down. */
export function summarize<T extends Pick<Standing, 'id'>>(
    standings: T[],
    ownId: number | undefined,
    limit = 3,
): T[] {
    return standings.filter(
        (standing, index) => index < limit || standing.id === ownId,
    );
}

/** How many tasks somebody did, for example «3 tarefas». */
export function formatTaskCount(count: number): string {
    return count === 1
        ? t('leaderboard.tasks_one')
        : t('leaderboard.tasks_other', { count });
}

/** How many times a task was done, for example «3 vezes». */
export function formatTimes(count: number): string {
    return count === 1
        ? t('leaderboard.times_one')
        : t('leaderboard.times_other', { count });
}

/** How long a streak is, for example «5 dias». */
export function formatStreak(count: number): string {
    return count === 1 ? t('streak.one') : t('streak.other', { count });
}

/** How many days the month still has after today. */
export function describeDaysLeft(today: string): string {
    const count = daysLeftInMonth(today);

    switch (count) {
        case 0:
            return t('leaderboard.last_day');
        case 1:
            return t('leaderboard.days_left_one');
        default:
            return t('leaderboard.days_left_other', { count });
    }
}
