import { __ } from '@/lib/i18n';
import { clearToken, getToken } from '@/lib/token';

export class ApiError extends Error {
    constructor(
        public status: number,
        public body: unknown,
    ) {
        super(`API answered ${status}`);
    }
}

const baseUrl = import.meta.env.VITE_API_URL ?? '';

let handleUnauthorized: () => void = () => {};

// The shell wires this to its login route, so the lib never imports the router.
export function onUnauthorized(handler: () => void): void {
    handleUnauthorized = handler;
}

export function errorMessages(error: unknown): string[] {
    const body = error instanceof ApiError ? (error.body as { message?: string; errors?: Record<string, string[]> } | null) : null;
    const validation = Object.values(body?.errors ?? {}).flat();

    return validation.length > 0 ? validation : [body?.message ?? __('Error')];
}

export async function api<T>(path: string, init: { method?: string; body?: unknown } = {}): Promise<T> {
    const token = getToken();

    const response = await fetch(`${baseUrl}/api/v1${path}`, {
        method: init.method ?? 'GET',
        headers: {
            Accept: 'application/json',
            ...(init.body === undefined ? {} : { 'Content-Type': 'application/json' }),
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
        body: init.body === undefined ? undefined : JSON.stringify(init.body),
    });

    const body = response.status === 204 ? null : await response.json().catch(() => null);

    // Only a token the server just refused ends the session; a 401 without one is a login attempt.
    if (response.status === 401 && token) {
        clearToken();
        handleUnauthorized();
    }

    if (!response.ok) {
        throw new ApiError(response.status, body);
    }

    return body as T;
}
