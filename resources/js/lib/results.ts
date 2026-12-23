import type { MonthResult } from '@/types/result';
import type { Standing } from '@/types/standing';
import { formatMonth } from './dates.ts';
import { t } from './i18n.ts';
import { formatPoints } from './tasks.ts';

/** The members on the top score, all of them when tied. Empty without points. */
export function winnersOf<T extends Pick<Standing, 'isLeader'>>(
    standings: T[],
): T[] {
    return standings.filter((standing) => standing.isLeader);
}

/** Who won a month, for example «Ana e Rui ganharam janeiro de 2027». */
export function describeWinners(
    result: Pick<MonthResult, 'month'> & {
        standings: Pick<Standing, 'name' | 'isLeader'>[];
    },
): string {
    const month = formatMonth(result.month).toLowerCase();
    const names = winnersOf(result.standings).map(({ name }) => name);

    if (names.length === 0) {
        return t('result.no_winner', { month });
    }

    return t(names.length === 1 ? 'result.winner_one' : 'result.winner_other', {
        names: new Intl.ListFormat('pt-PT').format(names),
        month,
    });
}

/** The top score, for example «17 pontos cada». Empty without points. */
export function describeTopScore(
    standings: Pick<Standing, 'points' | 'isLeader'>[],
): string {
    const winners = winnersOf(standings);

    if (winners.length === 0) {
        return '';
    }

    const points = formatPoints(winners[0].points);

    return winners.length === 1 ? points : t('result.points_each', { points });
}

/** What the winner got, or that there was nothing. */
export function describePrize(prize: string | null): string {
    return prize === null ? t('result.no_prize') : t('prize.label', { prize });
}
