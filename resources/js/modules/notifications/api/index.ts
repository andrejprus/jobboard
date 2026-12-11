import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { NotificationAudience } from '../types';
import type { RequestOptions } from '@/api/client';
import type { CandidateNotificationPage, EmployerNotificationPage, NotificationPreferencesChanges, NotificationPreferencesResponse, ReadNotificationResponse } from '@/types/openapi.generated';

export const listCandidateNotifications = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateNotificationPage>(apiRoutes.audienceCandidateNotificationsIndex(), ...request);

export const listEmployerNotifications = (...request: [options?: RequestOptions]) =>
    employerApi.get<EmployerNotificationPage>(apiRoutes.audienceEmployerNotifications(), ...request);

export const readCandidateNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch<ReadNotificationResponse>(apiRoutes.audienceCandidateNotificationsRead(notificationId), ...request);

export const readAllCandidateNotifications = () =>
    candidateApi.patch<ReadNotificationResponse>(apiRoutes.audienceCandidateNotificationsReadAll());

export const readEmployerNotification = (notificationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(apiRoutes.audienceEmployerNotificationsRead(notificationId), ...request);

export const readAllEmployerNotifications = (options?: RequestOptions) =>
    employerApi.patch<ReadNotificationResponse>(apiRoutes.audienceEmployerNotificationsReadAll(), {}, options);

export const loadNotificationPreferences = (audience: NotificationAudience, options?: RequestOptions) =>
    (audience === 'employer' ? employerApi : candidateApi)
        .get<NotificationPreferencesResponse>(audience === 'employer' ? apiRoutes.audienceEmployerNotificationsPreferencesShow() : apiRoutes.audienceCandidateNotificationsPreferencesShow(), options);

export const updateNotificationPreferences = (audience: NotificationAudience, input: NotificationPreferencesChanges) =>
    (audience === 'employer' ? employerApi : candidateApi)
        .patch<NotificationPreferencesResponse>(audience === 'employer' ? apiRoutes.audienceEmployerNotificationsPreferencesUpdate() : apiRoutes.audienceCandidateNotificationsPreferencesUpdate(), input);
