<?php

use App\Actions\TranslationManagement\PlanMachineTranslation;
use App\Data\Applications\ApplicationSubmission;
use App\Enums\Applications\CandidateApplicationStatus;
use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Enums\CandidateProfiles\RemoteWorkPreference;
use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Companies\CompanySize;
use App\Enums\CompanyTeams\CompanyInvitationStatus;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\ContentManagement\ContactMessageCategory;
use App\Enums\Identity\DeviceTokenAbility;
use App\Enums\Identity\OnboardingOperation;
use App\Enums\Identity\OnboardingStep;
use App\Enums\Identity\OnboardingStepState;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewResponse;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Interviews\InterviewType;
use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\Jobs\JobCommand;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\ScreeningQuestionType;
use App\Enums\Localization\PublicEnumGroup;
use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Enums\Notifications\DigestFrequency;
use App\Enums\Resumes\ResumeFormat;
use App\Enums\Resumes\ResumeTemplate;
use App\Enums\Resumes\ResumeVisibility;
use App\Enums\Settings\ProfileAudience;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTaskSelection;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Middleware\Api\ConditionalPublicResponse;
use App\Http\Middleware\Identity\RequireBrowserSession;
use App\Http\Middleware\Identity\RequireDeviceToken;
use App\Http\Responses\ApiContract;
use App\Models\Settings\PlatformSetting;
use App\Models\Skills\SkillSynonym;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Services\Resumes\ResumeDocument;
use App\Services\Settings\CandidateVisibility;
use App\Services\TranslationManagement\DictionaryTranslationCatalog;
use App\Services\TranslationManagement\Providers\ProviderCredentialStore;
use App\Services\TranslationManagement\TranslationExchange;
use App\Support\CandidateProfiles\WorkAchievements;
use App\Support\Settings\FieldActionSettings;
use App\Support\Settings\JobFieldActions;
use App\Support\Settings\PlatformUiSettings;
use App\Support\Settings\ProfessionalProfileForm;
use App\Support\Settings\PublicHeaderNavigation;
use Dedoc\Scramble\Support\EnumTransformer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route as Router;

$check = require __DIR__.'/check-mode.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$core = json_decode(file_get_contents(base_path('resources/contracts/core.json')), true, flags: JSON_THROW_ON_ERROR);
$queryFilters = require __DIR__.'/query-parameters.php';

function reference(string $kind, string $name): array
{
    return ['$ref' => "#/components/{$kind}/{$name}"];
}

/** @param class-string<BackedEnum> $class @param list<BackedEnum> $only */
function enumSchema(string $class, array $only = []): array
{
    return (new EnumTransformer($class))->only($only)->transform()->toArray();
}

function schema(mixed $type): array
{
    if (is_string($type)) {
        $parts = explode('|', $type);
        if (count($parts) > 1) {
            return ['anyOf' => array_map('schema', $parts)];
        }

        return str_starts_with($type, '@') ? reference('schemas', substr($type, 1)) : ['type' => $type];
    }
    if (array_is_list($type)) {
        return ['type' => 'array', 'items' => schema($type[0]), ...(isset($type[1]) ? ['maxItems' => $type[1]] : [])];
    }

    $properties = $required = [];
    foreach ($type as $key => $property) {
        if ($key === '$extends') {
            continue;
        }
        $name = rtrim($key, '?');
        $properties[$name] = schema($property);
        if ($name === $key) {
            $required[] = $name;
        }
    }

    $definition = ['type' => 'object', 'properties' => $properties, 'required' => $required];

    return isset($type['$extends']) ? ['allOf' => [reference('schemas', $type['$extends']), $definition]] : $definition;
}

function requestParameter(string $in, string $name, array $schema): array
{
    return [
        'name' => $name, 'in' => $in, 'required' => $in === 'path', 'schema' => $schema,
        ...(($schema['type'] ?? null) === 'array' && $name === 'skills' ? ['explode' => false] : []),
    ];
}

function jsonMedia(array $schema): array
{
    return ['schema' => $schema];
}

$rateHeaders = array_fill_keys(['X-RateLimit-Limit', 'X-RateLimit-Remaining'], ['schema' => ['type' => 'integer']]);
$headers = [
    'X-Request-ID' => ['description' => 'Идентификатор запроса для сопоставления с журналом.', 'schema' => ['type' => 'string']],
    'X-API-Version' => ['schema' => ['type' => 'string', 'const' => '1']],
    ...$rateHeaders,
];
$errorBody = [
    'application/json' => jsonMedia(['type' => 'object', 'required' => ['message'], 'properties' => [
        'message' => ['type' => 'string'], 'errors' => ['type' => 'object'],
    ]]),
    ApiContract::MEDIA_TYPE => jsonMedia(reference('schemas', 'ErrorEnvelope')),
];
$errorHeaders = [...$headers, 'X-Error-Code' => ['schema' => ['type' => 'string']]];
$responses = [];
foreach ([401 => 'Требуется вход.', 403 => 'Доступ запрещён.', 404 => 'Ресурс не найден.',
    409 => 'Конфликт с текущим состоянием.', 410 => 'Приглашение больше недоступно.', 419 => 'Проверка CSRF не пройдена.',
    422 => 'Ошибка проверки данных.', 429 => 'Исчерпана квота запросов.', 500 => 'Ошибка сервера.'] as $status => $description) {
    $responses["Response{$status}"] = ['description' => $description, 'headers' => $status === 429
        ? [...$errorHeaders, 'Retry-After' => ['schema' => ['type' => 'integer']]]
        : $errorHeaders, 'content' => $errorBody];
}
$responses['Response204'] = ['description' => 'Операция выполнена. Тело ответа отсутствует.', 'headers' => $headers];
$responses['Response304'] = ['description' => 'Выбранное представление не изменилось.', 'headers' => [
    ...$headers, 'ETag' => ['schema' => ['type' => 'string']], 'Vary' => ['schema' => ['type' => 'string']],
]];
$responses['Success'] = ['description' => 'Операция выполнена.', 'headers' => $headers, 'content' => [
    'application/json' => ['schema' => (object) []],
    ApiContract::MEDIA_TYPE => jsonMedia(reference('schemas', 'SuccessEnvelope')),
]];
$responses['BinaryDownload'] = ['description' => 'Файл или поток данных.', 'headers' => $headers, 'content' => [
    'application/octet-stream' => ['schema' => ['type' => 'string', 'format' => 'binary']],
]];

$schemas = array_map('schema', $core['schemas']);
$schemas['AdminUserExportInput']['properties']['justification'] += ['minLength' => 10, 'maxLength' => 500];
$schemas['AdminUserExportInput']['properties']['ids'] += ['minItems' => 1, 'uniqueItems' => true];
$schemas['AdminUserExportInput']['properties']['ids']['items']['minimum'] = 1;
$platformUiDefaults = PlatformUiSettings::values();
foreach ($platformUiDefaults as $key => $default) {
    $schemas['PlatformUiPreferences']['properties'][$key]['default'] = $default;
}
foreach (PlatformUiSettings::OPTIONS as $key => $options) {
    $schemas['PlatformUiPreferences']['properties'][$key]['enum'] = $options;
    $schemas['PlatformSettingsChanges']['properties'][$key]['enum'] = $options;
}
$schemas['PlatformSettingsChanges']['properties']['maintenance_banner']['anyOf'][0]['maxLength'] = 500;
$schemas['PlatformSettingsChanges']['properties']['revision']['pattern'] = '^[a-f0-9]{64}$';
$fieldActions = FieldActionSettings::appearance();
foreach ([
    'CandidateFieldActionOverride' => ProfessionalProfileForm::fields(),
    'JobFieldActionOverride' => JobFieldActions::allowed()['hide_clear'],
] as $name => $fields) {
    $schemas[$name]['additionalProperties'] = false;
    $schemas[$name]['minProperties'] = 2;
    $schemas[$name]['properties']['field']['enum'] = $fields;
    foreach (FieldActionSettings::overrideOptions() as $option => $values) {
        $schemas[$name]['properties'][$option]['enum'] = $values;
    }
}
foreach (['CandidateFieldActions', 'CandidateFieldActionChanges', 'JobFieldActions', 'JobFieldActionChanges'] as $name) {
    $schemas[$name]['additionalProperties'] = false;
    $schemas[$name]['properties']['variant']['enum'] = $fieldActions['variants'];
    $schemas[$name]['properties']['clear_icon']['enum'] = $fieldActions['clear_icons'];
    foreach (['hide_clear', 'enable_copy'] as $option) {
        $schemas[$name]['properties'][$option]['uniqueItems'] = true;
    }
}
foreach (['JobFieldActions', 'JobFieldActionChanges'] as $name) {
    foreach (JobFieldActions::allowed() as $option => $fields) {
        $schemas[$name]['properties'][$option]['items']['enum'] = $fields;
        $schemas[$name]['properties'][$option]['maxItems'] = count($fields);
        $schemas[$name]['properties'][$option]['uniqueItems'] = true;
    }
}
$schemas['CandidateProfessionalField']['properties']['actionVariant']['enum'] = $fieldActions['variants'];
$schemas['CandidateProfessionalField']['properties']['clearIcon']['enum'] = $fieldActions['clear_icons'];
$schemas['CandidateProfessionalField']['properties']['clearTooltip']['enum'] = $fieldActions['clear_tooltips'];
$navCodes = PublicHeaderNavigation::codes();
$headerOrder = [
    'type' => 'array',
    'items' => ['type' => 'string', 'enum' => $navCodes],
    'minItems' => count($navCodes),
    'maxItems' => count($navCodes),
    'uniqueItems' => true,
    'default' => $navCodes,
];
$schemas['PlatformSettingsChanges']['properties']['public_header_order'] = $headerOrder;
$schemas['PublicPlatformSettings']['allOf'][1]['properties']['public_header_order'] = $headerOrder;
$schemas['PublicHeaderIcons']['additionalProperties'] = false;
foreach (PublicHeaderNavigation::icons() as $key => $default) {
    $schemas['PublicHeaderIcons']['properties'][$key]['default'] = $default;
    $schemas['PublicHeaderIcons']['properties'][$key]['maxLength'] = 100;
}
$schemas['PlatformSettingsChanges']['properties']['ui_brand_icon']['maxLength'] = 100;
$schemas['ReferenceChanges']['properties']['icon_code']['anyOf'][0]['maxLength'] = 100;
$schemas['PlatformSettingsChanges']['propertyNames'] = ['anyOf' => [
    ['not' => ['pattern' => '^ui_']], ['enum' => array_keys($platformUiDefaults)],
]];
$schemas['JobEditorFormInput']['allOf'][1]['properties']['work_mode'] = enumSchema(JobWorkMode::class);
$schemas['JobEditorConditions']['properties']['application_deadline']['description'] = 'Крайний срок подачи отклика в ISO 8601 со смещением или Z. Прежняя дата YYYY-MM-DD действует до конца дня.';
$schemas['JobEditorConditions']['properties']['weekly_hours']['description'] = 'Число часов больше 0 и до 168 включительно.';
foreach (['experience_min', 'experience_max'] as $field) {
    $schemas['JobEditorForm']['properties'][$field]['description'] = 'При записи принимаются только целые годы от 0 до 60. В старых записях может возвращаться дробное значение.';
}
$schemas['NotificationPreferencesResponse']['properties']['data']['properties']['search_digest'] = enumSchema(DigestFrequency::class);
$schemas['NotificationPreferencesChanges']['properties']['search_digest'] = enumSchema(DigestFrequency::class);
$publicEnumGroup = enumSchema(PublicEnumGroup::class);
$schemas['PublicEnumGroupName']['properties']['group'] = $publicEnumGroup;
$schemas['PublicEnumGroup']['properties']['group'] = $publicEnumGroup;
$translationStatus = enumSchema(TranslationStatus::class);
$translationSource = enumSchema(TranslationSource::class);
$onboardingStep = enumSchema(OnboardingStep::class);
$schemas['OnboardingResponse']['properties']['data']['properties']['current_step'] = ['anyOf' => [$onboardingStep, ['type' => 'null']]];
$schemas['OnboardingResponse']['properties']['data']['properties']['steps']['items']['properties']['id'] = $onboardingStep;
$schemas['OnboardingResponse']['properties']['data']['properties']['steps']['items']['properties']['status'] = enumSchema(OnboardingStepState::class);
$schemas['ApplicantScheduledInterview']['properties']['status'] = enumSchema(InterviewStatus::class);
$schemas['ApplicantScheduledInterview']['properties']['format'] = enumSchema(InterviewFormat::class);
foreach (['interview_type' => InterviewType::class, 'format' => InterviewFormat::class,
    'status' => InterviewStatus::class] as $field => $enum) {
    $schemas['Interview']['properties'][$field] = enumSchema($enum);
    if ($field !== 'status') {
        $schemas['InterviewScheduleInput']['properties'][$field] = enumSchema($enum);
    }
}
$schemas['InterviewResponseInput']['properties']['status'] = enumSchema(InterviewResponse::class);
$schemas['RecruitmentDocument']['properties']['purpose'] = enumSchema(DocumentPurpose::class);
$schemas['RecruitmentDocumentMeta']['properties']['purposes']['items'] = enumSchema(DocumentPurpose::class);
$schemas['OnboardingUpdate']['properties']['operation'] = enumSchema(OnboardingOperation::class);
$schemas['OnboardingUpdate']['properties']['step'] = $onboardingStep;
$schemas['OnboardingUpdate']['properties']['version']['minimum'] = 0;
foreach (['AdminOccupationAlias', 'AdminOccupationAliasInput', 'AdminOccupationAliasUpdate'] as $name) {
    $schemas[$name]['properties']['kind'] = enumSchema(OccupationAliasKind::class);
}
$discoveryKind = enumSchema(JobDiscoveryKind::class);
$discoveryRoot = enumSchema(JobDiscoveryKind::class, [JobDiscoveryKind::Categories, JobDiscoveryKind::Countries]);
$schemas['JobDiscoveryNode']['properties']['kind'] = $discoveryKind;
$schemas['JobDiscoveryResponse']['properties']['data']['properties']['kind'] = $discoveryKind;
$schemas['JobDiscoveryResponse']['properties']['data']['properties']['root'] = $discoveryRoot;
$schemas['JobDiscoveryResponse']['properties']['data']['properties']['children_kind'] = ['anyOf' => [$discoveryKind, ['type' => 'null']]];
$schemas['TranslationEntry']['properties']['domain'] = enumSchema(TranslationDomain::class);
$schemas['TranslationEntry']['properties']['status'] = $translationStatus;
$schemas['TranslationEntry']['properties']['source'] = ['anyOf' => [$translationSource, ['type' => 'null']]];
$schemas['TranslationEntry']['properties']['message_format']['enum'] = ['plain_text', 'laravel_message', 'laravel_plural', 'vue_message'];
$schemas['TranslationEntry']['properties']['reference_status']['enum'] = ['static', 'dynamic', 'unknown'];
$schemas['PublicTranslationsResponse']['properties']['data']['properties']['plural_locales'] += [
    'additionalProperties' => ['type' => 'string'],
    'description' => 'Локаль грамматики для унаследованной строки с формами множественного числа. Ключи совпадают с entries.',
];
$schemas['DictionaryTranslationKind']['properties']['id']['enum'] = DictionaryTranslationCatalog::kinds();
$schemas['DictionaryTranslationKind']['properties']['fields']['items'] = enumSchema(DictionaryTranslationField::class);
$schemas['DictionaryTranslationRow']['allOf'][1]['properties']['domain'] = enumSchema(TranslationDomain::class, [TranslationDomain::Dictionaries]);
$schemas['DictionaryTranslationRevision']['properties']['status'] = $translationStatus;
$schemas['DictionaryTranslationRevision']['properties']['previous_status'] = $translationStatus;
$schemas['DictionaryTranslationRevision']['properties']['source'] = $translationSource;
$schemas['DictionaryTranslationDraftInput']['properties']['text']['maxLength'] = DictionaryTranslationField::Description->textLimit();
$schemas['TranslationMemorySearchInput']['properties']['domain'] = ['anyOf' => [enumSchema(TranslationDomain::class), ['type' => 'null']]];
$schemas['TranslationMemoryMatch']['properties']['domain'] = enumSchema(TranslationDomain::class);
$schemas['TranslationMemoryMatch']['properties']['match']['enum'] = ['exact', 'similar'];
$schemas['TranslationMemoryMatch']['properties']['score'] += ['minimum' => 1, 'maximum' => 100];
$schemas['TranslationUsageLocation']['properties']['kind']['enum'] = ['static', 'group', 'dynamic'];
$schemas['TranslationAuditDomain']['properties']['domain'] = enumSchema(TranslationDomain::class);
$schemas['MachineTranslationProvider']['properties']['id'] = enumSchema(TranslationProvider::class);
$schemas['MachineTranslationTask']['properties']['provider'] = enumSchema(TranslationProvider::class);
$schemas['MachineTranslationTask']['properties']['selection'] = enumSchema(TranslationTaskSelection::class);
$schemas['MachineTranslationTask']['properties']['status'] = enumSchema(TranslationTaskStatus::class);
$schemas['MachineTranslationPreviewInput']['properties']['provider'] = enumSchema(TranslationProvider::class);
$schemas['MachineTranslationPreviewInput']['properties']['selection'] = enumSchema(TranslationTaskSelection::class);
$machineDomains = array_values(array_filter(TranslationDomain::cases(), static fn ($domain) => $domain !== TranslationDomain::Dictionaries));
$schemas['MachineTranslationPreviewInput']['properties']['domain'] = ['anyOf' => [enumSchema(TranslationDomain::class, $machineDomains), ['type' => 'null']]];
$schemas['MachineTranslationPreviewInput']['properties']['keys'] += ['minItems' => 1, 'uniqueItems' => true];
$schemas['MachineTranslationPreviewInput']['properties']['keys']['maxItems'] = PlanMachineTranslation::MAX_KEYS;
$schemas['MachineTranslationPreviewInput']['if'] = ['properties' => ['selection' => ['const' => TranslationTaskSelection::Selected->value]]];
$schemas['MachineTranslationPreviewInput']['then'] = ['required' => ['keys']];
$schemas['MachineTranslationPreviewInput']['else'] = ['not' => ['required' => ['keys']]];
$schemas['TranslationProviderSettingsInput']['properties']['password'] += ['maxLength' => ProviderCredentialStore::MAX_KEY_LENGTH, 'writeOnly' => true];
$schemas['TranslationProviderSettingsResponse']['properties']['data']['properties']['provider'] = enumSchema(TranslationProvider::class, [TranslationProvider::DeepL]);
$schemas['PlatformContentRevision']['properties']['status'] = $translationStatus;
$translationRevision = &$schemas['TranslationRevisionResponse']['properties']['data']['properties'];
$translationRevision['status'] = $translationStatus;
$translationRevision['previous_status'] = $translationStatus;
$translationRevision['source'] = $translationSource;
unset($translationRevision);
foreach (['PublicJob', 'EmployerJob'] as $name) {
    if (isset($schemas[$name]['properties']['status'])) {
        $schemas[$name]['properties']['status'] = enumSchema(JobStatus::class);
    }
}
$schemas['ContactMessageRequest']['properties']['name']['maxLength'] = 150;
$schemas['ContactMessageRequest']['properties']['email'] += ['format' => 'email', 'maxLength' => 254];
$schemas['ContactMessageRequest']['properties']['message']['maxLength'] = 10000;
$schemas['ContactMessageRequest']['properties']['subject'] += ['maxLength' => 200];
$schemas['ContactMessageRequest']['properties']['form_version']['const'] = 2;
$schemas['ContactMessageRequest']['properties']['privacy_accepted']['const'] = true;
$schemas['ContactMessageRequest']['properties']['category'] = enumSchema(ContactMessageCategory::class);
$schemas['ContactMessageRequest']['if'] = ['anyOf' => array_map(static fn (string $field): array => ['required' => [$field]],
    ['form_version', 'category', 'subject', 'privacy_accepted'])];
$schemas['ContactMessageRequest']['then'] = ['required' => ['category', 'subject', 'privacy_accepted'], 'properties' => ['message' => ['minLength' => 10]]];
$schemas['ContactMessageRequest']['else'] = ['properties' => ['name' => ['maxLength' => 120], 'message' => ['maxLength' => 4000]]];
$schemas['ContactMessage']['properties']['category'] = ['anyOf' => [$schemas['ContactMessageRequest']['properties']['category'], ['type' => 'null']]];
$schemas['ContactReceiptResponse']['properties']['data']['properties']['received']['const'] = true;
foreach (['created_at', 'resolved_at'] as $timestamp) {
    $schemas['ContactMessage']['properties'][$timestamp]['anyOf'][0]['format'] = 'date-time';
}
$schemas['CompanyInvitationToken']['properties']['token'] += ['pattern' => '^[0-9a-f]{64}$', 'writeOnly' => true];
$schemas['CompanyInvitation']['properties']['status'] = enumSchema(CompanyInvitationStatus::class);
$companySize = ['anyOf' => [enumSchema(CompanySize::class), ['type' => 'null']]];
$schemas['CompanyProfileChanges']['properties']['company_size'] = $companySize;
$schemas['PublicCompanyProfile']['properties']['company_size'] = $companySize;
$teamRoles = enumSchema(TeamMemberRole::class);
$delegableTeamRoles = enumSchema(TeamMemberRole::class, TeamMemberRole::delegable());
$companyPermission = enumSchema(CompanyPermission::class);
$schemas['CompanyMember']['properties']['role'] = $teamRoles;
$schemas['CompanyInvitation']['properties']['role'] = $delegableTeamRoles;
$schemas['CompanyMemberChanges']['properties']['role'] = $delegableTeamRoles;
$schemas['CompanyMemberChanges']['properties']['permissions']['items'] = $companyPermission;
$schemas['CompanyOwnershipTransfer']['properties']['confirmed']['const'] = true;
$schemas['BulkJobActionRequest']['properties']['job_ids'] += ['minItems' => 1, 'uniqueItems' => true];
$schemas['BulkJobActionRequest']['properties']['job_ids']['items']['minimum'] = 1;
$schemas['BulkJobActionRequest']['properties']['action']['enum'] = array_column(JobCommand::bulkCases(), 'value');
$schemas['JobRecruitmentChanges']['properties']['priority']['enum'] = array_column(JobPriority::cases(), 'value');
$schemas['JobRecruitmentChanges']['properties']['openings'] += ['minimum' => 1, 'maximum' => 10000];
$schemas['CompanyMedia']['properties']['type']['enum'] = array_column(CompanyMediaType::cases(), 'value');
$schemas['CompanyDocumentChange']['properties']['title'] += ['minLength' => 1, 'maxLength' => 200];
$schemas['RenameSavedSearchInput']['properties']['title'] += ['minLength' => 1, 'maxLength' => 100];
$schemas['RenameCandidateSearchInput']['properties']['name'] += ['minLength' => 1, 'maxLength' => 150];
$schemas['CompanyDocumentChange']['dependentRequired'] = [
    'type' => ['visibility'],
    'visibility' => ['type'],
    'translations' => ['type', 'visibility'],
];
foreach (['CompanyDocument', 'CompanyManagedDocument', 'CompanyDocumentChange'] as $schema) {
    $schemas[$schema]['properties']['type'] = enumSchema(CompanyDocumentType::class);
}
foreach (['CompanyManagedDocument', 'CompanyDocumentChange'] as $schema) {
    $schemas[$schema]['properties']['visibility'] = enumSchema(CompanyDocumentVisibility::class);
}
$schemas['CompanyProfileChanges']['properties']['name'] += ['minLength' => 2, 'maxLength' => 200];
foreach (['description' => 20000, 'short_description' => 500, 'legal_name' => 250] as $field => $limit) {
    $schemas['CompanyProfileChanges']['properties'][$field]['anyOf'][0]['maxLength'] = $limit;
}
foreach (['social_links', 'additional_social_links', 'office_photos', 'company_languages'] as $field) {
    $list = $schemas['CompanyProfileChanges']['properties'][$field];
    $schemas['CompanyProfileChanges']['properties'][$field] = ['anyOf' => [$list, ['type' => 'null']]];
}
$schemas['ResumeMetadata']['properties']['title']['maxLength'] = 150;
$schemas['PublicScreeningQuestion']['properties']['type'] = enumSchema(ScreeningQuestionType::class);
$schemas['ResumeMetadata']['properties']['language']['maxLength'] = 42;
$schemas['ResumeMetadata']['properties']['visibility'] = enumSchema(ResumeVisibility::class);
$schemas['ResumeAccessEvent']['properties']['kind']['enum'] = ['resume_view', 'resume_download'];
$schemas['CandidateApplication']['properties']['public_status']['enum'] = array_column(CandidateApplicationStatus::cases(), 'value');
$schemas['CandidateApplicationTimelineEvent']['properties']['kind']['enum'] = ['status', 'event'];
$schemas['CandidateApplicationTimelineEvent']['properties']['status']['enum'] = [
    ...$schemas['CandidateApplication']['properties']['public_status']['enum'], 'viewed', 'offer_accepted',
];
$schemas['CandidateResume']['properties']['visibility'] = enumSchema(ResumeVisibility::class, ResumeVisibility::canonicalCases());
$schemas['CandidateResumeVersion']['properties']['format'] = enumSchema(ResumeFormat::class);
$schemas['CandidateResumeVersion']['properties']['template'] = ['anyOf' => [enumSchema(ResumeTemplate::class), ['type' => 'null']]];
$schemas['ResumeDraftPreview']['properties']['template'] = enumSchema(ResumeTemplate::class);
$schemas['ResumeDraftPreview']['properties']['language']['maxLength'] = 42;
$schemas['ResumeBuilderContent']['properties']['name']['maxLength'] = 150;
foreach (['headline' => 150, 'contacts' => 2000, ...ResumeDocument::NARRATIVE_LIMITS] as $field => $limit) {
    $schemas['ResumeBuilderContent']['properties'][$field]['anyOf'][0]['maxLength'] = $limit;
}
foreach (['CandidatePrivacySettings', 'CandidatePrivacyChanges'] as $schema) {
    $schemas[$schema]['properties']['profile_audience'] = enumSchema(
        ProfileAudience::class, ProfileAudience::profileCases(),
    );
}
foreach (['CandidatePrivacyFields', 'CandidatePrivacyFieldChanges'] as $schema) {
    foreach (CandidateVisibility::FIELDS as $field) {
        $schemas[$schema]['properties'][$field] = enumSchema(
            ProfileAudience::class, ProfileAudience::fieldCases($field === 'resume'),
        );
    }
}
$preferenceFields = &$schemas['CandidateWorkPreferencesFields']['properties'];
foreach (['desired_job_title', 'preferred_schedule'] as $field) {
    $preferenceFields[$field]['maxLength'] = 150;
}
foreach (['search_radius' => 1000, 'notice_period' => 365] as $field => $limit) {
    $preferenceFields[$field]['anyOf'][0] += ['minimum' => 0, 'maximum' => $limit];
}
foreach (['expected_salary_period' => array_column(SalaryPeriod::cases(), 'value'),
    'expected_salary_tax_type' => ['gross', 'net'],
    'remote_work_preference' => array_column(RemoteWorkPreference::cases(), 'value'),
    'job_search_status' => JobSearchStatus::values()] as $field => $values) {
    $preferenceFields[$field]['enum'] = [...$values, null];
}
$schemas['CandidatePreferencePoint']['properties']['latitude'] += ['minimum' => -90, 'maximum' => 90];
$schemas['CandidatePreferencePoint']['properties']['longitude'] += ['minimum' => -180, 'maximum' => 180];
$schemas['CandidatePrivateProfileResponse']['properties']['data']['properties']['job_search_status'] = [
    'anyOf' => [enumSchema(JobSearchStatus::class), ['type' => 'null']],
];
unset($preferenceFields);
foreach (['first_name' => 100, 'last_name' => 100, 'headline' => PlatformSetting::CANDIDATE_HEADLINE_MAX, 'professional_summary' => ProfileSchema::PROFILE_NARRATIVE_LIMITS['about']] as $field => $limit) {
    $schemas['CandidateProfileFields']['properties'][$field]['maxLength'] = $limit;
}
$schemas['CandidateProfileFields']['properties']['headline']['description'] = 'Для нового значения действует предел data.field_limits.headline из ответа профиля.';
$schemas['PlatformSettingsChanges']['properties']['candidate_headline_max'] += [
    'minimum' => PlatformSetting::CANDIDATE_HEADLINE_MIN, 'maximum' => PlatformSetting::CANDIDATE_HEADLINE_MAX,
];
foreach (['company_name' => 150, 'job_title' => 150, 'description' => ProfileSchema::ENTRY_NARRATIVE_LIMITS['work']['description']] as $field => $limit) {
    $schemas['WorkExperienceDetails']['properties'][$field]['maxLength'] = $limit;
}
$schemas['WorkAchievementItems']['items'] += ['minLength' => 1, 'maxLength' => WorkAchievements::MAX_ITEM_LENGTH];
$schemas['WorkExperienceInput'] = $schemas['WorkExperienceDetails'];
$schemas['WorkExperienceInput']['properties']['achievement_items'] = [
    'anyOf' => [reference('schemas', 'WorkAchievementItems'), ['type' => 'null']],
    'description' => 'Список заменяет прежние достижения. Пустой список или null очищает поле. До 5000 символов в сумме.',
];
$schemas['WorkExperienceInput']['properties']['achievements'] = [
    'anyOf' => [reference('schemas', 'WorkAchievementItems'), ['type' => 'string', 'maxLength' => WorkAchievements::MAX_LENGTH], ['type' => 'null']],
    'description' => 'Совместимый текст или список достижений. При передаче обоих полей используется achievement_items.',
];
$schemas['CandidateEducationDetails']['properties']['institution_name']['maxLength'] = 200;
$schemas['CandidateEvidenceIds']['uniqueItems'] = true;
$schemas['CandidateEvidenceIds']['items']['minimum'] = 1;
$schemas['CandidateProfileEvidence']['properties']['type']['enum'] = ['certificate', 'portfolio'];
$schemas['CandidatePortfolioDetails']['properties']['visibility']['enum'] = ['private', 'employers', 'public'];
$languageLevels = LanguageProficiency::values();
$schemas['CandidateProfessionalLanguageDetails']['properties']['proficiency_level']['enum'] = $languageLevels;
foreach (['speaking_level', 'writing_level', 'reading_level', 'listening_level'] as $field) {
    $schemas['CandidateProfessionalLanguageDetails']['properties'][$field]['enum'] = [...$languageLevels, null];
}
$schemas['WorkExperienceOrderRequest']['properties']['ids'] += ['minItems' => 2, 'uniqueItems' => true];
$schemas['WorkExperienceOrderRequest']['properties']['ids']['items']['minimum'] = 1;
$schemas['SuccessEnvelope'] = ['type' => 'object', 'required' => ['data', 'meta', 'links'], 'properties' => [
    'data' => (object) [], 'meta' => ['type' => 'object', 'properties' => [
        'pagination' => ['type' => 'object', 'properties' => [
            'current_page' => ['type' => 'integer'], 'last_page' => ['type' => 'integer'],
            'per_page' => ['type' => 'integer'], 'total' => ['type' => 'integer'],
            'from' => ['type' => ['integer', 'null']], 'to' => ['type' => ['integer', 'null']],
            'next_before' => (object) [], 'next_after' => (object) [], 'has_more' => ['type' => 'boolean'],
        ]],
    ]], 'links' => ['type' => 'object'],
]];
$schemas['ErrorEnvelope'] = ['type' => 'object', 'required' => ['error'], 'properties' => [
    'error' => ['type' => 'object', 'required' => ['code', 'message', 'details'], 'properties' => [
        'code' => ['type' => 'string'], 'message' => ['type' => 'string'], 'details' => ['type' => 'object'],
    ]],
]];
$ability = ['type' => 'string', 'enum' => DeviceTokenAbility::values()];
$schemas['ScopedTokenRequest'] = ['type' => 'object', 'required' => ['email', 'password', 'device_name'], 'properties' => [
    'email' => ['type' => 'string', 'format' => 'email'],
    'password' => ['type' => 'string', 'format' => 'password'],
    'device_name' => ['type' => 'string', 'maxLength' => 100],
    'two_factor_code' => ['type' => ['string', 'null'], 'maxLength' => 40,
        'description' => 'Код приложения-аутентификатора или одноразовый резервный код для защищённого аккаунта.'],
    'abilities' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'uniqueItems' => true, 'items' => $ability],
]];
$schemas['ScopedTokenResponse'] = ['allOf' => [reference('schemas', 'ClientTokenResponse'), [
    'type' => 'object', 'properties' => ['data' => ['type' => 'object', 'required' => ['abilities'], 'properties' => [
        'abilities' => ['type' => 'array', 'items' => $ability],
    ]]],
]]];

$paths = [];
$editorialTransition = enumSchema(TranslationTransition::class, array_filter(
    TranslationTransition::cases(),
    static fn (TranslationTransition $transition) => $transition !== TranslationTransition::Reset,
));
$canonicalTags = ['public', 'auth', 'candidate', 'employer', 'admin'];
foreach (Router::getRoutes()->getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/v1/')) {
        continue;
    }

    $name = $route->getName();
    $tag = explode('/', $route->uri())[2];
    $module = $route->getAction('business_module');
    $middleware = $route->gatherMiddleware();
    $authenticated = in_array('auth:sanctum', $middleware, true);
    $browserOnly = array_any($middleware, static fn (string $spec): bool => str_starts_with($spec, RequireBrowserSession::class));
    $deviceOnly = in_array(RequireDeviceToken::class, $middleware, true);
    $conditional = in_array($name, ConditionalPublicResponse::ROUTES, true);
    $messageInbox = str_ends_with($name, '.messages.index');
    $messagePage = str_ends_with($name, '.messages.show');
    $linkedPage = $messageInbox || $messagePage || in_array($name, [
        'audience.employer.candidate-resumes', 'audience.public.languages.index',
    ], true);
    $canonical = in_array($tag, $canonicalTags, true);
    $identityAlias = $tag === 'account' ? 'auth.'.substr($name, 8) : null;

    foreach ($route->methods() as $method) {
        if ($method === 'HEAD' && ! $conditional) {
            continue;
        }
        $spec = $core['operations'][$name] ?? [];
        $schemaName = match ($name) {
            'auth.tokens.store' => 'ScopedTokenResponse',
            'auth.me' => 'AccountResponse',
            default => $spec['schema'] ?? null,
        };
        $path = '/'.$route->uri();
        $unsafe = ! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
        $operation = [
            'operationId' => str_replace('.', '_', $name).($method === 'HEAD' ? '_head' : ''),
            'summary' => $name,
            'tags' => [$canonical ? $tag : 'compatibility'],
            'x-jobboard-module' => $module,
            'parameters' => [
                reference('parameters', 'RequestId'),
                reference('parameters', 'Language'),
            ],
        ];

        if (! $canonical) {
            $operation['description'] = $identityAlias
                ? "Маршрут совместимости. Для новых клиентов предусмотрена операция `{$identityAlias}`."
                : 'Дублирующий маршрут географии. Для новых клиентов используйте путь с префиксом /api/v1/public/.';
        }
        if (isset($spec['description'])) {
            $operation['description'] = $spec['description'];
        }
        if ($authenticated) {
            $operation['security'] = match (true) {
                $browserOnly => [['BrowserSession' => []]],
                $deviceOnly => [['DeviceToken' => []]],
                default => [['BrowserSession' => []], ['DeviceToken' => []]],
            };
        }
        if ($name === 'audience.public.vacancy-sources.refresh') {
            $operation['security'] = [['RefreshKey' => []]];
        }
        if (str_starts_with($name, 'audience.public.job-discovery.')) {
            $operation['parameters'][] = requestParameter('query', 'directory', ['type' => 'integer', 'enum' => [0, 1],
                'description' => 'Полный список стран или населённых пунктов региона без разбиения на страницы.']);
        }
        if ($unsafe && $browserOnly) {
            $operation['parameters'][] = reference('parameters', 'Csrf');
        }

        foreach ($route->parameterNames() as $parameter) {
            $schema = $name === 'audience.public.enums.show' ? $publicEnumGroup : ['type' => 'string'];
            if ($name === 'audience.admin.translation-workspace.transition') {
                $schema = enumSchema(TranslationTransition::class);
            }
            if ($parameter === 'kind' && str_starts_with($name, 'audience.public.job-discovery.')) {
                $schema = $name === 'audience.public.job-discovery.index' ? $discoveryRoot : $discoveryKind;
            }
            if ($parameter === 'subject' && str_starts_with($name, 'auth.recruitment-documents.')) {
                $schema = enumSchema(DocumentSubject::class);
            }
            if ($parameter === 'linkKind' && str_starts_with($name, 'audience.admin.references.professions.links.')) {
                $schema = enumSchema(OccupationLinkKind::class, OccupationLinkKind::editable());
            }
            if ($name === 'audience.admin.content.transition' && $parameter === 'transition') {
                $schema = $editorialTransition;
            }
            if (str_starts_with($name, 'audience.admin.translation-workspace.dictionaries.')) {
                $schema = match ($parameter) {
                    'field' => enumSchema(DictionaryTranslationField::class),
                    'kind' => ['type' => 'string', 'enum' => DictionaryTranslationCatalog::kinds()],
                    'transition' => $editorialTransition,
                    default => $schema,
                };
            }
            if (isset($route->wheres[$parameter])) {
                $schema['pattern'] = '^(?:'.$route->wheres[$parameter].')$';
            }
            $operation['parameters'][] = requestParameter('path', $parameter, $schema);
        }
        $filterName = str_starts_with($name, 'geography.') || str_starts_with($name, 'audience.public.geography.')
            || str_starts_with($name, 'audience.admin.geography.')
            ? substr($name, strrpos($name, '.') + 1)
            : $name;
        foreach ($queryFilters[$filterName] ?? [] as $parameter => $schema) {
            $operation['parameters'][] = requestParameter('query', $parameter, $schema);
        }

        $idempotent = in_array($name, ['audience.candidate.apply', 'audience.candidate.resumes.store', 'audience.candidate.resumes.versions.store'], true);
        if ($idempotent) {
            $operation['parameters'][] = reference('parameters', 'IdempotencyKey');
        }
        if ($name === 'audience.admin.users.update') {
            $operation['parameters'][] = requestParameter('header', 'Idempotency-Key', [
                'type' => 'string', 'format' => 'uuid', 'description' => 'Ключ повтора операции уведомления action=notify.',
            ]);
        }
        if ($conditional) {
            $operation['parameters'][] = reference('parameters', 'IfNoneMatch');
        }
        if (isset($spec['request'])) {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia(reference('schemas', $spec['request'])),
            ]];
        }
        if ($name === 'auth.tokens.store') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia(reference('schemas', 'ScopedTokenRequest')),
            ]];
        }
        if (in_array($name, ['audience.candidate.saved-searches.store', 'audience.candidate.saved-searches.update'], true)) {
            $filters = [];
            foreach ($queryFilters['audience.candidate.jobs'] as $parameter => $schema) {
                if ($parameter === 'page') {
                    continue;
                }
                if (($schema['enum'] ?? null) === [0, 1]) {
                    $schema = ['anyOf' => [$schema, ['type' => 'boolean'], ['type' => 'string', 'enum' => ['0', '1']]]];
                } elseif (($schema['type'] ?? null) === 'integer') {
                    $schema = ['anyOf' => [$schema, ['type' => 'string', 'pattern' => '^[0-9]+$']]];
                } elseif (($schema['items']['type'] ?? null) === 'integer') {
                    $schema['items'] = ['anyOf' => [$schema['items'], ['type' => 'string', 'pattern' => '^[1-9][0-9]*$']]];
                }
                $filters[rtrim($parameter, '[]')] = $schema;
            }
            $body = ['type' => 'object', 'properties' => $filters];
            if ($name === 'audience.candidate.saved-searches.store') {
                $body['required'] = ['title'];
                $body['properties'] = ['title' => ['type' => 'string', 'maxLength' => 100], ...$filters];
            }
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia($body),
            ]];
        }
        if ($name === 'auth.recruitment-documents.store') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'multipart/form-data' => jsonMedia(['type' => 'object', 'required' => ['purpose', 'name', 'file'], 'properties' => [
                    'purpose' => enumSchema(DocumentPurpose::class),
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    'file' => ['type' => 'string', 'format' => 'binary', 'description' => 'PDF до 5 МиБ.'],
                ]]),
            ]];
        }
        if ($name === 'auth.preferences.language') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia(['type' => 'object', 'required' => ['preferred_locale'], 'properties' => [
                    'preferred_locale' => ['type' => 'string', 'maxLength' => 42, 'description' => 'Код активного языка интерфейса.'],
                ]]),
            ]];
        }
        if ($name === 'audience.admin.translation-workspace.exchange.import') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'multipart/form-data' => jsonMedia(['type' => 'object', 'required' => ['locale', 'format', 'file', 'dry_run'], 'properties' => [
                    'locale' => ['type' => 'string', 'maxLength' => 42],
                    'format' => enumSchema(TranslationExchangeFormat::class),
                    'file' => ['type' => 'string', 'format' => 'binary', 'description' => 'Один файл размером до 2 МиБ.'],
                    'dry_run' => ['type' => 'integer', 'enum' => [0, 1]],
                    'key_column' => ['type' => 'string', 'maxLength' => TranslationExchange::MAX_COLUMN_NAME_LENGTH, 'description' => 'Заголовок столбца ключей CSV. Передаётся вместе с text_column.'],
                    'text_column' => ['type' => 'string', 'maxLength' => TranslationExchange::MAX_COLUMN_NAME_LENGTH, 'description' => 'Заголовок столбца переводов CSV. Передаётся вместе с key_column.'],
                ]]),
            ]];
        }
        if ($name === 'audience.employer.company.media.store') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'multipart/form-data' => jsonMedia(['type' => 'object', 'required' => ['type', 'image'], 'properties' => [
                    'type' => ['type' => 'string', 'enum' => array_column(CompanyMediaType::cases(), 'value')],
                    'image' => ['type' => 'string', 'format' => 'binary',
                        'description' => 'JPEG, PNG или WebP. До 10 МиБ для обложки и до 5 МиБ для остальных изображений.'],
                ]]),
            ]];
        }
        if ($name === 'audience.candidate.profile.avatar.store') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'multipart/form-data' => jsonMedia(['type' => 'object', 'required' => ['avatar'], 'properties' => [
                    'avatar' => ['type' => 'string', 'format' => 'binary', 'description' => 'Изображение JPEG, PNG или WebP до 5 МиБ.'],
                ]]),
            ]];
        }
        if (in_array($name, ['audience.candidate.profile.entries.store', 'audience.candidate.profile.entries.update'], true)) {
            $creating = $name === 'audience.candidate.profile.entries.store';
            $workDetails = reference('schemas', 'WorkExperienceDetails');
            $entryInputTypes = array_map(fn (array $schema) => $schema === $workDetails ? reference('schemas', 'WorkExperienceInput') : $schema,
                $schemas['CandidateProfileEntry']['properties']['details']['anyOf']);
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia([
                    'type' => 'object',
                    'required' => $creating ? ['type', 'data'] : ['data'],
                    'properties' => [
                        'type' => enumSchema(ProfileEntryType::class),
                        'data' => ['type' => 'object',
                            'description' => 'Поля записи соответствующего типа. Объект также принимает совместимые имена полей.',
                            'anyOf' => $entryInputTypes],
                    ],
                ]),
                'multipart/form-data' => jsonMedia(['type' => 'object', 'properties' => [
                    'type' => enumSchema(ProfileEntryType::class),
                    'data_json' => ['type' => 'string', 'description' => 'Объект полей в виде JSON для запроса с вложениями.'],
                    'data' => ['type' => 'object', 'description' => 'Файлы до 5 МиБ каждый.', 'properties' => [
                        'certificate_file' => ['type' => 'string', 'format' => 'binary', 'description' => 'PDF, JPEG, PNG или WebP.'],
                        'image' => ['type' => 'string', 'format' => 'binary', 'description' => 'JPEG, PNG или WebP.'],
                        'attachments' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']],
                    ]],
                ]]),
            ]];
        }

        if (in_array($name, ['audience.admin.references.store', 'audience.admin.references.update'], true)) {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia([
                    'type' => 'object',
                    ...($name === 'audience.admin.references.store' ? ['required' => ['name']] : []),
                    'properties' => [
                        'name' => ['type' => 'string', 'maxLength' => 150],
                        ...($name === 'audience.admin.references.store' ? ['code' => ['type' => 'string', 'maxLength' => 80]] : []),
                        'labels' => ['type' => 'object', 'maxProperties' => 30, 'additionalProperties' => ['type' => 'string', 'maxLength' => 150]],
                        'description' => ['type' => ['string', 'null'], 'maxLength' => 2000],
                        'description_labels' => ['type' => 'object', 'maxProperties' => 30, 'additionalProperties' => ['type' => 'string', 'maxLength' => 2000]],
                        'description_document' => ['type' => ['object', 'null']],
                        'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
                        'parent_id' => ['type' => ['integer', 'null'], 'minimum' => 1],
                        'active' => ['type' => 'boolean'],
                        'synonyms' => ['type' => 'array', 'uniqueItems' => true,
                            'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => SkillSynonym::MAXIMUM_LENGTH],
                            'description' => 'Для справочника навыков. Переданный список заменяет прежний, пустой список очищает его.'],
                    ],
                ]),
            ]];
        }

        if ($name === 'audience.employer.applications.move') {
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia(['type' => 'object', 'required' => ['stage_key'], 'properties' => [
                    'stage_key' => ['type' => 'string', 'maxLength' => 40],
                    'company_id' => ['type' => 'integer', 'minimum' => 1],
                    'closing_reason' => ['type' => ['string', 'null'], 'maxLength' => 2000],
                    'closing_reason_code' => ['type' => ['string', 'null'], 'maxLength' => 80, 'pattern' => '^[a-z0-9][a-z0-9_-]*$',
                        'description' => 'Активный код справочника rejection_reasons, допустимый при закрытии или отказе.'],
                ]]),
            ]];
        }

        if (in_array($name, ['audience.candidate.resumes.store', 'audience.candidate.resumes.versions.store'], true)) {
            $creating = $name === 'audience.candidate.resumes.store';
            $required = $creating ? ['title', 'language'] : [];
            $metadata = $creating ? $schemas['ResumeMetadata']['properties'] : [];
            unset($metadata['is_primary']);
            $operation['requestBody'] = ['required' => true, 'content' => [
                'application/json' => jsonMedia(['type' => 'object', 'required' => [...$required, 'content', 'template'], 'properties' => [
                    ...$metadata, 'content' => reference('schemas', 'ResumeBuilderContent'),
                    'template' => ['type' => 'string', 'enum' => array_column(ResumeTemplate::cases(), 'value')],
                ]]),
                'multipart/form-data' => jsonMedia(['type' => 'object', 'required' => [...$required, 'file'], 'properties' => [
                    ...$metadata, 'file' => ['type' => 'string', 'format' => 'binary', 'description' => 'PDF или DOCX до 10 МиБ.'],
                ]]),
            ]];
        }

        if ($name === 'audience.employer.company.documents.store') {
            $document = $schemas['CompanyDocumentChange'];
            $document['properties']['file'] = ['type' => 'string', 'format' => 'binary', 'description' => 'PDF или DOCX до 15 МиБ.'];
            $document['required'] = ['title', 'type', 'visibility', 'file'];
            $operation['requestBody'] = ['required' => true, 'content' => ['multipart/form-data' => jsonMedia($document)]];
        }
        if ($name === 'audience.admin.company-documents.download') {
            $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => jsonMedia([
                'type' => 'object', 'required' => ['justification'],
                'properties' => ['justification' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 500]],
            ])]];
        }

        if ($name === 'audience.candidate.apply') {
            $fields = [
                'job_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Идентификатор совпадает с параметром URL.'],
                'resume_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Резюме соискателя. Без resume_version_id используется последняя версия.'],
                'resume_version_id' => ['type' => 'integer', 'minimum' => 1],
                'confirmation' => ['enum' => [true, 1, '1', 'true', 'on', 'yes'], 'description' => 'Обязательно вместе с job_id, resume_id или resume_file.'],
                'screening_key' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                'screening_answers' => ['type' => ['array', 'object']],
                'cover_letter' => ['type' => 'string', 'maxLength' => ApplicationSubmission::COVER_LETTER_LIMIT],
            ];
            $confirmation = ['dependentRequired' => [
                'job_id' => ['confirmation'], 'resume_id' => ['confirmation'], 'resume_file' => ['confirmation'],
            ]];
            $upload = ['type' => 'string', 'format' => 'binary', 'description' => 'PDF или DOCX до 10 МиБ, если вакансия разрешает загрузку.'];
            $operation['requestBody'] = ['content' => [
                'application/json' => jsonMedia(['type' => 'object', ...$confirmation, 'properties' => [
                    ...$fields, 'cover_letter_document' => ['type' => 'object'],
                ]]),
                'multipart/form-data' => jsonMedia(['type' => 'object', ...$confirmation, 'properties' => [
                    ...$fields,
                    'resume_file' => $upload,
                    'resume' => [...$upload, 'description' => 'Прежнее имя загружаемого файла.'],
                    'cover_letter_document' => ['type' => 'string', 'description' => 'Документ редактора в JSON.'],
                ], 'not' => ['anyOf' => array_map(static fn (array $fields) => ['required' => $fields], [
                    ['resume_file', 'resume'], ['resume_file', 'resume_id'], ['resume_file', 'resume_version_id'],
                    ['resume', 'resume_id'], ['resume', 'resume_version_id'],
                ])]]),
            ]];
        }

        $status = $spec['status'] ?? match (true) {
            in_array($name, ['auth.tokens.destroy', 'auth.tokens.destroy-current', 'account.tokens.destroy-current',
                'auth.sessions.destroy', 'account.sessions.destroy', 'auth.preferences.language',
                'audience.candidate.profile.entries.delete', 'audience.candidate.resumes.delete',
                'audience.employer.favorite-candidates.store', 'audience.employer.favorite-candidates.destroy',
                'audience.employer.candidate-lists.destroy', 'audience.employer.candidate-lists.members.store',
                'audience.employer.candidate-lists.members.destroy',
                'audience.employer.saved-searches.destroy', 'audience.employer.company.media.destroy',
                'audience.employer.team.invitations.revoke', 'audience.employer.team.ownership'], true) => '204',
            in_array($name, ['auth.tokens.store', 'account.tokens.store', 'auth.register.candidate', 'auth.register.employer',
                'account.register.candidate', 'account.register.employer', 'audience.candidate.apply',
                'audience.candidate.resumes.versions.store', 'audience.candidate.resumes.store', 'audience.candidate.resumes.copy',
                'audience.employer.applications.offers.store', 'audience.candidate.saved-searches.store',
                'audience.employer.job-form.drafts.store', 'audience.employer.job-form.jobs.duplicate',
                'audience.candidate.profile.entries.store', 'audience.employer.saved-searches.store', 'audience.employer.company.media.store',
                'audience.employer.team.store', 'audience.employer.team.invitations.accept',
                'audience.employer.candidate-lists.store'], true) => '201',
            in_array($method, ['GET', 'HEAD'], true) || $schemaName !== null => '200',
            default => '2XX',
        };
        $successful = reference('responses', 'Success');
        if ($status === '204') {
            $successful = reference('responses', 'Response204');
        } elseif ($method === 'HEAD') {
            $successful = ['description' => 'Заголовки выбранного представления.', 'headers' => [
                ...$headers, 'ETag' => ['schema' => ['type' => 'string']],
            ]];
        } elseif ($name === 'audience.public.openapi') {
            $successful = ['description' => 'Машиночитаемый документ OpenAPI.', 'headers' => $headers,
                'content' => ['application/vnd.oai.openapi+json' => jsonMedia(['type' => 'object'])]];
        } elseif ($spec['binary'] ?? false) {
            $successful = ['description' => 'Документ доступен в пределах выбранной компании и прав пользователя.', 'headers' => $headers,
                'content' => array_fill_keys(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
                    jsonMedia(['type' => 'string', 'format' => 'binary']))];
        } elseif ($name === 'audience.public.company-media.show') {
            $successful = ['description' => 'Изображение, опубликованное в профиле компании.', 'headers' => $headers,
                'content' => array_fill_keys(['image/jpeg', 'image/png', 'image/webp'], jsonMedia(['type' => 'string', 'format' => 'binary'])),
            ];
        } elseif (in_array($name, ['audience.candidate.profile.avatar.show', 'audience.public.candidate-avatar', 'audience.employer.candidate-avatar'], true)) {
            $successful = ['description' => 'Фотография соискателя.', 'headers' => $headers,
                'content' => array_fill_keys(['image/jpeg', 'image/png', 'image/webp'], jsonMedia(['type' => 'string', 'format' => 'binary'])),
            ];
        } elseif (in_array($name, ['audience.candidate.resumes.versions.pdf', 'audience.candidate.resumes.preview'], true)) {
            $successful = ['description' => 'PDF из конструктора резюме.', 'headers' => $headers,
                'content' => ['application/pdf' => jsonMedia(['type' => 'string', 'format' => 'binary'])]];
        } elseif ($name === 'audience.candidate.resumes.versions.download') {
            $successful = ['description' => 'Файл резюме или его закрытый предпросмотр.', 'headers' => $headers,
                'content' => array_fill_keys(['application/octet-stream', 'application/pdf', 'text/html'], jsonMedia(['type' => 'string', 'format' => 'binary']))];
        } elseif ($name === 'audience.admin.taxonomy.export') {
            $successful = ['description' => 'Профессии и справочники с локализованными названиями, идентификаторами источников и связями.', 'headers' => $headers,
                'content' => ['application/x-ndjson' => jsonMedia(['type' => 'string', 'format' => 'binary'])]];
        } elseif ($name === 'audience.admin.users.export') {
            $successful = ['description' => 'CSV пользователей с журналированием основания доступа.', 'headers' => $headers,
                'content' => ['text/csv' => jsonMedia(['type' => 'string', 'format' => 'binary'])]];
        } elseif ($name === 'audience.admin.translation-workspace.exchange.export') {
            $media = array_map(static fn ($format): string => explode(';', $format->contentType(), 2)[0], TranslationExchangeFormat::cases());
            $successful = ['description' => 'Файл опубликованных переводов.', 'headers' => [
                ...$headers, 'X-Translation-Page' => ['schema' => ['type' => 'integer']],
                'X-Translation-Pages' => ['schema' => ['type' => 'integer']],
            ], 'content' => array_fill_keys($media, jsonMedia(['type' => 'string', 'format' => 'binary']))];
        } elseif (str_contains($name, 'download') || str_ends_with($name, '.application-resume')) {
            $successful = reference('responses', 'BinaryDownload');
        } elseif ($schemaName !== null || $conditional || $linkedPage || $name === 'audience.employer.reports') {
            $successful = $responses['Success'];
            if ($schemaName !== null) {
                $successful['content']['application/json'] = jsonMedia(reference('schemas', $schemaName));
            }
            if ($conditional) {
                $successful['headers']['ETag'] = ['schema' => ['type' => 'string']];
            }
            if ($linkedPage) {
                $successful['headers']['Link'] = ['schema' => ['type' => 'string'], 'description' => 'Ссылка на следующую страницу через rel=next.'];
            }
            if ($messageInbox) {
                $successful['headers']['X-Unread-Count'] = ['schema' => ['type' => 'integer', 'minimum' => 0],
                    'description' => 'Счётчик непрочитанных сообщений для summary=1.'];
            }
            if ($name === 'audience.employer.reports') {
                foreach (['text/csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/pdf'] as $media) {
                    $successful['content'][$media] = jsonMedia(['type' => 'string', 'format' => 'binary']);
                }
            }
        }

        if ($name === 'audience.employer.reports') {
            unset($successful['headers']['ETag']);
            $successful['headers']['Cache-Control'] = ['schema' => ['type' => 'string'], 'example' => 'no-store, private',
                'description' => 'Ответ содержит данные выбранной компании и не сохраняется в кеше.'];
            $successful['headers']['X-Content-Type-Options'] = ['schema' => ['type' => 'string', 'const' => 'nosniff']];
        }
        if ($name === 'audience.employer.jobs.index') {
            $operation['description'] = 'Параметр view=management возвращает компактный реестр с разрешёнными показателями, сортировкой и фильтрами. Без него применяется прежнее представление.';
            $successful['content']['application/json'] = jsonMedia(['oneOf' => [
                reference('schemas', 'EmployerJobPage'), reference('schemas', 'EmployerJobManagementPage'),
            ]]);
        }
        $operation['responses'] = [$status => $successful];
        if ($name === 'audience.public.vacancy-sources.refresh') {
            $operation['responses']['403'] = reference('responses', 'Response403');
            $operation['responses']['409'] = ['description' => 'Синхронизация уже выполняется.'];
            $operation['responses']['503'] = ['description' => 'Сбой источника. Возвращаются статусы и машинные коды ошибок по странам.'];
        }
        if ($name === 'audience.employer.team.store') {
            $operation['description'] = 'Создаёт ожидающее приглашение. Возвращает одноразовый токен, а членство появляется после принятия.';
        }
        if (in_array($name, ['audience.employer.team.invitations.preview', 'audience.employer.team.invitations.accept'], true)) {
            $operation['responses']['410'] = reference('responses', 'Response410');
        }

        if (in_array($name, ['audience.employer.profession-suggestions.store', 'audience.employer.job-form.drafts.store', 'audience.employer.candidates.invite', 'audience.employer.messages.start'], true)) {
            $operation['responses']['200'] = $successful;
        }
        if ($conditional) {
            $operation['responses']['304'] = reference('responses', 'Response304');
        }
        if ($authenticated || in_array($name, ['auth.tokens.store', 'account.tokens.store'], true)) {
            $operation['responses']['401'] = reference('responses', 'Response401');
            $operation['responses']['403'] = reference('responses', 'Response403');
        }
        if ($route->parameterNames() !== [] || $authenticated) {
            $operation['responses']['404'] = reference('responses', 'Response404');
        }
        if ($unsafe) {
            $operation['responses']['409'] = reference('responses', 'Response409');
            if ($browserOnly || ($authenticated && ! $deviceOnly)) {
                $operation['responses']['419'] = reference('responses', 'Response419');
            }
        }
        if ($method !== 'HEAD') {
            $operation['responses']['422'] = reference('responses', 'Response422');
        }
        $operation['responses']['429'] = reference('responses', 'Response429');
        $operation['responses']['500'] = reference('responses', 'Response500');
        $paths[$path][strtolower($method)] = $operation;
    }
}

ksort($paths);
$document = [
    'openapi' => '3.1.1',
    'info' => ['title' => 'JobBoard API', 'version' => '1.0.0', 'description' => 'API вакансий, соискателей, работодателей и администрирования.'],
    'servers' => [['url' => '/']],
    'paths' => $paths,
    'components' => [
        'securitySchemes' => [
            'BrowserSession' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'job-board-session',
                'description' => 'Cookie сессии из ответа Sanctum. Имя на сервере задаётся SESSION_COOKIE.'],
            'RefreshKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Ключ синхронизации вакансий на основном сервере.'],
            'DeviceToken' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Отдельный токен устройства с ограниченными правами.'],
        ],
        'parameters' => [
            'RequestId' => requestParameter('header', 'X-Request-ID', ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$']),
            'Language' => requestParameter('header', 'Accept-Language', ['type' => 'string']),
            'Csrf' => requestParameter('header', 'X-XSRF-TOKEN', ['type' => 'string', 'description' => 'Значение cookie XSRF-TOKEN после GET /sanctum/csrf-cookie.']),
            'IfNoneMatch' => requestParameter('header', 'If-None-Match', ['type' => 'string']),
            'IdempotencyKey' => requestParameter('header', 'Idempotency-Key', ['type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'pattern' => '^[A-Za-z0-9._:-]+$']),
        ],
        'responses' => $responses,
        'schemas' => $schemas,
    ],
];
$json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
$destination = base_path('resources/contracts/openapi.json');
if ($check) {
    if (! is_file($destination) || file_get_contents($destination) !== $json) {
        fwrite(STDERR, "Контракт OpenAPI устарел. Выполните php tools/api/openapi.php и проверьте изменения.\n");
        exit(1);
    }
} else {
    file_put_contents($destination, $json);
}
