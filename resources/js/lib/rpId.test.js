import assert from 'node:assert/strict';
import { test } from 'node:test';
import { rpIdMatches } from './rpId.js';

test('the site address itself matches', () => {
    assert.equal(rpIdMatches('waypoint.example.com', 'waypoint.example.com'), true);
});

test('a subdomain of the passkey address matches', () => {
    assert.equal(rpIdMatches('app.waypoint.example.com', 'waypoint.example.com'), true);
});

test('another address does not match', () => {
    assert.equal(rpIdMatches('localhost', 'waypoint.local'), false);
    assert.equal(rpIdMatches('192.168.1.5', 'waypoint.example.com'), false);
});

test('a lookalike that merely ends with the same letters does not match', () => {
    assert.equal(rpIdMatches('evilwaypoint.example.com', 'waypoint.example.com'), false);
});
