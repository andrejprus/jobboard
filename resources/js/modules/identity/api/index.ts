import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { TwoFactorResponse } from '@/types/openapi.generated';
import { loadLegalDocument } from '@/modules/public/api';
import { sessionApi } from './session';

export const listBrowserSessions = (...request: [options?: RequestOptions]) =>
    api.get('/v1/auth/sessions', ...request);

export const loadRegistrationTerms = (options?: RequestOptions) => loadLegalDocument('terms', options);

export async function revokeBrowserSession(session: string | null) {
    await sessionApi.csrf();
    return api.delete(session ? `/v1/auth/sessions/${encodeURIComponent(session)}` : '/v1/auth/sessions');
}

type FactorAction = 'setup' | 'confirm' | 'recovery-codes' | 'disable';
type FactorCredentials = { password: string; two_factor_code?: string };
const twoFactorPath = '/v1/auth/two-factor';

export const readTwoFactor = () => api.get<TwoFactorResponse>(twoFactorPath);

export async function changeTwoFactor(action: FactorAction, data: FactorCredentials) {
    await sessionApi.csrf();
    return action === 'disable'
        ? api.delete<TwoFactorResponse>(twoFactorPath, { data })
        : api.post<TwoFactorResponse>(`${twoFactorPath}/${action}`, data);
}
