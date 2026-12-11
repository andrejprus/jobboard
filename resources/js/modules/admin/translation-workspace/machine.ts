import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { MachineTranslationPreviewInput, MachineTranslationProvidersResponse, MachineTranslationTaskPage, MachineTranslationTaskResponse } from '@/types/openapi.generated';

export type MachineProvider = MachineTranslationProvidersResponse['data'][number];
export type MachineTask = MachineTranslationTaskResponse['data'];

export const taskOperations = ['confirm', 'process', 'pause', 'resume', 'retry'] as const;
export type TaskOperation = (typeof taskOperations)[number];

const operations = {
    confirm: apiRoutes.audienceAdminTranslationWorkspaceMachineConfirm,
    process: apiRoutes.audienceAdminTranslationWorkspaceMachineProcess,
    pause: apiRoutes.audienceAdminTranslationWorkspaceMachinePause,
    resume: apiRoutes.audienceAdminTranslationWorkspaceMachineResume,
    retry: apiRoutes.audienceAdminTranslationWorkspaceMachineRetry,
};
export const machineApi = {
    providers: (signal: AbortSignal) => adminApi.get<MachineTranslationProvidersResponse>(apiRoutes.audienceAdminTranslationWorkspaceMachineProviders(), { signal, cache: false }),
    tasks: (locale: string, page: number, signal: AbortSignal) =>
        adminApi.get<MachineTranslationTaskPage>(apiRoutes.audienceAdminTranslationWorkspaceMachineIndex(), { params: { locale, page }, signal, cache: false }),
    preview: (payload: MachineTranslationPreviewInput, signal: AbortSignal) => adminApi.post<MachineTranslationTaskResponse>(apiRoutes.audienceAdminTranslationWorkspaceMachinePreview(), payload, { signal }),
    operate: (id: number, action: TaskOperation, signal: AbortSignal) =>
        adminApi.post<MachineTranslationTaskResponse>(operations[action](id), {}, { signal }),
};
