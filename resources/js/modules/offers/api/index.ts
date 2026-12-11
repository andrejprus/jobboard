import * as apiRoutes from '@/generated/apiRoutes';
import type { CandidateOfferInboxResponse, CandidateOfferPage, CandidateOfferResponse, EmployerOfferResponse } from '@/types/openapi.generated';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { OfferAction, OfferResponse } from '@/generated/enums';

export const offerCollection = apiRoutes.audienceEmployerApplicationsOffersIndex;

export const answerOffer = (applicationId: string | number, offerId: string | number, ...request: [input: { response: OfferResponse }, options?: RequestOptions]) =>
    candidateApi.post<CandidateOfferResponse>(apiRoutes.audienceCandidateApplicationsOffersRespond(applicationId, offerId), ...request);

export const changeOfferStatus = (applicationId: string | number, offerId: string | number, ...request: [input: { action: OfferAction; revision: number }, options?: RequestOptions]) =>
    employerApi.post<EmployerOfferResponse>(apiRoutes.audienceEmployerApplicationsOffersAction(applicationId, offerId), ...request);

export const createOffer = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post<EmployerOfferResponse>(apiRoutes.audienceEmployerApplicationsOffersStore(applicationId), ...request);

export const listCandidateOffers = (applicationId: string | number, ...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateOfferPage>(apiRoutes.audienceCandidateApplicationsOffersIndex(applicationId), ...request);

export const listOfferInbox = (params: { page: number; offer_id?: string }) =>
    candidateApi.get<CandidateOfferInboxResponse>(apiRoutes.audienceCandidateOffersIndex(), { params });

export const updateOffer = (applicationId: string | number, offerId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch<EmployerOfferResponse>(apiRoutes.audienceEmployerApplicationsOffersUpdate(applicationId, offerId), ...request);
