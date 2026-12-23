import assert from 'node:assert/strict';
import test from 'node:test';
import {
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
