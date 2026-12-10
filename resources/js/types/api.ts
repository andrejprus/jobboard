export interface PageMeta {
    current_page?: number;
    last_page?: number;
    total?: number;
}

export interface ApiEnvelope<T> {
    data: T;
    meta?: PageMeta;
    links?: { next?: string | null };
}

export interface ApiErrorResponse {
    message?: string;
    errors?: Record<string, string[]>;
    error?: { message?: string };
}
