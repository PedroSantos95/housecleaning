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

/** Show a day as dd/mm/aaaa, for example `05/01/2027`. */
export function formatDay(day: string): string {
    return day.split('-').reverse().join('/');
}
