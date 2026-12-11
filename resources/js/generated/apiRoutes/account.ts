// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
import { segment, type RouteKey } from './segment';

export const accountLogin = () => '/v1/account/login' as const;
export const accountLogout = () => '/v1/account/logout' as const;
export const accountMe = () => '/v1/account/me' as const;
export const accountPasswordRequest = () => '/v1/account/forgot-password' as const;
export const accountPasswordUpdate = () => '/v1/account/reset-password' as const;
export const accountRegisterCandidate = () => '/v1/account/register/candidate' as const;
export const accountRegisterEmployer = () => '/v1/account/register/employer' as const;
export const accountSessionsDestroy = (session: RouteKey) => `/v1/account/sessions/${segment(session)}` as const;
export const accountSessionsDestroyOthers = () => '/v1/account/sessions' as const;
export const accountSessionsIndex = () => '/v1/account/sessions' as const;
export const accountTokensDestroyCurrent = () => '/v1/account/tokens/current' as const;
export const accountTokensStore = () => '/v1/account/tokens' as const;
export const accountVerificationSend = () => '/v1/account/verification/send' as const;
