import api from '@/api/client';
import { nextPageParameters } from '@/api/pagination';
import type { AxiosProgressEvent } from 'axios';
import type { ApiEnvelope } from '@/types/api';
import type { ChatAttempt, ChatConversation, ChatHistory, ChatId, ChatMessage, ChatPermission } from '../types/chat';
import type { EmployerStartCandidateConversationRequest, EmployerStartCandidateConversationResponse } from '@/types/openapi.generated';

export async function startCandidateConversation(input: EmployerStartCandidateConversationRequest) {
    const response = await api.post<EmployerStartCandidateConversationResponse>('/v1/employer/messages', input);
    return response.data;
}

type HistoryQuery = { before?: number; after?: number };

export function chatApi(audience: string, company: ChatId | null) {
    const legacy = !['candidate', 'employer'].includes(audience);
    const base = legacy ? '/conversations' : `/v1/${audience}/messages`;
    const query = (params: Record<string, string | number> = {}) => ({ ...(audience === 'employer' && company != null ? { company_id: company } : {}), ...params });
    return {
        legacy,
        async unread(signal?: AbortSignal): Promise<number> {
            const { data, headers } = await api.get<ChatConversation[]>(base, { signal, params: query({ summary: 1 }) });
            const total = headers?.['x-unread-count'];
            return total != null ? Number(total) || 0
                : Array.isArray(data) ? data.reduce((count, item) => count + (Number(item.unread_count) || 0), 0) : 0;
        },
        async list(search: string, signal?: AbortSignal, cursor?: string | null) {
            const params = query({ ...(search ? { search } : {}), ...(cursor ? { cursor } : {}) });
            const result = legacy && !Object.keys(params).length
                ? await api.get<ChatConversation[]>(base) : await api.get<ChatConversation[]>(base, { signal, params });
            return { items: result.data, next: nextPageParameters(result)?.cursor ?? null };
        },
        async history(id: ChatId, cursor: HistoryQuery, signal?: AbortSignal): Promise<ChatHistory> {
            if (!legacy) return (await api.get<ChatHistory>(`${base}/${id}/history`, { params: query(cursor), signal })).data;
            return {
                data: (await api.get<ChatMessage[]>(`${base}/${id}`)).data,
                meta: { older_before: null },
                context: { blocked_by_me: false, sending_allowed: true },
            };
        },
        async send(id: ChatId, attempt: ChatAttempt, signal?: AbortSignal, progress?: (event: AxiosProgressEvent) => void): Promise<ChatMessage> {
            if (legacy) {
                return (await api.post<ChatMessage>(`${base}/${id}/messages`, { content: attempt.body })).data;
            }
            const data = new FormData();
            data.set('body', attempt.body);
            data.set('client_nonce', attempt.nonce);
            for (const file of attempt.files) data.append('attachments[]', file, file.name);
            const response = await api.post<ChatMessage>(`${base}/${id}`, data, {
                params: query(), signal, onUploadProgress: progress,
            });
            return response.data;
        },
        async block(id: ChatId, blocked: boolean): Promise<ChatPermission> {
            const response = await api.put<ApiEnvelope<ChatPermission>>(`${base}/${id}/block`, { blocked }, { params: query() });
            return response.data.data;
        },
    };
}
