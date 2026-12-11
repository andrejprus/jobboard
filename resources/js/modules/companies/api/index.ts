import type { CompanyInvitationIssuedResponse, CompanyInvitationPreviewResponse, CompanyInvitationRequest, CompanyMemberResponse, CompanyTeamDepartmentPage, CompanyMediaResponse, CompanyProfileChanges, EmployerCompanyResponse, PublicCompanyDirectoryResponse, PublicCompanyResponse } from '@/types/openapi.generated';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { PageLinks, PageMeta } from '@/types/openapi.generated';

type WorkspaceCompany = { id: number; name: string; abilities: string[]; can_create_jobs: boolean };
type WorkspaceCompanies = { data: WorkspaceCompany[]; default_company_id: number | null };

export const createCompany = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post('/companies', ...request);

export const inviteCompanyMember = (input: CompanyInvitationRequest, options?: RequestOptions) =>
    employerApi.post<CompanyInvitationIssuedResponse>('/team', input, options);

export const listCompanyMemberships = (...request: [options?: RequestOptions]) =>
    employerApi.get<WorkspaceCompanies>('/companies', ...request);

export const listEligibleTeam = (options?: RequestOptions) =>
    employerApi.get<{ data: { id: number; name: string }[]; meta: PageMeta; links: PageLinks }>('/team/eligible', options);

export const listPublicCompanies = (...request: [options?: RequestOptions]) =>
    api.get<PublicCompanyDirectoryResponse>('/v1/public/companies', ...request);

export const loadPublicCompany = (slug: string, ...request: [options?: RequestOptions]) =>
    api.get<PublicCompanyResponse>(`/v1/public/companies/${slug}`, ...request);

export const saveCompany = (input: CompanyProfileChanges, options?: RequestOptions) =>
    employerApi.patch<EmployerCompanyResponse>('/company', input, options);

export const updateCompanyMember = (memberId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/team/${memberId}`, ...request);

export const uploadVerificationDocument = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(path, ...request);

export const uploadCompanyImage = (input: FormData, options?: RequestOptions) =>
    employerApi.post<CompanyMediaResponse>('/company/media', input, options);

export const removeCompanyImage = (id: string, options?: RequestOptions) =>
    employerApi.delete(`/company/media/${encodeURIComponent(id)}`, options);

export const acceptCompanyInvitation = (token: string) =>
    employerApi.post<CompanyMemberResponse>('/team/invitations/accept', { token });

export const revokeCompanyInvitation = (id: number, options?: RequestOptions) =>
    employerApi.delete(`/team/invitations/${id}`, options);

export const transferCompanyOwnership = (memberId: number, options?: RequestOptions) =>
    employerApi.post('/team/ownership', { member_id: memberId, confirmed: true }, options);

export const previewCompanyInvitation = (token: string, options?: RequestOptions) =>
    employerApi.post<CompanyInvitationPreviewResponse>('/team/invitations/preview', { token }, options);

export const loadTeamDepartments = (options?: RequestOptions) =>
    employerApi.get<CompanyTeamDepartmentPage>('/team/departments', options);

export const listCompanyDocuments = (options?: RequestOptions) =>
    employerApi.get('/company/documents', options);
export const createCompanyDocument = (payload: FormData, options?: RequestOptions) =>
    employerApi.post('/company/documents', payload, options);
export const updateCompanyDocument = (id: number, payload: unknown, options?: RequestOptions) =>
    employerApi.patch(`/company/documents/${id}`, payload, options);
export const removeCompanyDocument = (id: number, options?: RequestOptions) =>
    employerApi.delete(`/company/documents/${id}`, options);
