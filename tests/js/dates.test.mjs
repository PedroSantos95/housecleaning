import assert from 'node:assert/strict';
import test from 'node:test';
import {
    dayOf,
    daysBetween,
    daysLeftInMonth,
    formatDay,
    formatDayAndMonth,
    formatMonth,
    thisMonth,
    timeOf,
    today,
    weekdayOf,
    weekdays,
    weeksOf,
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

await test('a day can be shown without its year', () => {
    assert.equal(formatDayAndMonth('2027-01-05'), '5 de janeiro');
});

await test('the week starts on Monday, in Portuguese', () => {
    assert.deepEqual(
        weekdays().map(({ letter }) => letter),
        ['S', 'T', 'Q', 'Q', 'S', 'S', 'D'],
    );
    assert.equal(weekdays()[0].name, 'segunda-feira');
    assert.equal(weekdays()[6].name, 'domingo');
});

// One month that starts on each weekday, with its days before and its weeks.
const months = [
    ['2027-02', 0, 4, 28], // Monday, and exactly four weeks.
    ['2027-06', 1, 5, 30],
    ['2027-09', 2, 5, 30],
    ['2027-07', 3, 5, 31],
    ['2027-01', 4, 5, 31],
    ['2027-05', 5, 6, 31],
    ['2027-08', 6, 6, 31], // Sunday.
    ['2028-02', 1, 5, 29], // A leap year.
    ['2027-03', 0, 5, 31], // The clocks change on the 28th.
    ['2027-10', 4, 5, 31], // The clocks change on the 31st.
    ['2027-12', 2, 5, 31],
];

for (const [month, before, count, length] of months) {
    await test(`the weeks of ${month} have each day once, under its weekday`, () => {
        const weeks = weeksOf(month);
        const days = weeks.flat().filter((day) => day !== null);

        assert.equal(weeks.length, count);
        assert.ok(weeks.every((week) => week.length === 7));
        assert.equal(weeks[0].indexOf(`${month}-01`), before);
        assert.equal(days.length, length);

        for (const [index, day] of days.entries()) {
            assert.equal(daysBetween(`${month}-01`, day), index);
        }

        for (const week of weeks) {
            for (const [place, day] of week.entries()) {
                if (day !== null) {
                    assert.equal(weekdayOf(day), weekdays()[place].name);
                }
            }
        }
    });
}

await test('the weeks do not follow the timezone of the device', () => {
    const before = process.env.TZ;

    for (const zone of ['Pacific/Auckland', 'America/Los_Angeles']) {
        process.env.TZ = zone;
        assert.equal(weeksOf('2027-03')[0][0], '2027-03-01');
        assert.equal(weeksOf('2027-10')[4][6], '2027-10-31');
        assert.equal(formatDayAndMonth('2027-03-28'), '28 de março');
    }

    if (before === undefined) {
        delete process.env.TZ;
    } else {
        process.env.TZ = before;
    }
});
