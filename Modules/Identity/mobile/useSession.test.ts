import { QueryClient, VueQueryPlugin, onlineManager } from '@tanstack/vue-query';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick } from 'vue';
import { useSession } from './useSession';

const snapshot = { user: { name: 'Ana', email: 'ana@example.com' }, permissions: ['users.view'], features: ['ai'] };

function mountSession(client: QueryClient) {
    let result!: ReturnType<typeof useSession>;
    const app = createApp({
        setup() {
            result = useSession();

            return () => null;
        },
    });

    app.use(VueQueryPlugin, { queryClient: client }).mount(document.createElement('div'));

    return result;
}

const settle = async () => {
    await vi.waitFor(() => expect(true).toBe(true));
    await new Promise((resolve) => setTimeout(resolve, 50));
    await nextTick();
};

describe('useSession', () => {
    let client: QueryClient;

    beforeEach(() => {
        client = new QueryClient({ defaultOptions: { queries: { retryDelay: 1 } } });
        localStorage.setItem('api_token', 'abc');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        onlineManager.setOnline(true);
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
    });

    it('online: loads the snapshot and does not flag it as saved data', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify(snapshot), { status: 200 })));

        const { session, showingSavedData } = mountSession(client);
        await settle();

        expect(session.value).toEqual(snapshot);
        expect(showingSavedData.value).toBe(false);
    });

    it('offline with a cache: keeps the last snapshot and says it is saved data', async () => {
        client.setQueryData(['session'], snapshot);
        onlineManager.setOnline(false);
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        window.dispatchEvent(new Event('offline'));
        const fetchSpy = vi.fn();
        vi.stubGlobal('fetch', fetchSpy);

        const { session, showingSavedData, failed } = mountSession(client);
        await settle();

        expect(session.value).toEqual(snapshot);
        expect(showingSavedData.value).toBe(true);
        expect(failed.value).toBe(false);
        expect(fetchSpy).not.toHaveBeenCalled();
    });

    it('a failed refresh with a cache keeps the snapshot instead of failing the screen', async () => {
        client.setQueryData(['session'], snapshot, { updatedAt: 0 });
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        const { session, showingSavedData, failed } = mountSession(client);
        await settle();

        expect(session.value).toEqual(snapshot);
        expect(showingSavedData.value).toBe(true);
        expect(failed.value).toBe(false);
    });

    it('with no cache and no network the screen fails instead of showing nothing', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        const { session, failed } = mountSession(client);
        await settle();
        await settle();

        expect(session.value).toBeUndefined();
        expect(failed.value).toBe(true);
    });
});
