import { type DigestFrequency, NotificationCategory as Category } from '@/generated/enums';

export type NotificationAudience = 'candidate' | 'employer';

export const notificationCategories = {
    [Category.Applications]: { label: 'enums.notification_category.applications.label', icon: 'documents' },
    [Category.Jobs]: { label: 'enums.notification_category.jobs.label', icon: 'jobs' },
    [Category.Messages]: { label: 'enums.notification_category.messages.label', icon: 'messages' },
    [Category.Interviews]: { label: 'enums.notification_category.interviews.label', icon: 'interview' },
    [Category.Recommendations]: { label: 'enums.notification_category.recommendations.label', icon: 'favorites' },
    [Category.SavedSearches]: { label: 'enums.notification_category.saved_searches.label', icon: 'search' },
    [Category.Security]: { label: 'enums.notification_category.security.label', icon: 'security' },
    [Category.System]: { label: 'enums.notification_category.system.label', icon: 'info' },
} as const;

export type NotificationCategory = keyof typeof notificationCategories;
export const categories = Object.keys(notificationCategories) as NotificationCategory[];
export const isCategory = (value: unknown): value is NotificationCategory =>
    typeof value === 'string' && Object.hasOwn(notificationCategories, value);

export interface NotificationEntry {
    id: number | string;
    category?: string;
    action?: string;
    subject_type?: string;
    subject_id?: number;
    related_id?: number;
    related_slug?: string;
    actor?: string | null;
    actor_avatar_url?: string | null;
    title?: string;
    message?: string;
    message_document?: object | null;
    read_at: string | null;
    created_at: string | null;
}

export interface NotificationPage {
    data: NotificationEntry[];
    meta: { unread: number; next_cursor?: string | null; prev_cursor?: string | null };
}

export interface NotificationPreferences {
    in_app: Record<NotificationCategory, boolean>;
    email: { applications?: boolean };
    search_digest: DigestFrequency;
}
