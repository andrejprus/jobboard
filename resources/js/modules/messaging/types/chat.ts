import type { ChatHistoryResponse } from '@/types/openapi.generated';

export type ChatId = number | string;

export interface ChatContact {
    id: number;
    name: string;
    avatar_url?: string | null;
}

export interface ChatMessage {
    id: number;
    sender_id: number;
    conversation_id: number;
    content: string | null;
    created_at: string | null;
    client_nonce?: string | null;
    sender?: ChatContact;
    attachments?: {
        id: number;
        name: string;
        mime: string;
        size_bytes: number;
        download_url: string;
    }[];
}

export interface ChatConversation {
    id: number;
    seeker_id?: number;
    employer_id?: number;
    seeker?: ChatContact;
    employer?: ChatContact;
    contact?: ChatContact;
    unread_count?: number;
    messages?: ChatMessage[];
}

export interface ChatPermission {
    blocked_by_me: boolean;
    sending_allowed: boolean;
}

export interface ChatHistory {
    data: ChatMessage[];
    meta: { older_before?: number | null; next_after?: number | null; unread_count?: number; has_more_after?: boolean };
    context: ChatPermission & Partial<ChatHistoryResponse['context']>;
}

export interface ChatAttempt {
    body: string;
    nonce: string;
    files: readonly File[];
}
