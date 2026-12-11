import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseQr } from './qr.js';

const cp = 'a'.repeat(40);
const login = 'B'.repeat(48);

test('recognises a checkpoint URL, with or without locale and query', () => {
    assert.deepEqual(parseQr(`https://app.test/bg/scan/${cp}`), { type: 'checkpoint', token: cp });
    assert.deepEqual(parseQr(`https://app.test/en/scan/${cp}?x=1`), { type: 'checkpoint', token: cp });
    assert.deepEqual(parseQr(`  /en/scan/${cp}  `), { type: 'checkpoint', token: cp });
});

test('accepts a bare 40 character checkpoint token', () => {
    assert.deepEqual(parseQr(cp), { type: 'checkpoint', token: cp });
});

test('recognises a login URL', () => {
    assert.deepEqual(parseQr(`https://app.test/bg/qr-login/${login}`), { type: 'login', token: login });
});

test('rejects anything else', () => {
    assert.equal(parseQr('https://example.com'), null);
    assert.equal(parseQr(`https://app.test/bg/scan/${'a'.repeat(39)}`), null);
    assert.equal(parseQr(`https://app.test/bg/scan/${'a'.repeat(41)}`), null);
    assert.equal(parseQr(''), null);
    assert.equal(parseQr(null), null);
    assert.equal(parseQr({}), null);
});
