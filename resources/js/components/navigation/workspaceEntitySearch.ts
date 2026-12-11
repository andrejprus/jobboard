import type { RequestOptions } from '@/api/client';
import type { IconName } from '@/components/icons/registry';
import { CandidateSearchMode } from '@/generated/enums';
import { listPublicCompanies } from '@/modules/companies/api';
import { publicJobs } from '@/modules/jobs/api/publicJobs';
import { findCompanyCandidates } from '@/modules/recruitment/api/workspace';
import type { RouteLocationRaw } from 'vue-router';

export type WorkspaceEntityKind = 'vacancies' | 'companies' | 'candidates';
export type WorkspaceEntity = {
    id: string;
    label: string;
    description?: string;
    icon: IconName;
    to: RouteLocationRaw;
    secondaryAction: false;
};

type SearchContext = { query: string; companyId?: number; signal: AbortSignal };
const resultLimit = 4;
const requestOptions = (signal: AbortSignal): RequestOptions => ({ signal, cache: false, timeout: 6000 });

export const searchWorkspaceEntities: Record<WorkspaceEntityKind, (context: SearchContext) => Promise<WorkspaceEntity[]>> = {
    async vacancies({ query, signal }) {
        const { data } = await publicJobs.list({ q: query, page: 1 }, requestOptions(signal));
        return data.data.slice(0, resultLimit).map((job) => ({
            id: `vacancy:${job.id}`, label: job.title, description: job.company?.name, icon: 'jobs', secondaryAction: false,
            to: { name: 'job-details', params: { slug: job.slug } },
        }));
    },

    async companies({ query, signal }) {
        const { data } = await listPublicCompanies({ ...requestOptions(signal), params: { q: query } });
        return data.data.slice(0, resultLimit).map((company) => ({
            id: `company:${company.id}`, label: company.name, description: company.directory?.industry ?? undefined,
            icon: 'companies', secondaryAction: false, to: { name: 'company-details', params: { slug: company.slug } },
        }));
    },

    async candidates({ query, companyId, signal }) {
        if (!companyId) return [];
        const { data } = await findCompanyCandidates({ ...requestOptions(signal), params: {
            search: query, search_mode: CandidateSearchMode.Keyword, company_id: companyId,
        } });
        return data.slice(0, resultLimit).map((candidate) => ({
            id: `candidate:${candidate.id}`, label: candidate.name, icon: 'candidate', secondaryAction: false,
            description: 'headline' in candidate.profile && typeof candidate.profile.headline === 'string'
                ? candidate.profile.headline : undefined,
            to: { name: 'employer.candidate-detail', params: { id: candidate.id }, query: { company_id: companyId } },
        }));
    },
};
