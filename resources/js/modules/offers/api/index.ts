import type { CandidateOfferInboxResponse, CandidateOfferPage, CandidateOfferResponse, EmployerOfferResponse } from '@/types/openapi.generated';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { OfferAction, OfferResponse } from '@/generated/enums';

export const offerCollection = (applicationId: string | number) => `/applications/${applicationId}/offers` as const;

export const answerOffer = (applicationId: string | number, offerId: string | number, ...request: [input: { response: OfferResponse }, options?: RequestOptions]) =>
    candidateApi.post<CandidateOfferResponse>(`${offerCollection(applicationId)}/${offerId}/response`, ...request);

export const changeOfferStatus = (applicationId: string | number, offerId: string | number, ...request: [input: { action: OfferAction; revision: number }, options?: RequestOptions]) =>
    employerApi.post<EmployerOfferResponse>(`${offerCollection(applicationId)}/${offerId}/actions`, ...request);

export const createOffer = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post<EmployerOfferResponse>(offerCollection(applicationId), ...request);

export const listCandidateOffers = (applicationId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateOfferPage>(offerCollection(applicationId), ...request);

export const listOfferInbox = (params: { page: number; offer_id?: string }) =>
    candidateApi.get<CandidateOfferInboxResponse>('/offers', { params });

export const updateOffer = (applicationId: string | number, offerId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch<EmployerOfferResponse>(`${offerCollection(applicationId)}/${offerId}`, ...request);
