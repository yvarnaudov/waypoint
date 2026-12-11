import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createQueue, flushQueue, isRetryable, newId } from './offlineQueue.js';

const memory = () => {
    const data = new Map();

    return { getItem: (k) => data.get(k) ?? null, setItem: (k, v) => data.set(k, v), data };
};
const T = (minute) => `2026-11-04T10:${String(minute).padStart(2, '0')}:00.000Z`;
const failure = (status, message = 'boom', code = null) => Object.assign(new Error(message), { status, data: { code } });

test('ids are v4 UUIDs and unique', () => {
    const a = newId();
    assert.match(a, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    assert.notEqual(a, newId());
});

test('ids still work without crypto.randomUUID (plain-HTTP phones)', () => {
    const original = globalThis.crypto.randomUUID;
    Object.defineProperty(globalThis.crypto, 'randomUUID', { value: undefined, configurable: true });
    try {
        assert.match(newId(), /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    } finally {
        Object.defineProperty(globalThis.crypto, 'randomUUID', { value: original, configurable: true });
    }
});

test('the queue is per user and oldest first', () => {
    const q = createQueue(memory());
    q.add({ userId: 'ann', token: 'b', scannedAt: T(5) });
    q.add({ userId: 'bob', token: 'x', scannedAt: T(1) });
    q.add({ userId: 'ann', token: 'a', scannedAt: T(2) });

    assert.deepEqual(q.list('ann').map((e) => e.token), ['a', 'b']);
    assert.deepEqual(q.list('bob').map((e) => e.token), ['x']);
    assert.deepEqual(q.list('nobody'), []);
});

test('the same checkpoint is not queued twice, so a double scan cannot cause a refusal later', () => {
    const q = createQueue(memory());

    assert.ok(q.add({ userId: 'ann', token: 'a', scannedAt: T(1) }));
    assert.equal(q.add({ userId: 'ann', token: 'a', scannedAt: T(2) }), null);
    assert.ok(q.add({ userId: 'bob', token: 'a', scannedAt: T(2) })); // another user may scan the same checkpoint
    assert.equal(q.list('ann').length, 1);
});

test('corrupt or unavailable storage behaves like an empty queue', () => {
    const corrupt = createQueue({ getItem: () => '{not json', setItem: () => {} });
    assert.deepEqual(corrupt.list('ann'), []);

    const broken = createQueue({ getItem: () => { throw new Error('blocked'); }, setItem: () => { throw new Error('full'); } });
    assert.deepEqual(broken.list('ann'), []);
    assert.doesNotThrow(() => broken.add({ userId: 'ann', token: 'a', scannedAt: T(1) }));
});

test('retryable errors are connection problems and temporary states, not refusals', () => {
    for (const e of [new TypeError('fetch failed'), failure(0), failure(500), failure(503), failure(419), failure(429), failure(401)]) {
        assert.equal(isRetryable(e), true, String(e.status));
    }
    for (const status of [400, 403, 404, 422]) assert.equal(isRetryable(failure(status)), false, String(status));
});

test('flush uploads oldest first and empties the queue', async () => {
    const q = createQueue(memory());
    q.add({ userId: 'ann', token: 'second', scannedAt: T(9) });
    q.add({ userId: 'ann', token: 'first', scannedAt: T(3) });
    const sent = [];

    const result = await flushQueue(q, 'ann', async (e) => { sent.push(e.token); return { ok: true }; });

    assert.deepEqual(sent, ['first', 'second']);
    assert.equal(result.done.length, 2);
    assert.equal(result.stopped, false);
    assert.deepEqual(q.list('ann'), []);
});

test('flush stops at a connection error and keeps the unconfirmed scans in order', async () => {
    const q = createQueue(memory());
    for (const [i, t] of ['a', 'b', 'c'].entries()) q.add({ userId: 'ann', token: t, scannedAt: T(i) });

    const result = await flushQueue(q, 'ann', async (e) => {
        if (e.token === 'b') throw new TypeError('fetch failed');
        return {};
    });

    assert.equal(result.stopped, true);
    assert.deepEqual(result.done.map((d) => d.entry.token), ['a']);
    assert.deepEqual(q.list('ann').map((e) => e.token), ['b', 'c']);
});

test('a scan the server refuses is dropped and reported, and the rest still upload', async () => {
    const q = createQueue(memory());
    q.add({ userId: 'ann', token: 'a', scannedAt: T(1) });
    q.add({ userId: 'ann', token: 'b', scannedAt: T(2) });
    q.add({ userId: 'ann', token: 'c', scannedAt: T(3) });

    const result = await flushQueue(q, 'ann', async (e) => {
        if (e.token === 'b') throw failure(422, 'Run is finished', 'run_finished');
        return {};
    });

    assert.equal(result.stopped, false);
    assert.deepEqual(result.done.map((d) => d.entry.token), ['a', 'c']);
    assert.deepEqual(result.failed.map((f) => [f.entry.token, f.code, f.message]), [['b', 'run_finished', 'Run is finished']]);
    assert.deepEqual(q.list('ann'), []);
});

test("flush never touches another user's scans", async () => {
    const q = createQueue(memory());
    q.add({ userId: 'ann', token: 'a', scannedAt: T(1) });
    q.add({ userId: 'bob', token: 'b', scannedAt: T(1) });

    await flushQueue(q, 'ann', async () => ({}));

    assert.deepEqual(q.list('bob').map((e) => e.token), ['b']);
});

test('a waiting scan keeps the position it was made at, and only when there is one', () => {
    const q = createQueue(memory());
    const where = { lat: 42.7, lon: 23.3, accuracy: 9 };

    q.add({ userId: 'ann', token: 'a', scannedAt: T(1), position: where });
    q.add({ userId: 'ann', token: 'b', scannedAt: T(2) });

    const [a, b] = q.list('ann');
    assert.deepEqual(a.position, where);
    assert.equal('position' in b, false);
});

test('a scan refused because of the phone stays in the queue, in order, and is reported as blocked', async () => {
    const q = createQueue(memory());
    for (const [i, t] of ['a', 'b', 'c'].entries()) q.add({ userId: 'ann', token: t, scannedAt: T(i) });

    const result = await flushQueue(q, 'ann', async (e) => {
        if (e.token === 'b') throw failure(422, 'The device used is not the same', 'device_mismatch');
        return {};
    });

    assert.equal(result.stopped, true);
    assert.equal(result.blocked, 'device_mismatch');
    assert.deepEqual(result.failed, []);
    assert.deepEqual(result.done.map((d) => d.entry.token), ['a']);
    assert.deepEqual(q.list('ann').map((e) => e.token), ['b', 'c']);
});

test('once the organizer has reset the phone the waiting scans upload with their original times', async () => {
    const q = createQueue(memory());
    q.add({ userId: 'ann', token: 'a', scannedAt: T(1) });
    q.add({ userId: 'ann', token: 'b', scannedAt: T(2) });
    let reset = false;
    const send = async (e) => {
        if (!reset) throw failure(422, 'The device used is not the same', 'device_mismatch');
        return { at: e.scannedAt };
    };

    assert.equal((await flushQueue(q, 'ann', send)).blocked, 'device_mismatch');
    reset = true;
    const result = await flushQueue(q, 'ann', send);

    assert.equal(result.blocked, null);
    assert.deepEqual(result.done.map((d) => d.result.at), [T(1), T(2)]);
    assert.deepEqual(q.list('ann'), []);
});
