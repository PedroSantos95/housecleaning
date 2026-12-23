import assert from 'node:assert/strict';
import test from 'node:test';
import {
    describeDaysLeft,
    formatStreak,
    formatTaskCount,
    formatTimes,
    hasPoints,
    summarize,
} from '../../resources/js/lib/standings.ts';

await test('the summary has the first three and the viewer', () => {
    const standings = [4, 2, 7, 1, 9].map((id) => ({ id }));
    const ids = (ownId) =>
        summarize(standings, ownId).map((standing) => standing.id);

    assert.deepEqual(ids(2), [4, 2, 7]);
    assert.deepEqual(ids(9), [4, 2, 7, 9]);
    assert.deepEqual(ids(undefined), [4, 2, 7]);
    assert.deepEqual(summarize([], 1), []);
});

await test('a month has points once somebody leads', () => {
    assert.equal(hasPoints([]), false);
    assert.equal(hasPoints([{ isLeader: false }]), false);
    assert.equal(hasPoints([{ isLeader: true }, { isLeader: false }]), true);
});

await test('counts are singular only for one', () => {
    assert.equal(formatTaskCount(0), '0 tarefas feitas');
    assert.equal(formatTaskCount(1), '1 tarefa feita');
    assert.equal(formatStreak(1), '1 dia');
    assert.equal(formatStreak(7), '7 dias');
    assert.equal(formatTimes(1), '1 vez');
    assert.equal(formatTimes(3), '3 vezes');
});

await test('the month says how many days it has after today', () => {
    assert.equal(describeDaysLeft('2027-01-05'), 'faltam 26 dias');
    assert.equal(describeDaysLeft('2027-01-30'), 'falta 1 dia');
    assert.equal(describeDaysLeft('2027-01-31'), 'último dia do mês');
});
