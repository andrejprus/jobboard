import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import { nextPageParameters } from '@/api/pagination';
import type { AxiosProgressEvent } from 'axios';
import type { ApiEnvelope } from '@/types/api';
import type { ChatAttempt, ChatConversation, ChatHistory, ChatId, ChatMessage, ChatPermission } from '../types/chat';
import type { ChatHistoryResponse, EmployerStartCandidateConversationRequest, EmployerStartCandidateConversationResponse } from '@/types/openapi.generated';

export async function startCandidateConversation(input: EmployerStartCandidateConversationRequest) {
    const response = await api.post<EmployerStartCandidateConversationResponse>(apiRoutes.audienceEmployerMessagesStart(), input);
    return response.data;
}

type HistoryQuery = { before?: number; after?: number };

export function chatApi(audience: string, company: ChatId | null) {
    const legacy = !['candidate', 'employer'].includes(audience);
    const employer = audience === 'employer';
    const base = legacy ? apiRoutes.legacyConversationsIndex() : employer ? apiRoutes.audienceEmployerMessagesIndex() : apiRoutes.audienceCandidateMessagesIndex();
    const query = (params: Record<string, string | number> = {}) => ({ ...(audience === 'employer' && company != null ? { company_id: company } : {}), ...params });
    return {
        legacy,
        async list(search: string, signal?: AbortSignal, cursor?: string | null) {
            const params = query({ ...(search ? { search } : {}), ...(cursor ? { cursor } : {}) });
            const result = legacy && !Object.keys(params).length
                ? await api.get<ChatConversation[]>(base) : await api.get<ChatConversation[]>(base, { signal, params });
            return { items: result.data, next: nextPageParameters(result)?.cursor ?? null };
        },
        async history(id: ChatId, cursor: HistoryQuery, signal?: AbortSignal): Promise<ChatHistory> {
            if (!legacy) return (await api.get<ChatHistoryResponse>(employer ? apiRoutes.audienceEmployerMessagesHistory(id) : apiRoutes.audienceCandidateMessagesHistory(id), { params: query(cursor), signal })).data;
            return {
                data: (await api.get<ChatMessage[]>(apiRoutes.legacyConversationsShow(id))).data,
                meta: { older_before: null },
                context: { blocked_by_me: false, sending_allowed: true },
            };
        },
        async send(id: ChatId, attempt: ChatAttempt, signal?: AbortSignal, progress?: (event: AxiosProgressEvent) => void): Promise<ChatMessage> {
            if (legacy) {
                return (await api.post<ChatMessage>(apiRoutes.legacyConversationsMessagesStore(id), { content: attempt.body })).data;
            }
            const data = new FormData();
            data.set('body', attempt.body);
            data.set('client_nonce', attempt.nonce);
            for (const file of attempt.files) data.append('attachments[]', file, file.name);
            const response = await api.post<ChatMessage>(employer ? apiRoutes.audienceEmployerMessagesSend(id) : apiRoutes.audienceCandidateMessagesSend(id), data, {
                params: query(), signal, onUploadProgress: progress,
            });
            return response.data;
        },
        async block(id: ChatId, blocked: boolean): Promise<ChatPermission> {
            if (legacy) throw new TypeError('Unsupported conversation operation');
            const response = await api.put<ApiEnvelope<ChatPermission>>(employer ? apiRoutes.audienceEmployerMessagesBlock(id) : apiRoutes.audienceCandidateMessagesBlock(id), { blocked }, { params: query() });
            return response.data.data;
        },
    };
}
