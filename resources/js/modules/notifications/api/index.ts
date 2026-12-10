import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const listCandidateNotifications = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/notifications', ...request);

export const listEmployerNotifications = (...request: [options?: RequestOptions]) =>
    employerApi.get('/notifications', ...request);

export const readCandidateNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch(`/notifications/${notificationId}/read`, ...request);

export const readEmployerNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/notifications/${notificationId}/read`, ...request);
