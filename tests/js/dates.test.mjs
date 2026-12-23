import assert from 'node:assert/strict';
import test from 'node:test';
import {
    dayOf,
    daysLeftInMonth,
    formatDay,
    formatMonth,
    thisMonth,
    timeOf,
    today,
} from '../../resources/js/lib/dates.ts';

// Same cases as `tests/Unit/HouseholdTimeTest.php`.
await test('today and this month follow the household timezone', (context) => {
    const cases = [
        ['2027-01-05T09:30:00Z', 'Europe/Lisbon', '2027-01-05'],
        ['2027-07-31T22:59:59Z', 'Europe/Lisbon', '2027-07-31'],
        ['2027-07-31T23:00:00Z', 'Europe/Lisbon', '2027-08-01'],
        ['2027-12-31T23:59:59Z', 'Europe/Lisbon', '2027-12-31'],
        ['2027-08-01T00:30:00Z', 'Atlantic/Azores', '2027-08-01'],
        ['2027-07-31T23:30:00Z', 'Atlantic/Azores', '2027-07-31'],
    ];

    for (const [now, timeZone, day] of cases) {
        context.mock.timers.enable({ apis: ['Date'], now: new Date(now) });

        assert.equal(today(timeZone), day);
        assert.equal(thisMonth(timeZone), day.slice(0, 7));
        assert.equal(dayOf(now, timeZone), day);

        context.mock.timers.reset();
    }
});

await test('days are shown as dd/mm/aaaa', () => {
    assert.equal(formatDay('2027-01-05'), '05/01/2027');
});

await test('a month has its name and the days it has left', () => {
    assert.equal(formatMonth('2027-01-31'), 'Janeiro de 2027');
    assert.equal(daysLeftInMonth('2027-01-01'), 30);
    assert.equal(daysLeftInMonth('2027-01-31'), 0);
    assert.equal(daysLeftInMonth('2027-02-27'), 1);
    assert.equal(daysLeftInMonth('2028-02-28'), 1);
    assert.equal(daysLeftInMonth('2027-12-30'), 1);
});

await test('the time of day follows the household timezone', () => {
    assert.equal(timeOf('2027-01-05T09:05:00Z', 'Europe/Lisbon'), '09:05');
    assert.equal(timeOf('2027-07-31T23:30:00Z', 'Europe/Lisbon'), '00:30');
});
