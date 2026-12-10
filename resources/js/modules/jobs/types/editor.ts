import type { ReferenceEntry } from '@/components/forms/formCatalog';
import type { JobEditorDraftResponse } from '@/types/openapi.generated';

interface EditorChoice {
    id: number;
    name: string;
}

export interface JobEditorOptions {
    company: EditorChoice;
    can_create: boolean;
    departments: EditorChoice[];
    recruiters: EditorChoice[];
    selected_department?: EditorChoice | null;
    selected_recruiter?: EditorChoice | null;
    next_page?: number | null;
    schedule_types: string[];
    probation_limits: Record<string, number>;
    references: Record<string, ReferenceEntry[]>;
}

export type JobEditorDraft = JobEditorDraftResponse['data'];

export interface JobEditorQuery {
    company_id?: number | string | null;
    page?: number;
    department_id?: number;
    recruiter_id?: number;
}
