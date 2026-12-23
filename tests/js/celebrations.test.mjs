import assert from 'node:assert/strict';
import test from 'node:test';
import { celebrate, playing } from '../../resources/js/lib/celebrations.ts';

const task = { color: 'blue', highlight: '+8', title: null, isBig: false };
const lead = { color: 'pink', highlight: '+3', title: 'Ana', isBig: true };
const shown = () => playing.value.map(({ highlight }) => highlight);

await test('a celebration ends by itself, and one for a task before 1.5 seconds', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });

    celebrate(task);
    assert.deepEqual(shown(), ['+8']);
    context.mock.timers.tick(1499);
    assert.deepEqual(shown(), []);
});

await test('big ones play one after the other and a small one does not wait', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const badge = { ...lead, highlight: '🔥' };

    celebrate(lead);
    celebrate(badge);
    celebrate({ ...badge, highlight: '🏆' });
    celebrate(task);
    assert.deepEqual(shown(), ['+3', '+8']);

    context.mock.timers.tick(2500);
    assert.deepEqual(shown(), ['🔥']);
    context.mock.timers.tick(2500);
    assert.deepEqual(shown(), ['🏆']);
    context.mock.timers.tick(2500);
    assert.deepEqual(shown(), []);
});

await test('a quick second one plays beside the first', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });

    celebrate(lead);
    context.mock.timers.tick(300);
    celebrate(task);
    celebrate(task);
    assert.deepEqual(shown(), ['+3', '+8', '+8']);
    assert.equal(new Set(playing.value.map(({ id }) => id)).size, 3);

    context.mock.timers.tick(1499);
    assert.deepEqual(shown(), ['+3']);
    context.mock.timers.tick(1500);
    assert.deepEqual(shown(), []);
});
