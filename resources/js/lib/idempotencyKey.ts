/**
 * A random key that names one action, so that the server can tell a repeated
 * request from a new one. `crypto.randomUUID()` is missing on a page opened
 * over plain HTTP, such as a phone on the home network.
 */
export function newIdempotencyKey(): string {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}
