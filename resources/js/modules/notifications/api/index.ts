import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { NotificationAudience } from '../types';
import type { RequestOptions } from '@/api/client';
import type { CandidateNotificationPage, EmployerNotificationPage, NotificationPreferencesChanges, NotificationPreferencesResponse, ReadNotificationResponse } from '@/types/openapi.generated';

export const listCandidateNotifications = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateNotificationPage>('/notifications', ...request);

export const listEmployerNotifications = (...request: [options?: RequestOptions]) =>
    employerApi.get<EmployerNotificationPage>('/notifications', ...request);

export const readCandidateNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<ReadNotificationResponse>(`/notifications/${notificationId}/read`, ...request);

export const readAllCandidateNotifications = () =>
    candidateApi.patch<ReadNotificationResponse>('/notifications/read-all');

export const readEmployerNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/notifications/${notificationId}/read`, ...request);

export const readAllEmployerNotifications = (options?: RequestOptions) =>
    employerApi.patch<ReadNotificationResponse>('/notifications/read-all', {}, options);

export const loadNotificationPreferences = (audience: NotificationAudience, options?: RequestOptions) =>
    (audience === 'employer' ? employerApi : candidateApi)
        .get<NotificationPreferencesResponse>('/notifications/preferences', options);

export const updateNotificationPreferences = (audience: NotificationAudience, input: NotificationPreferencesChanges) =>
    (audience === 'employer' ? employerApi : candidateApi)
        .patch<NotificationPreferencesResponse>('/notifications/preferences', input);
