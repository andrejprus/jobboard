import api from '@/api/client';

interface IdentityAccount {
    id: number;
    role: string;
    cabinet?: string;
    abilities?: string[];
    preferred_locale?: string | null;
}

type AccountAction = 'login' | 'register/candidate' | 'register/employer' | 'forgot-password' | 'reset-password' | 'verification/send';

export const sessionApi = {
    current: () => api.get<IdentityAccount>('/user'),
    async submit(path: AccountAction, data?: unknown) {
        await sessionApi.csrf();
        return api.post<{ user?: IdentityAccount; message?: string }>(`/v1/auth/${path}`, data);
    },
    csrf: () => api.get('/sanctum/csrf-cookie', { baseURL: '' }),
    signOut: () => api.post('/v1/auth/logout'),
    chooseLocale: (locale: string) => api.patch('/v1/auth/preferences/language', { preferred_locale: locale }),
};
