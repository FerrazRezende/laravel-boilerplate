import { api } from '@/lib/api';
import { setToken } from '@/lib/token';

type TokenResponse = { token: string };

export type Session = {
    user: { name: string; email: string };
    permissions: string[];
    features: string[];
};

const deviceName = 'Mobile app';

export async function login(email: string, password: string): Promise<void> {
    const { token } = await api<TokenResponse>('/auth/login', {
        method: 'POST',
        body: { email, password, device_name: deviceName },
    });

    setToken(token);
}

export async function register(fields: { name: string; email: string; password: string; password_confirmation: string }): Promise<void> {
    const { token } = await api<TokenResponse>('/auth/register', {
        method: 'POST',
        body: { ...fields, device_name: deviceName },
    });

    setToken(token);
}

export const logout = (): Promise<unknown> => api('/auth/logout', { method: 'POST' });

export const fetchSession = (): Promise<Session> => api<Session>('/me');
