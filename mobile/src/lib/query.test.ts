import { beforeEach, describe, expect, it } from 'vitest';
import { clearCache, persistCache, queryClient } from '@/lib/query';

describe('clearCache', () => {
    beforeEach(() => {
        localStorage.clear();
        queryClient.clear();
    });

    it('empties the client and the persisted copy', async () => {
        await persistCache();
        queryClient.setQueryData(['session'], { user: { name: 'Ana' } });
        await new Promise((resolve) => setTimeout(resolve, 1100));
        expect(localStorage.getItem('query_cache')).toContain('Ana');

        await clearCache();

        expect(queryClient.getQueryData(['session'])).toBeUndefined();
        expect(localStorage.getItem('query_cache')).toBeNull();
    });
});
