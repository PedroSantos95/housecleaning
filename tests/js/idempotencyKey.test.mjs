import assert from 'node:assert/strict';
import test from 'node:test';
import { newIdempotencyKey } from '../../resources/js/lib/idempotencyKey.ts';

await test('each key is new and has the length the server accepts', () => {
    const key = newIdempotencyKey();

    assert.match(key, /^[0-9a-f]{32}$/);
    assert.notEqual(newIdempotencyKey(), key);
});
