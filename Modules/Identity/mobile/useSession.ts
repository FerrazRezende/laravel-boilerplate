import { useOnline } from '@vueuse/core';
import { useQuery } from '@tanstack/vue-query';
import { computed } from 'vue';
import { ApiError } from '@/lib/api';
import { fetchSession } from './api';

// The snapshot is cached and persisted by the shell (lib/query.ts): offline, or
// with a failed refresh, the screen keeps the last one and says so; it refreshes
// by itself when the network comes back.
export function useSession() {
    const online = useOnline();

    const query = useQuery({
        queryKey: ['session'],
        queryFn: fetchSession,
        retry: (count, error) => count < 2 && !(error instanceof ApiError && error.status === 401),
    });

    return {
        session: query.data,
        isLoading: computed(() => query.isLoading.value && !query.data.value),
        failed: computed(() => query.isError.value && !query.data.value),
        showingSavedData: computed(() => Boolean(query.data.value) && (!online.value || query.isError.value)),
    };
}
