function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * JSON request to the Laravel backend. Rejects with an Error whose `message` is the server's
 * (translated) message and whose `data.code` is the stable failure code, e.g. `device_mismatch`.
 */
export async function api(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const data = response.status === 204 ? null : await response.json().catch(() => null);

    if (!response.ok) {
        throw Object.assign(new Error(data?.message ?? response.statusText), { status: response.status, data });
    }

    return data;
}

export const getJson = (url) => api('GET', url);
export const postJson = (url, body = {}) => api('POST', url, body);
