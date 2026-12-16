/** A refusal the server explained, as opposed to an unconfirmed request. */
export class ResponseError extends Error {}

export async function sendJson<T>(
    url: string,
    method: 'PUT' | 'POST' | 'PATCH',
    body: object,
): Promise<T> {
    const cookie = window.document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));
    const token = decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
    });
    if (response.status >= 500) {
        throw new Error('The server could not confirm the request.');
    }

    const result = await response.json();
    if (!response.ok) {
        throw new ResponseError(
            result.message ?? 'The request could not be completed.',
        );
    }

    return result;
}
