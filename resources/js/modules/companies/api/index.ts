import * as apiRoutes from '@/generated/apiRoutes';
import type {
    CompanyDocumentChange, CompanyDocumentPage, CompanyInvitationIssuedResponse, CompanyInvitationPreviewResponse,
    CompanyInvitationRequest, CompanyManagedDocumentResponse, CompanyMediaResponse, CompanyMemberResponse, CompanyProfileChanges,
    CompanyTeamDepartmentPage, EmployerCompanyResponse, PageLinks, PageMeta, PublicCompanyDirectoryResponse, PublicCompanyResponse,
} from '@/types/openapi.generated';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

type WorkspaceCompany = { id: number; name: string; abilities: string[]; can_create_jobs: boolean };
type WorkspaceCompanies = { data: WorkspaceCompany[]; default_company_id: number | null };

export const createCompany = (...request: [input?: unknown, options?: RequestOptions]) =>
    api.post(apiRoutes.legacyCompaniesStore(), ...request);

export const inviteCompanyMember = (input: CompanyInvitationRequest, options?: RequestOptions) =>
    employerApi.post<CompanyInvitationIssuedResponse>(apiRoutes.audienceEmployerTeamStore(), input, options);

export const listCompanyMemberships = (...request: [options?: RequestOptions]) =>
    employerApi.get<WorkspaceCompanies>(apiRoutes.audienceEmployerCompanies(), ...request);

export const listEligibleTeam = (options?: RequestOptions) =>
    employerApi.get<{ data: { id: number; name: string }[]; meta: PageMeta; links: PageLinks }>(apiRoutes.audienceEmployerTeamEligible(), options);

export const listPublicCompanies = (...request: [options?: RequestOptions]) =>
    api.get<PublicCompanyDirectoryResponse>(apiRoutes.audiencePublicCompaniesIndex(), ...request);

export const loadPublicCompany = (slug: string, ...request: [options?: RequestOptions]) =>
    api.get<PublicCompanyResponse>(apiRoutes.audiencePublicCompaniesShow(slug), ...request);

export const saveCompany = (input: CompanyProfileChanges, options?: RequestOptions) =>
    employerApi.patch<EmployerCompanyResponse>(apiRoutes.audienceEmployerCompanyUpdate(), input, options);

export const updateCompanyMember = (memberId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(apiRoutes.audienceEmployerTeamUpdate(memberId), ...request);

export const uploadVerificationDocument = (path: `/${string}`, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(path, ...request);

export const uploadCompanyImage = (input: FormData, options?: RequestOptions) =>
    employerApi.post<CompanyMediaResponse>(apiRoutes.audienceEmployerCompanyMediaStore(), input, options);

export const removeCompanyImage = (id: string, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerCompanyMediaDestroy(id), options);

export const acceptCompanyInvitation = (token: string) =>
    employerApi.post<CompanyMemberResponse>(apiRoutes.audienceEmployerTeamInvitationsAccept(), { token });

export const revokeCompanyInvitation = (id: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerTeamInvitationsRevoke(id), options);

export const transferCompanyOwnership = (memberId: number, options?: RequestOptions) =>
    employerApi.post(apiRoutes.audienceEmployerTeamOwnership(), { member_id: memberId, confirmed: true }, options);

export const previewCompanyInvitation = (token: string, options?: RequestOptions) =>
    employerApi.post<CompanyInvitationPreviewResponse>(apiRoutes.audienceEmployerTeamInvitationsPreview(), { token }, options);

export const loadTeamDepartments = (options?: RequestOptions) =>
    employerApi.get<CompanyTeamDepartmentPage>(apiRoutes.audienceEmployerTeamDepartments(), options);

export const listCompanyDocuments = (options?: RequestOptions) =>
    employerApi.get<CompanyDocumentPage>(apiRoutes.audienceEmployerCompanyDocumentsIndex(), options);
export const createCompanyDocument = (payload: FormData, options?: RequestOptions) =>
    employerApi.post<CompanyManagedDocumentResponse>(apiRoutes.audienceEmployerCompanyDocumentsStore(), payload, options);
export const updateCompanyDocument = (id: number, payload: CompanyDocumentChange, options?: RequestOptions) =>
    employerApi.patch<CompanyManagedDocumentResponse>(apiRoutes.audienceEmployerCompanyDocumentsUpdate(id), payload, options);
export const removeCompanyDocument = (id: number, options?: RequestOptions) =>
    employerApi.delete(apiRoutes.audienceEmployerCompanyDocumentsDestroy(id), options);
