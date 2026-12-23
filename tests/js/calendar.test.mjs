import assert from 'node:assert/strict';
import test from 'node:test';
import {
    describeLedDay,
    leadersIn,
    marksOf,
} from '../../resources/js/lib/calendar.ts';

const member = (id, name, emoji = null) => ({ id, name, emoji, color: 'blue' });

await test('a mark is the emoji or the initial', () => {
    assert.deepEqual(
        [...marksOf([member(1, 'ana'), member(2, 'Rui', '🦊')])],
        [
            [1, 'A'],
            [2, '🦊'],
        ],
    );
});

await test('no two members share a mark', () => {
    const marks = marksOf([
        member(1, 'Ana'),
        member(2, 'André'),
        member(3, 'Anabela'),
        member(4, 'Ana'),
        member(5, 'Ana'),
        member(6, 'Rui', '🦊'),
        member(7, 'Bia', '🦊'),
    ]);

    assert.deepEqual(
        [...marks.values()],
        ['A', 'An', 'Ana', 'A2', 'A3', '🦊', 'B'],
    );
});

await test('marks do not depend on the order of the members', () => {
    const members = [member(1, 'Ana'), member(2, 'André')];

    assert.deepEqual(
        Object.fromEntries(marksOf(members.toReversed())),
        Object.fromEntries(marksOf(members)),
    );
});

await test('the legend has only who led a day, in the given order', () => {
    const members = [member(1, 'Ana'), member(2, 'Rui'), member(3, 'Bia')];
    const days = [
        { day: '2027-01-05', leaders: [3, 1] },
        { day: '2027-01-06', leaders: [3] },
    ];

    assert.deepEqual(
        leadersIn(members, days).map(({ name }) => name),
        ['Ana', 'Bia'],
    );
    assert.deepEqual(leadersIn(members, []), []);
});

await test('a day says who led it in words', () => {
    assert.equal(
        describeLedDay('2027-01-05', ['Ana', 'Rui']),
        '5 de janeiro: Ana e Rui',
    );
    assert.equal(describeLedDay('2027-01-05', []), '5 de janeiro: sem tarefas');
});
