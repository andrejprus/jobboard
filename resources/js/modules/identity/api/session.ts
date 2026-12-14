import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';

import type { RegistrationResponse, SignInOptionsResponse } from '@/types/openapi.generated';

export const loadSignInOptions = (signal: AbortSignal) =>
    api.get<SignInOptionsResponse>(apiRoutes.authSignInOptions(), { cache: false, signal, fresh: true });

interface IdentityAccount {
    id: number;
    role: string;
    cabinet?: string;
    abilities?: string[];
    preferred_locale?: string | null;
}

type AccountAction = 'login' | 'register/candidate' | 'register/employer' | 'forgot-password' | 'reset-password' | 'verification/send';

const actions = {
    login: apiRoutes.authLogin,
    'register/candidate': apiRoutes.authRegisterCandidate,
    'register/employer': apiRoutes.authRegisterEmployer,
    'forgot-password': apiRoutes.authPasswordRequest,
    'reset-password': apiRoutes.authPasswordUpdate,
    'verification/send': apiRoutes.authVerificationSend,
};

export const sessionApi = {
    current: () => api.get<IdentityAccount>(apiRoutes.legacyAuthUser()),
    async submit(path: AccountAction, data?: unknown) {
        await sessionApi.csrf();
        return api.post<Partial<RegistrationResponse> & { message?: string }>(actions[path](), data);
    },
    csrf: () => api.get(apiRoutes.sanctumCsrfCookie(), { baseURL: '' }),
    signOut: () => api.post(apiRoutes.authLogout()),
    chooseLocale: (locale: string) => api.patch(apiRoutes.authPreferencesLanguage(), { preferred_locale: locale }),
};
