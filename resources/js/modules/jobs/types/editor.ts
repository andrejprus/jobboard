import type { ReferenceEntry } from '@/components/forms/formCatalog';
import type { JobContactVisibility, JobPriority, JobScheduleType, ProbationPeriodUnit, SalaryPeriod, SalaryTaxType, ScreeningQuestionType } from '@/generated/enums';
import type { JobEditorDraftResponse, JobFieldActions } from '@/types/openapi.generated';

interface EditorChoice {
    id: number;
    name: string;
}

export interface JobEditorOptions {
    company: EditorChoice;
    field_actions: JobFieldActions;
    can_create: boolean;
    departments: EditorChoice[];
    recruiters: EditorChoice[];
    selected_department?: EditorChoice | null;
    selected_recruiter?: EditorChoice | null;
    next_page?: number | null;
    priorities: JobPriority[];
    salary_periods: SalaryPeriod[];
    salary_bases: SalaryTaxType[];
    contact_visibilities: JobContactVisibility[];
    question_types: ScreeningQuestionType[];
    schedule_types: JobScheduleType[];
    probation_limits: Record<ProbationPeriodUnit, number>;
    references: Record<string, ReferenceEntry[]>;
}

export type JobEditorDraft = JobEditorDraftResponse['data'];

export interface JobEditorQuery {
    company_id?: number | string | null;
    page?: number;
    department_id?: number;
    recruiter_id?: number;
}
