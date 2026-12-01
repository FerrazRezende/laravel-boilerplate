import { ref, computed } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import type { UserStatus, UserStatusWithMeta } from '../types/user-status';
import { __ } from '@/composables/useLang';

// Module-level singleton state: every caller (layout, status dropdown, idle-away
// watcher) must see the same status, or they drift out of sync with each other
// across the layout's per-navigation remounts. See useOnlinePresence.ts for the
// same pattern applied to presence membership.
const currentStatus = ref<UserStatus>('online');
const isLoading = ref(false);
const error = ref<string | null>(null);
const http = useHttp<{ status: UserStatus; message?: string }, UserStatusWithMeta>({ status: 'online' });

/**
 * User Status Composable
 *
 * Provides reactive user status management with API integration: the status
 * a user explicitly chose (online/away/busy/offline). Whether they're
 * actually connected right now is a separate question, answered live by the
 * 'online-users' presence channel in useEchoChannels — not by anything here.
 */
export function useUserStatus() {
  /**
   * Get translated label for the current status
   */
  const statusLabel = computed(() => {
    return __('user_status.' + currentStatus.value);
  });

  /**
   * Get CSS color class for the current status
   */
  const statusColor = computed(() => {
    const colors: Record<UserStatus, string> = {
      online: 'text-green-600 dark:text-green-400',
      away: 'text-yellow-500',
      busy: 'text-red-500',
      offline: 'text-gray-400',
    };
    return colors[currentStatus.value] || colors.online;
  });

  /**
   * Get background color class for the current status
   */
  const statusBgColor = computed(() => {
    const colors: Record<UserStatus, string> = {
      online: 'bg-green-600',
      away: 'bg-yellow-500',
      busy: 'bg-red-500',
      offline: 'bg-gray-400',
    };
    return colors[currentStatus.value] || colors.online;
  });

  /**
   * Set user status with optional message
   * @param status - The status to set
   * @param message - Optional status message
   */
  const setStatus = async (status: UserStatus, message?: string): Promise<boolean> => {
    isLoading.value = true;
    error.value = null;

    try {
      http.status = status;
      http.message = message;

      const data = await http.post('/api/user/status');

      currentStatus.value = data.status || status;
      return true;
    } catch (err) {
      error.value = err instanceof Error ? err.message : __('An error occurred');
      return false;
    } finally {
      isLoading.value = false;
    }
  };

  /**
   * Clear user status (set to online)
   */
  const clearStatus = async (): Promise<boolean> => {
    return setStatus('online');
  };

  /**
   * Fetch current status from API
   */
  const refreshStatus = async (): Promise<void> => {
    isLoading.value = true;
    error.value = null;

    try {
      const data = await http.get('/api/user/status');
      currentStatus.value = data.status;
    } catch (err) {
      error.value = err instanceof Error ? err.message : __('An error occurred');
    } finally {
      isLoading.value = false;
    }
  };

  /**
   * Initialize status from page props if available.
   */
  const initializeStatus = (initialStatus?: UserStatus) => {
    if (initialStatus) {
      currentStatus.value = initialStatus;
    }
  };

  return {
    // State
    currentStatus,
    isLoading,
    error,

    // Computed
    statusLabel,
    statusColor,
    statusBgColor,

    // Methods
    setStatus,
    clearStatus,
    refreshStatus,
    initializeStatus,
  };
}
