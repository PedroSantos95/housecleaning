import type { CalendarMember, LedDay } from '@/types/calendar';
import { formatDayAndMonth } from './dates.ts';
import { t } from './i18n.ts';

/** With more leaders than this, a day shows how many instead of each mark. */
export const MAX_MARKS = 3;

/**
 * A short mark for each member, by id, so that colour is never the only
 * signal: the emoji, or the first letters of the name. No two members share
 * one, also when they have the same emoji or initial. The order of the list
 * does not matter, so a mark stays the same when the standings change.
 */
export function marksOf(members: CalendarMember[]): Map<number, string> {
    const marks = new Map<number, string>();
    const taken = new Set<string>();

    for (const { id, name, emoji } of members.toSorted((a, b) => a.id - b.id)) {
        const letters = Array.from(name.trim());
        const initial = (letters[0] ?? '').toUpperCase();
        const choices = [
            emoji,
            initial,
            ...[1, 2].map(
                (end) => initial + letters.slice(1, end + 1).join(''),
            ),
            // Ten members at most take part, and removed ones may add to them.
            ...members.map((_member, index) => `${initial}${index + 2}`),
        ];
        const mark =
            choices.find((choice) => choice && !taken.has(choice)) ?? initial;

        taken.add(mark);
        marks.set(id, mark);
    }

    return marks;
}

/** The members who led at least one of the days, in the given order. */
export function leadersIn<T extends Pick<CalendarMember, 'id'>>(
    members: T[],
    days: LedDay[],
): T[] {
    const ids = new Set(days.flatMap(({ leaders }) => leaders));

    return members.filter(({ id }) => ids.has(id));
}

/** A day in words, for example «5 de janeiro: Ana e Rui». */
export function describeLedDay(day: string, names: string[]): string {
    return names.length === 0
        ? t('calendar.day_without_leader', { day: formatDayAndMonth(day) })
        : t('calendar.day_led', {
              day: formatDayAndMonth(day),
              names: new Intl.ListFormat('pt-PT').format(names),
          });
}
