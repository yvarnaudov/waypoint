/** Why a position could not be had. The `reason` is a stable code; wording lives in geoMessages.js. */
export class LocationError extends Error {
    constructor(reason) {
        super(reason);
        this.reason = reason; // 'denied' | 'unavailable' | 'timeout' | 'unsupported'
    }
}

const REASONS = { 1: 'denied', 2: 'unavailable', 3: 'timeout' };

/**
 * The phone's current position, as the server expects it. High accuracy (real GPS) is requested because a geofence
 * check is only as good as the fix; a recent cached fix (a few seconds old) is fine and makes scanning faster.
 *
 * @returns {Promise<{lat: number, lon: number, accuracy: number}>}
 */
export function currentPosition({ geolocation = globalThis.navigator?.geolocation, timeout = 12000, maximumAge = 5000 } = {}) {
    return new Promise((resolve, reject) => {
        if (!geolocation) return reject(new LocationError('unsupported'));

        geolocation.getCurrentPosition(
            ({ coords }) => resolve({
                lat: Math.round(coords.latitude * 1e6) / 1e6,
                lon: Math.round(coords.longitude * 1e6) / 1e6,
                accuracy: Math.round(coords.accuracy ?? 0),
            }),
            (error) => reject(new LocationError(REASONS[error?.code] ?? 'unavailable')),
            { enableHighAccuracy: true, timeout, maximumAge },
        );
    });
}
