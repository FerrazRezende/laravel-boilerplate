import { persistQueryClient } from '@tanstack/query-persist-client-core';
import { createSyncStoragePersister } from '@tanstack/query-sync-storage-persister';
import { QueryClient } from '@tanstack/vue-query';

const week = 7 * 24 * 60 * 60 * 1000;

export const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: week } },
});

const persister = createSyncStoragePersister({ storage: window.localStorage, key: 'query_cache' });

// What the screens last saw survives closing the app, so it opens offline with
// the last session snapshot instead of an empty screen.
export function persistCache(): Promise<void> {
    const [, restored] = persistQueryClient({ queryClient, persister, maxAge: week });

    return restored;
}

// Signing out, or a token the server refused, must not leave the previous
// user's data behind for the next one.
export async function clearCache(): Promise<void> {
    queryClient.clear();
    await persister.removeClient();
}
