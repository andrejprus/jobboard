import * as apiRoutes from '@/generated/apiRoutes';
import { employerApi } from '@/api/employer';
import type { JobFormIntent } from '@/generated/enums';
import type { ApiEnvelope } from '@/types/api';
import type { JobEditorFormInput } from '@/types/openapi.generated';
import type { JobEditorDraft, JobEditorOptions, JobEditorQuery } from '../types/editor';

type Request = { params: JobEditorQuery; signal?: AbortSignal };
type DraftResponse = ApiEnvelope<JobEditorDraft>;

export const jobEditorApi = {
    options: (context: Request) => employerApi.get<ApiEnvelope<JobEditorOptions>>(apiRoutes.audienceEmployerJobFormOptions(), { ...context, fresh: true }),
    readDraft: (id: number, context: Request) => employerApi.get<DraftResponse>(apiRoutes.audienceEmployerJobFormDraftsShow(id), context),
    readJob: (id: number, context: Request) => employerApi.get<DraftResponse>(apiRoutes.audienceEmployerJobFormJobsHydrate(id), context),
    create: (form: JobEditorFormInput, jobId: number | null, clientKey: string | undefined, context: Request) =>
        employerApi.post<DraftResponse>(apiRoutes.audienceEmployerJobFormDraftsStore(), { form, job_id: jobId, client_key: clientKey }, context),
    update: (id: number, revision: number | null, form: JobEditorFormInput, context: Request) =>
        employerApi.patch<DraftResponse>(apiRoutes.audienceEmployerJobFormDraftsUpdate(id), { revision, form }, context),
    publish: (id: number, revision: number | null, intent: JobFormIntent, context: Request) =>
        employerApi.post<DraftResponse>(apiRoutes.audienceEmployerJobFormDraftsPublish(id), { revision, intent }, context),
    deleteDraft: (id: number, revision: number, context: Request) =>
        employerApi.delete(apiRoutes.audienceEmployerJobFormDraftsDestroy(id), { ...context, data: { revision } }),
};
