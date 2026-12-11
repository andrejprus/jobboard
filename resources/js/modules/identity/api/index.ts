import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { TwoFactorResponse } from '@/types/openapi.generated';
import { loadLegalDocument } from '@/modules/public/api';
import { sessionApi } from './session';

export const listBrowserSessions = (...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.authSessionsIndex(), ...request);

export const loadRegistrationTerms = (options?: RequestOptions) => loadLegalDocument('terms', options);

export async function revokeBrowserSession(session: string | null) {
    await sessionApi.csrf();
    return api.delete(session ? apiRoutes.authSessionsDestroy(session) : apiRoutes.authSessionsDestroyOthers());
}

type FactorAction = 'setup' | 'confirm' | 'recovery-codes' | 'disable';
type FactorCredentials = { password: string; two_factor_code?: string };
const factorActions = {
    setup: apiRoutes.authTwoFactorSetup,
    confirm: apiRoutes.authTwoFactorConfirm,
    'recovery-codes': apiRoutes.authTwoFactorRecovery,
};

export const readTwoFactor = () => api.get<TwoFactorResponse>(apiRoutes.authTwoFactorShow());

export async function changeTwoFactor(action: FactorAction, data: FactorCredentials) {
    await sessionApi.csrf();
    return action === 'disable'
        ? api.delete<TwoFactorResponse>(apiRoutes.authTwoFactorDestroy(), { data })
        : api.post<TwoFactorResponse>(factorActions[action](), data);
}
