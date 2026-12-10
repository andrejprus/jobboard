import { adminApi } from '@/api/admin';
import type { MachineTranslationPreviewInput, MachineTranslationProvidersResponse, MachineTranslationTaskPage, MachineTranslationTaskResponse } from '@/types/openapi.generated';

export type MachineProvider = MachineTranslationProvidersResponse['data'][number];
export type MachineTask = MachineTranslationTaskResponse['data'];

export const taskOperations = ['confirm', 'process', 'pause', 'resume', 'retry'] as const;
export type TaskOperation = (typeof taskOperations)[number];

const endpoint = '/translation-workspace/machine';
export const machineApi = {
    providers: (signal: AbortSignal) => adminApi.get<MachineTranslationProvidersResponse>(`${endpoint}/providers`, { signal, cache: false }),
    tasks: (locale: string, page: number, signal: AbortSignal) =>
        adminApi.get<MachineTranslationTaskPage>(`${endpoint}/tasks`, { params: { locale, page }, signal, cache: false }),
    preview: (payload: MachineTranslationPreviewInput, signal: AbortSignal) => adminApi.post<MachineTranslationTaskResponse>(`${endpoint}/preview`, payload, { signal }),
    operate: (id: number, action: TaskOperation, signal: AbortSignal) =>
        adminApi.post<MachineTranslationTaskResponse>(`${endpoint}/tasks/${id}/${action}`, {}, { signal }),
};
