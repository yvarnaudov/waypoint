const CHECKPOINT = /\/scan\/([A-Za-z0-9]{40})(?:[/?#]|$)/;
const LOGIN = /\/qr-login\/([A-Za-z0-9]{48})(?:[/?#]|$)/;
const BARE_CHECKPOINT = /^[A-Za-z0-9]{40}$/;

/**
 * Classify what a scanned QR code contains.
 *
 * @returns {{type: 'checkpoint'|'login', token: string} | null} null when it is not one of ours
 */
export function parseQr(raw) {
    if (typeof raw !== 'string') return null;

    const value = raw.trim();

    const checkpoint = value.match(CHECKPOINT);
    if (checkpoint) return { type: 'checkpoint', token: checkpoint[1] };

    const login = value.match(LOGIN);
    if (login) return { type: 'login', token: login[1] };

    if (BARE_CHECKPOINT.test(value)) return { type: 'checkpoint', token: value };

    return null;
}
