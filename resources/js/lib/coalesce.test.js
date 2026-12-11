import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import { coalesce, concerns } from './coalesce.js';

test('a burst becomes one call with everyone it was about', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const calls = [];
    const c = coalesce((e) => calls.push(e), 1000);

    c.push({ user_id: 'ann' });
    c.push({ user_id: 'bob' });
    c.push({ user_id: 'ann' });
    mock.timers.tick(1000);

    assert.equal(calls.length, 1);
    assert.deepEqual(calls[0].userIds, ['ann', 'bob']);
    mock.timers.reset();
});

test('a steady stream still fires every interval (no starvation, unlike a debounce)', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    let calls = 0;
    const c = coalesce(() => calls++, 1000);

    for (let i = 0; i < 10; i++) {
        c.push({ user_id: 'ann' });
        mock.timers.tick(500); // a scan every half second, for five seconds
    }

    assert.equal(calls, 5);
    mock.timers.reset();
});

test('a change to the registered runners in a burst is kept even if later events are scans', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const calls = [];
    const c = coalesce((e) => calls.push(e), 1000);

    c.push({ competitors: true });
    c.push({ user_id: 'ann' });
    mock.timers.tick(1000);
    c.push({ user_id: 'bob' });
    mock.timers.tick(1000);

    assert.equal(calls[0].competitors, true);
    assert.ok(!calls[1].competitors);
    mock.timers.reset();
});

test('a status change in a burst is kept even if later events have none', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const calls = [];
    const c = coalesce((e) => calls.push(e), 1000);

    c.push({ status: 'finished' });
    c.push({ user_id: 'ann' });
    mock.timers.tick(1000);

    assert.equal(calls[0].status, 'finished');
    mock.timers.reset();
});

test('cancel drops what is pending', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    let calls = 0;
    const c = coalesce(() => calls++, 1000);

    c.push({});
    c.cancel();
    mock.timers.tick(2000);

    assert.equal(calls, 0);
    mock.timers.reset();
});

test('concerns: only bursts about this user, or not about any one runner', () => {
    assert.equal(concerns({ userIds: ['bob'] }, 'ann'), false);
    assert.equal(concerns({ userIds: ['bob', 'ann'] }, 'ann'), true);
    assert.equal(concerns({ userIds: [], reason: 'poll' }, 'ann'), true);
    assert.equal(concerns({ userIds: ['bob'], status: 'finished' }, 'ann'), true);
    assert.equal(concerns(undefined, 'ann'), true);
});
