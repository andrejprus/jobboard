import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const spec = JSON.parse(readFileSync(new URL('../../resources/contracts/openapi.json', import.meta.url), 'utf8'));
const target = fileURLToPath(new URL('../../resources/js/types/openapi.generated.ts', import.meta.url));
const pending = new Set([
    'TaxonomyEntryResponse', 'TaxonomyEntryPage', 'OccupationPathPage', 'AdminTaxonomyPage', 'AdminTaxonomyQualityResponse', 'AdminTaxonomyContextResponse', 'AdminOccupationMergeResponse', 'AdminOccupationMergeInput', 'AdminTaxonomyReleaseResponse', 'AdminTaxonomyImportInput',
    'RecruitmentDocumentPage', 'RecruitmentDocumentUpdate', 'RecruitmentDocumentResponse',
    'ProfessionSuggestionInput', 'ProfessionReviewInput', 'ProfessionSuggestionResponse', 'ProfessionSuggestionPage',
    'AdminOccupationAliasInput', 'AdminOccupationAliasUpdate', 'AdminOccupationAliasResponse', 'AdminOccupationAliasPage',
    'AdminOccupationLinksInput', 'AdminOccupationLinksResponse', 'AdminReferencePage',
    'AccountResponse', 'RegistrationResponse', 'SignInOption', 'SignInOptionsResponse', 'AdminApplicationDetailResponse', 'AdminDashboardResponse', 'AdminUserExportInput', 'ApplicationSubmissionResponse', 'CandidateApplicationDetailResponse', 'CandidateApplicationPage', 'CandidateApplicationResponse',
    'CandidatePrivacyChanges', 'CandidatePrivacyResponse',
    'PlatformSettingsChanges', 'PlatformSettingsResponse', 'PublicPlatformSettingsResponse', 'SystemDatasetStatusResponse', 'PlatformQualityResponse',
    'SystemDatasetSyncRequest', 'SystemDatasetSyncResponse', 'PlatformThemeDraftRequest', 'PlatformThemePublishRequest', 'PlatformThemeResponse', 'PlatformThemeRestoreRequest', 'JobDetailSectionLayout', 'JobDetailSectionsResponse', 'PublicJobDetailSectionsResponse',
    'WorkExperienceInput', 'ResumeDraftPreview',
    'CandidateActivityStatsResponse', 'CandidateDashboardResponse', 'CandidateJobSearchPage', 'CandidateOfferInboxResponse', 'CandidateOfferPage', 'CandidateOfferResponse', 'CandidatePrivateProfileResponse', 'CandidateProfileEntryPage', 'CandidateProfileEntryResponse', 'CandidateResumePage', 'CandidateResumeResponse', 'CandidateWorkPreferencesResponse', 'EmployerApplicationResponse', 'ResumeAccessHistoryResponse', 'ResumeMetadata', 'WorkExperienceOrderRequest', 'WorkExperienceOrderResponse',
    'ContactMessagePage', 'ContactMessageRequest', 'ContactMessageResponse', 'ContactReceiptResponse',
    'RenameSavedSearchInput', 'RenameCandidateSearchInput',
    'CompanyDocumentChange', 'CompanyDocumentPage', 'CompanyManagedDocumentResponse',
    'CompanyInvitationIssuedResponse', 'CompanyInvitationPreviewResponse', 'CompanyInvitationRequest', 'CompanyMemberResponse', 'CompanyTeamDepartmentPage', 'CompanyMediaResponse', 'CompanyProfileChanges', 'EmployerCompanyResponse', 'BulkJobActionRequest', 'BulkJobActionResponse', 'EmployerJobManagementPage', 'EmployerJobResponse', 'JobRecruitmentChanges', 'JobRecruitmentResponse', 'EmployerOfferResponse', 'JobCardStatesResponse', 'JobEditorDraftResponse',
    'JobEditorFormInput', 'EmployerAddCandidateSearchListMembers', 'EmployerCandidateSearchListResponse', 'EmployerCreateCandidateSearchList',
    'EmployerFavoriteCandidatesPage', 'LinkResumeAlertRequest', 'EmployerSavedSearchRequest', 'EmployerSavedSearchResponse',
    'EmployerCandidateSearchPage', 'EmployerCandidateDetailResponse', 'EmployerCandidateInvitationJobPage', 'EmployerCandidateInvitationRequest',
    'EmployerCandidateInvitationResponse', 'EmployerStartCandidateConversationRequest', 'EmployerStartCandidateConversationResponse', 'ChatHistoryResponse',
    'OnboardingResponse', 'OnboardingUpdate', 'JobDiscoveryNode', 'JobDiscoveryResponse', 'OccupationRecommendationsResponse', 'PublicCompanyDirectoryResponse', 'PublicCompanyResponse', 'PublicHomeResponse', 'PublicJobPage', 'PublicReferencePage', 'SavedJobSearchPage', 'SavedJobSearchResponse', 'SimilarJobsResponse', 'TwoFactorResponse',
    'CandidateNotificationPage', 'EmployerNotificationPage', 'ReadNotificationResponse', 'NotificationPreferencesResponse', 'NotificationPreferencesChanges',
    'RecruitmentPipelineResponse', 'RecruitmentPipelineStagesResponse', 'RecruitmentPipelineStagesInput', 'EmployerApplicationDetailResponse',
    'ScheduleInterviewInput', 'UpdateInterviewInput', 'EmployerInterviewResponse', 'EmployerInterviewPage', 'InterviewCalendarResponse',
    'InterviewHistoryPage', 'InterviewResponseInput', 'CandidateInterviewResponse', 'CandidateInterviewPage',
    'EmployerApplicationPage',
    'MachineTranslationPreviewInput', 'MachineTranslationProvidersResponse', 'MachineTranslationTaskPage', 'MachineTranslationTaskResponse',
    'TranslationAuditResponse', 'TranslationProviderSettingsInput', 'TranslationProviderSettingsResponse', 'PlatformContentDraftInput',
    'DictionaryTranslationDraftInput', 'DictionaryTranslationTransitionInput', 'DictionaryTranslationOptionsResponse',
    'DictionaryTranslationPage', 'DictionaryTranslationResponse', 'DictionaryTranslationHistoryPage', 'TranslationMemorySearchResponse', 'TranslationMemorySearchInput',
    'PlatformContentRevisionPage', 'PlatformContentRevisionResponse', 'PlatformContentTransitionInput', 'PublishedLegalContentResponse',
]);
const aliases = [];

function typeFor(schema, indentation = '') {
    if (schema.$ref) {
        const name = schema.$ref.split('/').at(-1);
        pending.add(name);
        return name;
    }
    if (schema.anyOf || schema.oneOf) {
        return (schema.anyOf ?? schema.oneOf).map((schema) => typeFor(schema, indentation)).join(' | ');
    }
    if (schema.allOf) return schema.allOf.map((item) => typeFor(item, indentation)).join(' & ');
    if (schema.enum) return schema.enum.map((value) => JSON.stringify(value)).join(' | ');
    if (Array.isArray(schema.type)) return schema.type.map((type) => typeFor({ ...schema, type }, indentation)).join(' | ');
    switch (schema.type) {
        case 'integer':
        case 'number':
            return 'number';
        case 'boolean':
        case 'string':
        case 'null':
            return schema.type;
        case 'array':
            return `Array<${schema.items ? typeFor(schema.items, indentation) : 'unknown'}>`;
        case 'object': {
            if (!schema.properties) return `Record<string, ${schema.additionalProperties && typeof schema.additionalProperties === 'object' ? typeFor(schema.additionalProperties, indentation) : 'unknown'}>`;
            const padding = indentation + '    ';
            const properties = Object.entries(schema.properties).map(([field, item]) =>
                `${padding}${JSON.stringify(field)}${schema.required?.includes(field) ? '' : '?'}: ${typeFor(item, padding)};`);
            return `{\n${properties.join('\n')}\n${indentation}}`;
        }
        default:
            throw new Error(`Unhandled OpenAPI schema: ${JSON.stringify(schema)}`);
    }
}

for (const name of pending) {
    const schema = spec.components.schemas[name];
    if (!schema) throw new Error(`OpenAPI schema missing: ${name}`);
    aliases.push(`export type ${name} = ${typeFor(schema)};`);
}
const output = '// Сгенерировано из resources/contracts/openapi.json. Команда npm run api:types.\n\n' + aliases.sort().join('\n\n') + '\n';
if (process.argv.includes('--check')) {
    if (readFileSync(target, 'utf8') !== output) throw new Error('Выполните npm run api:types после изменения OpenAPI.');
    console.log('OPENAPI TYPES VERIFIED');
} else {
    writeFileSync(target, output);
}
