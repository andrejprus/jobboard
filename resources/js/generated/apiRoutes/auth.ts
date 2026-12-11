// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
import { segment, type RouteKey } from './segment';

export const authAvatar = () => '/v1/auth/avatar' as const;
export const authAvatarsShow = (user: RouteKey) => `/v1/auth/avatars/${segment(user)}` as const;
export const authLogin = () => '/v1/auth/login' as const;
export const authLogout = () => '/v1/auth/logout' as const;
export const authMe = () => '/v1/auth/me' as const;
export const authPasswordRequest = () => '/v1/auth/forgot-password' as const;
export const authPasswordUpdate = () => '/v1/auth/reset-password' as const;
export const authPreferencesLanguage = () => '/v1/auth/preferences/language' as const;
export const authRegisterCandidate = () => '/v1/auth/register/candidate' as const;
export const authRegisterEmployer = () => '/v1/auth/register/employer' as const;
export const authSessionsDestroy = (session: RouteKey) => `/v1/auth/sessions/${segment(session)}` as const;
export const authSessionsDestroyOthers = () => '/v1/auth/sessions' as const;
export const authSessionsIndex = () => '/v1/auth/sessions' as const;
export const authTokensDestroy = (token: RouteKey) => `/v1/auth/tokens/${segment(token)}` as const;
export const authTokensDestroyCurrent = () => '/v1/auth/tokens/current' as const;
export const authTokensIndex = () => '/v1/auth/tokens' as const;
export const authTokensStore = () => '/v1/auth/tokens' as const;
export const authTwoFactorConfirm = () => '/v1/auth/two-factor/confirm' as const;
export const authTwoFactorDestroy = () => '/v1/auth/two-factor' as const;
export const authTwoFactorRecovery = () => '/v1/auth/two-factor/recovery-codes' as const;
export const authTwoFactorSetup = () => '/v1/auth/two-factor/setup' as const;
export const authTwoFactorShow = () => '/v1/auth/two-factor' as const;
export const authVerificationSend = () => '/v1/auth/verification/send' as const;
