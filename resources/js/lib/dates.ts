/**
 * Days and months in the household's timezone. A day is `2027-01-05` and a
 * month is `2027-01`. Keep in step with `App\Support\HouseholdTime`.
 */

/** The calendar day of an instant, for example a stored UTC time. */
export function dayOf(instant: string | Date, timeZone: string): string {
    const parts = new Intl.DateTimeFormat('en', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date(instant));
    const part = (type: string) =>
        parts.find((candidate) => candidate.type === type)?.value;

    return `${part('year')}-${part('month')}-${part('day')}`;
}

export function today(timeZone: string): string {
    return dayOf(new Date(), timeZone);
}

export function thisMonth(timeZone: string): string {
    return today(timeZone).slice(0, 7);
}

/** The time of day of an instant, for example `09:05`. */
export function timeOf(instant: string | Date, timeZone: string): string {
    return new Intl.DateTimeFormat('pt-PT', {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(instant));
}

/** How many days `to` is after `from`. Negative when it is before. */
export function daysBetween(from: string, to: string): number {
    // Days without a time are read as UTC, where every day has 24 hours.
    return (Date.parse(to) - Date.parse(from)) / 86_400_000;
}

/** The name of the weekday, for example `terça-feira`. */
export function weekdayOf(day: string): string {
    return new Intl.DateTimeFormat('pt-PT', {
        timeZone: 'UTC',
        weekday: 'long',
    }).format(new Date(day));
}

/** How many days the month of a day has after it. Zero on the last one. */
export function daysLeftInMonth(day: string): number {
    const [year, month, date] = day.split('-').map(Number);

    // Day 0 of the next month is the last one of this month.
    return new Date(Date.UTC(year, month, 0)).getUTCDate() - date;
}

/** The month of a day, for example `Janeiro de 2027`. */
export function formatMonth(day: string): string {
    const month = new Intl.DateTimeFormat('pt-PT', {
        timeZone: 'UTC',
        month: 'long',
        year: 'numeric',
    }).format(new Date(day));

    return month.charAt(0).toUpperCase() + month.slice(1);
}

/** A day without its year, for example `12 de janeiro`. */
export function formatDayAndMonth(day: string): string {
    return new Intl.DateTimeFormat('pt-PT', {
        timeZone: 'UTC',
        day: 'numeric',
        month: 'long',
    }).format(new Date(day));
}

/**
 * The weeks of a month, for example of `2027-01`, each with seven places from
 * Monday to Sunday. A place outside the month is null.
 */
export function weeksOf(month: string): (string | null)[][] {
    const [year, number] = month.split('-').map(Number);
    // In UTC every day has 24 hours, so clock changes do not matter.
    const length = new Date(Date.UTC(year, number, 0)).getUTCDate();
    // Sunday is 0 in JavaScript and the last day of the week here.
    const before =
        (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 6) % 7;

    return Array.from(
        { length: Math.ceil((before + length) / 7) },
        (_week, week) =>
            Array.from({ length: 7 }, (_place, place) => {
                const date = week * 7 + place - before + 1;

                return date < 1 || date > length
                    ? null
                    : `${month}-${String(date).padStart(2, '0')}`;
            }),
    );
}

/** The weekdays from Monday to Sunday: one letter, and the full name. */
export function weekdays(): { letter: string; name: string }[] {
    // This week starts on a Monday.
    return Array.from({ length: 7 }, (_day, index) => {
        const name = weekdayOf(`2027-01-0${index + 4}`);

        return { letter: name.charAt(0).toUpperCase(), name };
    });
}

/** Show a day as dd/mm/aaaa, for example `05/01/2027`. */
export function formatDay(day: string): string {
    return day.split('-').reverse().join('/');
}
