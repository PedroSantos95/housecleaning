import assert from 'node:assert/strict';
import test from 'node:test';
import {
    describeDue,
    describeLastDone,
    formatPoints,
    groupByFrequency,
} from '../../resources/js/lib/tasks.ts';

await test('points are singular only for one', () => {
    assert.equal(formatPoints(1), '1 ponto');
    assert.equal(formatPoints(15), '15 pontos');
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

await test('a task says when it is due', () => {
    const describe = (day) => describeDue(day, '2027-01-05');

    assert.equal(describe('2027-01-05'), 'Por fazer hoje');
    assert.equal(describe('2026-12-31'), 'Por fazer desde 31/12/2026');
    assert.equal(describe('2027-01-12'), 'Próxima vez a 12/01/2027');
});
