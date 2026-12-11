/**
 * A passkey belongs to one site address (its "relying party id"). The browser only lets a page use it from that address
 * or one of its subdomains, so anywhere else creating or using a passkey fails with a bare SecurityError.
 */
export const rpIdMatches = (hostname, rpId) => hostname === rpId || hostname.endsWith(`.${rpId}`);
