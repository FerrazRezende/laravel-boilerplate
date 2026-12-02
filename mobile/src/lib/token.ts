// The shell decides where the token lives: swap these three functions for the
// OS keychain in Tauri or Electron. localStorage is the browser default.
const KEY = 'api_token';

export const getToken = (): string | null => localStorage.getItem(KEY);

export const setToken = (token: string): void => localStorage.setItem(KEY, token);

export const clearToken = (): void => localStorage.removeItem(KEY);
