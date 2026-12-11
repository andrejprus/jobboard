import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import type { ChatConversation, ChatId } from '../types/chat';

export async function unreadConversations(audience: 'candidate' | 'employer', company: ChatId | null, signal: AbortSignal): Promise<number> {
    const { data, headers } = await api.get<ChatConversation[]>(audience === 'employer' ? apiRoutes.audienceEmployerMessagesIndex() : apiRoutes.audienceCandidateMessagesIndex(), {
        signal,
        params: { summary: 1, ...(audience === 'employer' && company !== null ? { company_id: company } : {}) },
    });
    const total = headers?.['x-unread-count'];
    return total != null ? Number(total) || 0
        : Array.isArray(data) ? data.reduce((count, item) => count + (Number(item.unread_count) || 0), 0) : 0;
}
