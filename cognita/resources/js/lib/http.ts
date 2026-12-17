/**
 * Shared helpers for requests made by the call page.
 *
 * These helpers add the CSRF header and JSON content type, return typed
 * response data, and convert failed responses to ApiError values with
 * user-facing messages.
 */

/**
 * An error returned for a failed HTTP request.
 *
 * @property status - The HTTP status code, or 0 when no response was received.
 */
export class ApiError extends Error {
    /**
     * Creates an ApiError.
     *
     * @param message - The error message.
     * @param status - The HTTP status code, or 0 when no response was received.
     */
    constructor(
        message: string,
        readonly status: number,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

/**
 * Returns the CSRF token from the page metadata.
 *
 * @returns The CSRF token, or an empty string when no token is present.
 */
export function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/**
 * Request options for JSON requests.
 *
 * @property json - Value to send as a JSON request body.
 * @property body - Request body to send when json is not set.
 */
type JsonRequest = Omit<RequestInit, 'body'> & { json?: unknown; body?: BodyInit };

/**
 * Sends a request and returns data from the `{ data: ... }` response envelope.
 *
 * @param url - The request URL.
 * @param init - Request options. Set json to send a JSON body.
 * @returns The value of the response data property.
 * @throws {ApiError} When the response is not successful.
 */
export async function requestData<T>(url: string, init: JsonRequest = {}): Promise<T> {
    const response = await send(url, init);

    if (!response.ok) {
        throw new ApiError(await describeError(response), response.status);
    }

    const payload = (await response.json()) as { data: T };

    return payload.data;
}

/**
 * Sends a request and ignores failures.
 *
 * @param url - The request URL.
 * @param init - Request options. Set json to send a JSON body.
 * @returns A promise that resolves when the request finishes or fails.
 */
export async function sendQuietly(url: string, init: JsonRequest = {}): Promise<void> {
    try {
        await send(url, init);
    } catch {
        /* A later heartbeat sends the request again. */
    }
}

/**
 * Sends FormData in a POST request and returns the response data.
 *
 * The content type is left unset because FormData sets it, including the
 * multipart boundary.
 *
 * @param url - The request URL.
 * @param form - The form data to send.
 * @returns The value of the response data property.
 */
export function postForm<T>(url: string, form: FormData): Promise<T> {
    return requestData<T>(url, { method: 'POST', body: form });
}

/**
 * Sends a value as JSON in a POST request and returns the response data.
 *
 * @param url - The request URL.
 * @param json - The value to send as JSON.
 * @returns The value of the response data property.
 */
export function postJson<T>(url: string, json: unknown = {}): Promise<T> {
    return requestData<T>(url, { method: 'POST', json });
}

/**
 * Sends JSON in a POST request and reads a server-sent event stream.
 *
 * Each event contains one JSON value. Events are passed to onEvent as they
 * arrive, so the caller can render a partial answer.
 *
 * @param url - The request URL.
 * @param json - The value to send as JSON.
 * @param onEvent - Called with each decoded event value.
 * @returns A promise that resolves when the stream ends.
 * @throws {ApiError} When the response is not successful or is not an event stream.
 */
export async function streamJson<T>(
    url: string,
    json: unknown,
    onEvent: (event: T) => void,
): Promise<void> {
    const response = await send(url, {
        method: 'POST',
        json,
        headers: { Accept: 'text/event-stream' },
    });

    if (!response.ok) {
        throw new ApiError(await describeError(response), response.status);
    }

    if (response.body === null || !response.headers.get('content-type')?.includes('text/event-stream')) {
        throw new ApiError(`The tutor stream could not be opened.${errorCodeSuffix(response.status)}`, response.status);
    }

    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    function emit(frame: string): void {
        const data = frame
            .split('\n')
            .filter((line) => line.startsWith('data:'))
            .map((line) => line.slice(5).trim())
            .join('\n');

        if (data === '') {
            return;
        }

        try {
            onEvent(JSON.parse(data) as T);
        } catch {
            /* Ignore a malformed event and continue reading the stream. */
        }
    }

    for (;;) {
        const { done, value } = await reader.read();

        if (done) {
            break;
        }

        buffer += decoder.decode(value, { stream: true });

        let boundary = buffer.indexOf('\n\n');

        while (boundary !== -1) {
            emit(buffer.slice(0, boundary));
            buffer = buffer.slice(boundary + 2);
            boundary = buffer.indexOf('\n\n');
        }
    }

    buffer += decoder.decode();

    if (buffer.trim() !== '') {
        emit(buffer);
    }
}

/**
 * Sends a value as JSON in a PATCH request and returns the response data.
 *
 * @param url - The request URL.
 * @param json - The value to send as JSON.
 * @returns The value of the response data property.
 */
export function patchJson<T>(url: string, json: unknown): Promise<T> {
    return requestData<T>(url, { method: 'PATCH', json });
}

/**
 * Sends a leave request while the page is closing.
 *
 * Uses sendBeacon when available. Otherwise sends the request with fetch
 * and keepalive enabled. Failures are ignored.
 *
 * @param url - The request URL.
 */
export function leaveBeacon(url: string): void {
    const form = new FormData();
    form.append('_token', csrfToken());

    try {
        if (typeof navigator !== 'undefined' && navigator.sendBeacon(url, form)) {
            return;
        }
    } catch {
        /* Send the request with fetch instead. */
    }

    void sendQuietly(url, { method: 'POST', body: form, keepalive: true });
}

async function send(url: string, init: JsonRequest): Promise<Response> {
    const { json, headers, ...rest } = init;

    try {
        return await fetch(url, {
            credentials: 'same-origin',
            ...rest,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                ...(json === undefined ? {} : { 'Content-Type': 'application/json' }),
                ...(headers as Record<string, string> | undefined),
            },
            body: json === undefined ? rest.body : JSON.stringify(json),
        });
    } catch {
        // A failed connection has no server message. Use a network message
        // instead of the browser error text.
        throw new ApiError(
            'We could not reach the server. Check your connection and try again.',
            0,
        );
    }
}

/**
 * Returns a short suffix that names the HTTP status for support.
 *
 * @param status - The HTTP status code. Zero means no response was received.
 * @returns A suffix such as " (Error code: 500)", or an empty string when there is no code.
 */
export function errorCodeSuffix(status: number): string {
    return status > 0 ? ` (Error code: ${status})` : '';
}

/**
 * Turns an error response into a message that is safe to show to the user.
 *
 * Server errors (5xx) never expose internal details. Validation messages
 * and the short messages the server writes for client errors (4xx) are
 * shown as sent. The HTTP status is appended as an error code so a user can
 * report it when the problem keeps happening.
 *
 * @param response - The failed fetch response.
 * @returns A user-facing description of the problem.
 */
async function describeError(response: Response): Promise<string> {
    const suffix = errorCodeSuffix(response.status);

    if (response.status >= 500) {
        return (
            'Something went wrong on our side. Please try again in a moment. If the problem keeps happening, contact support.' +
            suffix
        );
    }

    if (response.status === 429) {
        return `You are doing that too quickly. Wait a moment and try again.${suffix}`;
    }

    const fallback =
        response.status === 401
            ? 'Your session has ended. Sign in again to continue.'
            : response.status === 403
              ? 'You do not have permission to do that.'
              : response.status === 404
                ? 'We could not find what you were looking for.'
                : 'That did not work. Please try again.';

    try {
        const body = (await response.json()) as { message?: string; errors?: Record<string, string[]> };
        const first = body.errors ? Object.values(body.errors)[0]?.[0] : undefined;
        const message = first ?? body.message;

        return `${message !== undefined && message.trim() !== '' ? message : fallback}${suffix}`;
    } catch {
        return `${fallback}${suffix}`;
    }
}
