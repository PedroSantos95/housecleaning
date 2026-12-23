import assert from 'node:assert/strict';
import test from 'node:test';
import {
    describeActivity,
    describeAgo,
    describeDue,
    describeDueDistance,
    describeLastDone,
    describeOutcome,
    describePastDay,
    describeRecord,
    formatPoints,
    groupByDay,
    groupByFrequency,
} from '../../resources/js/lib/tasks.ts';

await test('points are singular only for one', () => {
    assert.equal(formatPoints(1), '1 ponto');
    assert.equal(formatPoints(15), '15 pontos');
});

await test('a bonus is shown apart from the points', () => {
    assert.equal(formatPoints(8, 3), '8 + 3 pontos');
    assert.equal(formatPoints(1, 1), '1 + 1 pontos');
    assert.equal(formatPoints(8, 0), '8 pontos');
});

await test('tasks are grouped from most to least often, without empty groups', () => {
    const groups = groupByFrequency([
        { name: 'Carro', interval_days: 90 },
        { name: 'Cama', interval_days: 1 },
        { name: 'Loiça', interval_days: 1 },
    ]);

    assert.deepEqual(
        groups.map((group) => [
            group.label,
            group.tasks.map((task) => task.name),
        ]),
        [
            ['task.daily', ['Cama', 'Loiça']],
            ['task.quarterly', ['Carro']],
        ],
    );
});

await test('a task says when it was last done and by whom', () => {
    const describe = (last_done_on, last_done_by) =>
        describeLastDone({ last_done_on, last_done_by }, '2027-01-05');

    assert.equal(describe(null, null), 'Ainda não foi feita');
    assert.equal(describe('2027-01-05', 'Ana'), 'Feita hoje por Ana');
    assert.equal(describe('2026-12-31', 'Rui'), 'Feita a 31/12/2026 por Rui');
});

await test('a past day has its name and its date', () => {
    const describe = (day) => describePastDay(day, '2027-01-05');

    assert.equal(describe('2027-01-05'), 'Hoje, 05/01/2027');
    assert.equal(describe('2027-01-04'), 'Ontem, 04/01/2027');
    assert.equal(describe('2027-01-03'), 'Domingo, 03/01/2027');
    assert.equal(describe('2027-01-01'), 'Sexta-feira, 01/01/2027');
});

await test('records are grouped by day in the order they come', () => {
    const records = [
        { id: 3, done_on: '2027-01-05' },
        { id: 1, done_on: '2027-01-05' },
        { id: 2, done_on: '2027-01-02' },
    ];

    assert.deepEqual(groupByDay(records), [
        { day: '2027-01-05', completions: [records[0], records[1]] },
        { day: '2027-01-02', completions: [records[2]] },
    ]);
});

await test('a record says who entered it when it was somebody else', () => {
    const own = { bonus_points: 0, member_name: 'Ana', logged_by_name: null };
    const entered = { ...own, logged_by_name: 'Pedro' };
    const late = { ...entered, bonus_points: 3 };

    assert.equal(describeRecord(own, true), 'Ana');
    assert.equal(describeRecord(own, false), '');
    assert.equal(describeRecord(entered, true), 'Ana · registado por Pedro');
    assert.equal(describeRecord(entered, false), 'registado por Pedro');
    assert.equal(
        describeRecord(late, true),
        'com 3 de bónus · Ana · registado por Pedro',
    );
});

await test('a due day is told by its distance from today', () => {
    const describe = (day, today = '2027-01-05') =>
        describeDueDistance(day, today);

    assert.equal(describe('2027-01-02'), 'há 3 dias');
    assert.equal(describe('2027-01-04'), 'ontem');
    assert.equal(describe('2027-01-05'), 'hoje');
    assert.equal(describe('2027-01-06'), 'amanhã');
    assert.equal(describe('2027-01-07'), 'em 2 dias');
    assert.equal(describe('2026-12-31'), 'há 5 dias');
    // Across the clock changes of March and October.
    assert.equal(describe('2027-03-29', '2027-03-27'), 'em 2 dias');
    assert.equal(describe('2027-10-30', '2027-11-01'), 'há 2 dias');
});

await test('a task says when it is due', () => {
    const describe = (day) => describeDue(day, '2027-01-05');

    assert.equal(describe('2027-01-05'), 'Por fazer hoje');
    assert.equal(describe('2026-12-31'), 'Por fazer desde 31/12/2026');
    assert.equal(describe('2027-01-12'), 'Próxima vez a 12/01/2027');
});

await test('a proposal says how it ended, by whom and when', () => {
    const describe = (status, decided_by_name = 'Pedro') =>
        describeOutcome({ status, decided_by_name, decided_on: '2027-01-05' });

    assert.equal(describe('accepted'), 'Aceite por Pedro · 05/01/2027');
    assert.equal(describe('declined'), 'Recusada por Pedro · 05/01/2027');
    assert.equal(
        describe('closed'),
        'Fechada, porque a tarefa foi desativada · 05/01/2027',
    );
    assert.equal(describe('open'), '');
});

await test('the time since a record is in minutes, hours or days', () => {
    assert.deepEqual([0, 1, 59, 60, 1439, 1440, 2879, 2880].map(describeAgo), [
        'agora mesmo',
        'há 1 min',
        'há 59 min',
        'há 1 h',
        'há 23 h',
        'há 1 dia',
        'há 1 dia',
        'há 2 dias',
    ]);
});

await test('the activity says whose it is, who entered it and for which day', () => {
    const record = {
        bonus_points: 0,
        member_name: 'Ana',
        logged_by_name: null,
        for_day: null,
        minutes_ago: 5,
    };

    assert.equal(describeActivity(record), 'Ana · há 5 min');
    assert.equal(
        describeActivity({
            ...record,
            bonus_points: 3,
            logged_by_name: 'Pedro',
            for_day: '2027-01-04',
        }),
        'com 3 de bónus · Ana · registado por Pedro · feita a 04/01/2027 · há 5 min',
    );
});
