import type { ApplicationStatusPipeline, ScorecardRating, TaskPriority, TaskStatus } from '@/generated/enums';

export interface RecruitmentTaskInput {
    title: string;
    description?: string | null;
    description_document?: Record<string, unknown> | null;
    priority?: TaskPriority;
    status?: TaskStatus;
    due_at?: string | null;
    job_id?: number | null;
    application_id?: number | null;
    assigned_to?: number | null;
}

export interface PipelineStageInput {
    key: string;
    name: string;
    public_status: (typeof ApplicationStatusPipeline)[number] | null;
}

export interface ScorecardInput {
    template_id: number;
    ratings: {
        criterion: string;
        score: ScorecardRating;
        comment?: string | null;
        comment_document?: Record<string, unknown> | null;
    }[];
}
