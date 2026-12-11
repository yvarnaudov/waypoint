import assert from 'node:assert/strict';
import { test } from 'node:test';
import { clock, fromLocalInput, toLocalInput } from './time.js';

test('clock formats seconds as m:ss or h:mm:ss and clamps negatives', () => {
    assert.equal(clock(0), '0:00');
    assert.equal(clock(125), '2:05');
    assert.equal(clock(3725), '1:02:05');
    assert.equal(clock(-5), '0:00');
    assert.equal(clock(59.9), '0:59');
});

test('datetime-local values round-trip through ISO in any timezone', () => {
    const local = new Date(2026, 11, 1, 10, 5); // 1 Dec 2026 10:05 in whatever timezone the test runs in

    assert.equal(toLocalInput(local.toISOString()), '2026-12-01T10:05');
    assert.equal(fromLocalInput('2026-12-01T10:05'), local.toISOString());
});

test('empty and invalid values are handled', () => {
    assert.equal(toLocalInput(null), '');
    assert.equal(fromLocalInput(''), null);
    assert.equal(fromLocalInput('garbage'), null);
});
