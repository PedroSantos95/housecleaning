import type {
    MonthRecap,
    RecapHighlights,
    RecapStanding,
} from '@/types/result';
import { formatDayAndMonth, formatMonth } from './dates.ts';
import { t } from './i18n.ts';
import type { TranslationKey } from './i18n.ts';
import { formatTaskCount, formatTimes } from './standings.ts';
import { formatPoints } from './tasks.ts';

/** How many ties a highlight names before it only counts them. */
const MAX_TIES = 3;

export type Highlight = {
    key: keyof RecapHighlights;
    title: string;
    /** One for each tie. */
    items: string[];
    detail: string;
};

/** What the viewer did in the month, in a sentence. */
export function describeOwnMonth(own: RecapStanding | undefined): string {
    if (own === undefined) {
        return t('recap.own_absent');
    }

    if (own.taskCount === 0) {
        return t('recap.own_nothing');
    }

    return t('recap.own', {
        points: formatPoints(own.points),
        tasks: formatTaskCount(own.taskCount),
        position: t('leaderboard.position', { position: own.position }),
    });
}

/** The best day of a member, for example «Melhor dia: 5 de janeiro, 11 pontos». */
export function describeBestDay(
    standing: Pick<RecapStanding, 'bestDay'>,
): string {
    return standing.bestDay === null
        ? ''
        : t('recap.own_best_day', {
              day: formatDayAndMonth(standing.bestDay.day),
              points: formatPoints(standing.bestDay.points),
          });
}

/**
 * How the viewer compares with the month before. Empty when there is nothing
 * to compare with, such as in the first month.
 */
export function compareWithPrevious(
    own: Pick<RecapStanding, 'points'> | undefined,
    previous: MonthRecap['previous'],
): string {
    if (own === undefined || previous === null) {
        return '';
    }

    const difference = own.points - previous.points;
    const key: TranslationKey =
        difference === 0
            ? 'recap.same'
            : difference > 0
              ? 'recap.more'
              : 'recap.less';

    return t(key, {
        difference: formatPoints(Math.abs(difference)),
        month: formatMonth(previous.month).toLowerCase(),
        points: formatPoints(previous.points),
        tasks: formatTaskCount(previous.taskCount),
    });
}

function withEmoji(task: { name: string; emoji: string | null }): string {
    return task.emoji === null ? task.name : `${task.emoji} ${task.name}`;
}

function limit(items: string[]): string[] {
    return items.length <= MAX_TIES
        ? items
        : [
              ...items.slice(0, MAX_TIES),
              t('recap.more_ties', { count: items.length - MAX_TIES }),
          ];
}

/** The highlights as text, in the order to show. */
export function describeHighlights(
    { mostDone, bestDay, mostValuable, busiestDay }: RecapHighlights,
    standings: Pick<RecapStanding, 'id' | 'name'>[],
): Highlight[] {
    const nameOf = (memberId: number) =>
        standings.find(({ id }) => id === memberId)?.name ?? '';

    return [
        {
            key: 'mostDone',
            title: t('recap.most_done'),
            items: limit(mostDone.tasks.map(withEmoji)),
            detail: formatTimes(mostDone.count),
        },
        {
            key: 'bestDay',
            title: t('recap.best_day'),
            items: limit(
                bestDay.days.map(({ memberId, day }) =>
                    t('recap.member_on_day', {
                        name: nameOf(memberId),
                        day: formatDayAndMonth(day),
                    }),
                ),
            ),
            detail: formatPoints(bestDay.points),
        },
        {
            key: 'mostValuable',
            title: t('recap.most_valuable'),
            items: limit(
                mostValuable.tasks.map((task) =>
                    t('recap.task_by', {
                        task: withEmoji(task),
                        names: new Intl.ListFormat('pt-PT').format(
                            task.memberIds.map(nameOf),
                        ),
                    }),
                ),
            ),
            detail: formatPoints(mostValuable.points),
        },
        {
            key: 'busiestDay',
            title: t('recap.busiest_day'),
            items: limit(busiestDay.days.map(formatDayAndMonth)),
            detail: `${formatTaskCount(busiestDay.count)} · ${formatPoints(busiestDay.points)}`,
        },
    ];
}
