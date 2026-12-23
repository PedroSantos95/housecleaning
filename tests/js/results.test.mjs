import assert from 'node:assert/strict';
import test from 'node:test';
import {
    describePrize,
    describeTopScore,
    describeWinners,
} from '../../resources/js/lib/results.ts';

const ana = { name: 'Ana', points: 17, isLeader: true };
const rui = { name: 'Rui', points: 17, isLeader: true };
const bia = { name: 'Bia', points: 17, isLeader: true };
const pedro = { name: 'Pedro', points: 3, isLeader: false };

await test('a result names every winner', () => {
    const describe = (standings) =>
        describeWinners({ month: '2027-01', standings });

    assert.equal(describe([ana, pedro]), 'Ana ganhou janeiro de 2027');
    assert.equal(
        describe([ana, rui, pedro]),
        'Ana e Rui ganharam janeiro de 2027',
    );
    assert.equal(
        describe([ana, bia, rui]),
        'Ana, Bia e Rui ganharam janeiro de 2027',
    );
});

await test('a month without points has no winner', () => {
    const standings = [{ ...pedro, points: 0 }];

    assert.equal(
        describeWinners({ month: '2027-02', standings }),
        'Ninguém fez pontos em fevereiro de 2027',
    );
    assert.equal(describeTopScore(standings), '');
});

await test('a result has the top score and the prize', () => {
    assert.equal(describeTopScore([ana, pedro]), '17 pontos');
    assert.equal(describeTopScore([ana, rui, pedro]), '17 pontos cada');
    assert.equal(describePrize('Chocolates'), 'Prémio: Chocolates');
    assert.equal(describePrize(null), 'Não houve prémio');
});
