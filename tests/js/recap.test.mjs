import assert from 'node:assert/strict';
import test from 'node:test';
import {
    compareWithPrevious,
    describeBestDay,
    describeHighlights,
    describeOwnMonth,
} from '../../resources/js/lib/recap.ts';

await test('the viewer reads their own numbers', () => {
    assert.equal(
        describeOwnMonth({ points: 17, taskCount: 1, position: 2 }),
        'Ganhou 17 pontos com 1 tarefa feita e ficou em 2.º lugar.',
    );
    assert.equal(
        describeOwnMonth({ points: 0, taskCount: 0, position: 3 }),
        'Não fez nenhuma tarefa neste mês.',
    );
    assert.equal(
        describeOwnMonth(undefined),
        'Ainda não fazia parte da casa neste mês.',
    );
    assert.equal(
        describeBestDay({ bestDay: { day: '2027-01-05', points: 11 } }),
        'Melhor dia: 5 de janeiro, 11 pontos',
    );
    assert.equal(describeBestDay({ bestDay: null }), '');
});

await test('the viewer is compared with their month before', () => {
    const previous = { month: '2026-12', points: 12, taskCount: 4 };

    assert.equal(
        compareWithPrevious({ points: 17 }, previous),
        'Mais 5 pontos do que em dezembro de 2026 (12 pontos, 4 tarefas feitas).',
    );
    assert.equal(
        compareWithPrevious({ points: 11 }, previous),
        'Menos 1 ponto do que em dezembro de 2026 (12 pontos, 4 tarefas feitas).',
    );
    assert.equal(
        compareWithPrevious({ points: 12 }, previous),
        'Os mesmos pontos que em dezembro de 2026 (12 pontos, 4 tarefas feitas).',
    );
    assert.equal(compareWithPrevious({ points: 12 }, null), '');
    assert.equal(compareWithPrevious(undefined, previous), '');
});

await test('the highlights name every tie, up to three', () => {
    const task = (id, name, emoji = null) => ({ id, name, emoji });
    const highlights = describeHighlights(
        {
            mostDone: {
                count: 1,
                tasks: ['Aspirar', 'Banho', 'Cama', 'Lixo', 'Loiça'].map(
                    (name, id) => task(id, name),
                ),
            },
            bestDay: { points: 11, days: [{ memberId: 1, day: '2027-01-05' }] },
            mostValuable: {
                points: 8,
                tasks: [{ ...task(2, 'Banho', '🛁'), memberIds: [1, 2] }],
            },
            busiestDay: { count: 3, points: 14, days: ['2027-01-05'] },
        },
        [
            { id: 1, name: 'Ana' },
            { id: 2, name: 'Rui' },
        ],
    );

    assert.deepEqual(
        highlights.map(({ items, detail }) => [items, detail]),
        [
            [['Aspirar', 'Banho', 'Cama', 'e mais 2'], '1 vez'],
            [['Ana, a 5 de janeiro'], '11 pontos'],
            [['🛁 Banho (Ana e Rui)'], '8 pontos'],
            [['5 de janeiro'], '3 tarefas feitas · 14 pontos'],
        ],
    );
});
