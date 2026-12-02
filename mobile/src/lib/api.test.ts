import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, api, onUnauthorized } from '@/lib/api';
import { getToken, setToken } from '@/lib/token';

const answer = (status: number, body: unknown = {}) =>
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify(body), { status })));

describe('api', () => {
    const unauthorized = vi.fn();

    beforeEach(() => {
        localStorage.clear();
        unauthorized.mockClear();
        onUnauthorized(unauthorized);
    });

    afterEach(() => vi.unstubAllGlobals());

    it('sends the token as a Bearer header', async () => {
        setToken('abc');
        answer(200, { ok: true });

        await api('/me');

        const headers = (fetch as ReturnType<typeof vi.fn>).mock.calls[0][1].headers;
        expect(headers.Authorization).toBe('Bearer abc');
    });

    it('ends the session when the server refuses the token', async () => {
        setToken('abc');
        answer(401);

        await expect(api('/me')).rejects.toBeInstanceOf(ApiError);

        expect(getToken()).toBeNull();
        expect(unauthorized).toHaveBeenCalledOnce();
    });

    it('treats a 401 without a token as a failed login, not an expired session', async () => {
        answer(401);

        await expect(api('/auth/login')).rejects.toBeInstanceOf(ApiError);

        expect(unauthorized).not.toHaveBeenCalled();
    });
});
