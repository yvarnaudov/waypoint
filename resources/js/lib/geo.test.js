import assert from 'node:assert/strict';
import { test } from 'node:test';
import { currentPosition, LocationError } from './geo.js';

const fake = (outcome) => ({
    getCurrentPosition: (ok, fail, options) => {
        fake.lastOptions = options;
        outcome.error ? fail(outcome.error) : ok({ coords: outcome.coords });
    },
});

test('returns lat, lon and accuracy, rounded to what is useful', async () => {
    const position = await currentPosition({ geolocation: fake({ coords: { latitude: 42.69770123456, longitude: 23.32190987654, accuracy: 12.7 } }) });

    assert.deepEqual(position, { lat: 42.697701, lon: 23.32191, accuracy: 13 });
});

test('asks for a real GPS fix, with a timeout and a short-lived cache', async () => {
    await currentPosition({ geolocation: fake({ coords: { latitude: 1, longitude: 2, accuracy: 5 } }), timeout: 9000 });

    assert.deepEqual(fake.lastOptions, { enableHighAccuracy: true, timeout: 9000, maximumAge: 5000 });
});

test('treats a missing accuracy as 0 instead of NaN', async () => {
    const position = await currentPosition({ geolocation: fake({ coords: { latitude: 1, longitude: 2 } }) });

    assert.equal(position.accuracy, 0);
});

test('maps the browser error codes to stable reasons', async () => {
    for (const [code, reason] of [[1, 'denied'], [2, 'unavailable'], [3, 'timeout'], [99, 'unavailable']]) {
        await assert.rejects(
            currentPosition({ geolocation: fake({ error: { code } }) }),
            (e) => e instanceof LocationError && e.reason === reason,
            `code ${code}`,
        );
    }
});

test('a browser without geolocation says so', async () => {
    await assert.rejects(currentPosition({ geolocation: undefined }), (e) => e instanceof LocationError && e.reason === 'unsupported');
});
