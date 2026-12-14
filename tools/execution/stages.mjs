import { gates, npm, php, phpTest } from './quality.mjs';

const feature = (...paths) => phpTest(...paths.map(path => 'tests/Feature/' + path));
const featureFilter = (path, method) => phpTest('tests/Feature/' + path, '--filter=' + method);
const browser = (...specs) => npm('test:e2e', '--', '--isolate', ...specs.map(spec => `tests/e2e/${spec}.spec.js`));
const stage = (quick, extra = []) => ({ quick, full: [...quick, ...extra] });

const resumeTests = ['Jobs/ResumeManagerTest.php', 'Contracts/ApiProtectedDocumentContractTest.php', 'IndividualActions/Leaf112/ResumeActionsTest.php'];
const interviewTests = ['Cabinets/Employer/OfferWorkflowTest.php', 'IndividualActions/Leaf113/InterviewActionsTest.php'];
const interviewScenarios = ['interview-calendar', 'offers'];

export const stages = {
    audit: stage([...gates.environment, ...gates.git, [php, 'tools/perf/inventory.php', '--check']], [...gates.architecture, ...gates.documentation]),
    'clean-assets': stage([npm('check:unused-files')], [npm('build'), ...gates.git]),
    'release-journal': stage([npm('check:changelog')], [...gates.documentation, browser('changelog')]),
    environment: stage(gates.environment),
    dependencies: stage(gates.dependencies),
    security: stage(gates.security, [feature('Cabinets/CabinetAccessMatrixTest.php', 'Cabinets/Employer/CompanyTeamWorkflowTest.php', 'Notifications')]),
    storage: stage([feature('Contracts/ApiProtectedDocumentContractTest.php', 'Jobs/ResumeManagerTest.php', 'Chat/ChatWorkspaceTest.php')]),
    permissions: stage([feature('Cabinets/CabinetAccessMatrixTest.php', 'Cabinets/CabinetIsolationTest.php', 'Cabinets/Employer/CompanyTeamWorkflowTest.php')]),
    database: stage(gates.database.slice(0, 2), gates.database.slice(2)),
    'salary-search': stage([feature('Jobs/JobSearchCenterTest.php', 'Jobs/UztImportTest.php')], [browser('jobs-layout-refactor')]),
    'regional-jobs': stage([feature('Jobs/JobDiscoveryGeographyTest.php', 'Jobs/UztGeographyTest.php', 'Jobs/UztImportTest.php')], [browser('geography')]),
    'place-labels': stage([npm('test', '--', 'resources/js/modules/geography/tests')], [browser('location-actions', 'location-flags', 'admin-geo-autocomplete', 'geography')]),
    'faq-library': stage([npm('test', '--', 'resources/js/modules/public/tests'), npm('check:localization')], [feature('Seo/InformationPagesTest.php'), browser('faq-page')]),
    'page-composition': stage([...gates.architecture, npm('check:visual-coverage')], [npm('check:types'), ...gates.design]),
    'mobile-release': stage([feature('Seo/InformationPagesTest.php')], [browser('app-download')]),
    'contact-design': stage([npm('check:styles'), npm('check:types')], [browser('contact-page', 'public-help')]),
    'vue-views': stage([npm('check:views'), npm('check:navigation-actions'), feature('Seo/InformationPagesTest.php')], [feature('LocalizationDocumentsTest.php'), browser('public-policies')]),
    'policy-pages': stage([npm('check:styles'), feature('Seo/InformationPagesTest.php')], [browser('policy-pages', 'text-spacing')]),
    'register-guide': stage([npm('check:styles'), npm('test', '--', 'resources/js/modules/identity/tests')], [
        feature('Seo/InformationPagesTest.php'), browser('registration-guide'),
    ]),
    'common-header': stage([npm('check:navigation-actions'), feature('Settings/PublicHeaderOrderTest.php')], [
        browser('shared-navigation', 'navigation-shell'),
    ]),
    'account-layout': stage([npm('check:styles'), npm('test', '--', 'resources/js/modules/identity/tests')], [
        feature('Account/WorkspacePageTest.php', 'Account/DevelopmentSignInTest.php', 'Seo/InformationPagesTest.php'),
        browser('account', 'login-roles', 'first-click'),
    ]),
    'icon-alignment': stage([npm('check:input-actions'), npm('check:navigation-actions')], [browser('vertical-navigation', 'navigation-shell')]),
    'shared-styles': stage([npm('check:styles'), [process.execPath, 'tools/assets/document-styles.mjs', '--check']], [
        feature('LocalizationDocumentsTest.php'), browser('premium-visual-audit', 'platform-theme', 'changelog'),
    ]),
    'account-sessions': stage([feature('Account/RegularSessionTest.php')], [browser('account', 'login-roles')]),
    'search-layout': stage([npm('check:styles'), npm('check:types')], [browser('jobs-layout-refactor')]),
    geography: stage([feature('GeographyApiTest.php', 'GeographyImportTest.php', 'RegionLabelsTest.php')], [
        ['python3', 'tools/geography/verify.py'], browser('geography', 'public-job-discovery'),
    ]),
    backend: stage([[php, 'tools/architecture/backend.php'], [php, 'tools/architecture/modules.php']], [feature('Architecture', 'HttpValidation', 'ApiResources')]),
    validation: stage([[php, 'tools/validation/audit.php'], [php, 'tools/validation/client-rules.php', '--check'], feature('Validation', 'HttpValidation')], gates.validation),
    'validation-benchmark': stage([[php, 'tools/perf/validation.php']]),
    'candidate-headline-limit': stage([feature('Settings/CandidateHeadlineSettingTest.php')], [browser('system-data')]),
    'settings-revisions': stage([feature('Settings/PlatformSettingsRevisionTest.php')], [browser('system-data')]),
    enums: stage(gates.enums, [feature('Localization/EnumRegistryTest.php', 'EnumModernization')]),
    translations: stage(gates.translations, [feature('Localization'), browser('language-switching')]),
    'translation-manager': stage([feature('Localization/TranslationWorkspaceTest.php')], [
        ...gates.translations, browser('translation-workspace', 'translation-dictionaries', 'translation-editor-context'),
    ]),
    'design-system': stage(gates.architecture, [...gates.design, npm('test:component')]),
    'input-actions': stage([npm('check:form-controls'), ...gates.forms, feature('CandidatePreferences/WorkPreferencesTest.php')], [
        browser('input-actions', 'location-actions', 'preferences-search', 'account', 'chat', 'candidate-professional-records',
            'platform-forms', 'platform-theme', 'translation-editor-context', 'visual-modernization', 'development-media', 'job-form-fields'),
    ]),
    'premium-visual': stage([npm('check:tokens'), npm('check:visual-coverage')], [...gates.visual.slice(0, 2), npm('check:visual-routes')]),
    'platform-theme': stage(gates['design-system'], [browser('platform-theme')]),
    'platform-theme-defaults': stage([gates['design-system'][0]]),
    'platform-pages': stage(gates.pages, [browser('platform-job-sections')]),
    'platform-forms': stage(gates.forms, [browser('platform-forms')]),
    'platform-fields': stage(gates.fields),
    'platform-quality': stage(gates['platform-quality'], [browser('platform-quality')]),
    menus: stage(gates.menus, [browser('system-data')]),
    'public-header-order': stage([feature('Settings/PublicHeaderOrderTest.php')], [browser('system-data')]),
    'header-language': stage([feature('Settings/PublicHeaderOrderTest.php')], [browser('navigation-shell', 'language-switching')]),
    'section-layouts': stage([npm('check:styles')], [browser('section-layouts')]),
    'guest-header': stage([npm('check:styles'), feature('Settings/PublicHeaderOrderTest.php')], [browser('guest-header', 'navigation-shell', 'header-active-language')]),
    'header-selected-language': stage([npm('check:styles')], [browser('header-active-language', 'navigation-shell')]),
    'navigation-actions': stage([npm('check:navigation-actions'), feature('Jobs/PublicHomeTest.php', 'Jobs/PublicJobDiscoveryTest.php')], [
        browser('navigation-actions', 'navigation-shell'),
    ]),
    'job-details': stage([feature('WebRoutesTest.php', 'Jobs/JobDetailTest.php', 'ApiPerformance/Search/JobDetailQueryTest.php')], [
        npm('test', '--', 'resources/js/modules/jobs/tests/JobShow.test.js', 'resources/js/modules/jobs/tests/job-card.test.js'),
        browser('job-detail', 'job-detail-variants', 'candidate-lifecycle', 'application-rich-text'),
    ]),
    'job-forms': stage([feature('Jobs/JobFormWorkflowTest.php')], [
        npm('test', '--', 'resources/js/modules/jobs/tests/job-form.test.js', 'resources/js/modules/jobs/tests/JobShow.test.js'),
        browser('job-form-fields', 'job-management'),
    ]),
    icons: stage([feature('Icons'), npm('check:icons')], [browser('tabler-icon-settings', 'tabler-taxonomy')]),
    avatars: stage([feature('Avatars'), [php, 'tools/avatars/verify-prepare-tabler.php']], [browser('avatar-media')]),
    media: stage([feature('Database/DevelopmentMediaTest.php', 'Companies/CompanyDocumentsWorkflowTest.php',
        'Companies/CompanyMediaMetadataTest.php', 'Contracts/ApiProtectedDocumentContractTest.php')], [
        browser('development-media', 'company-media-metadata', 'avatar-media'),
    ]),
    'occupation-tree': stage([
        ...gates.taxonomy,
        feature('Jobs/JobFormWorkflowTest.php', 'Jobs/JobDiscoveryTaxonomyTest.php',
            'VersionedApi/OpenApiContractTest.php'),
    ], [browser('job-category-tree', 'reference-job-forms', 'reference-candidate-forms', 'lpk-admin', 'lpk-candidates', 'lpk-resumes', 'public-job-discovery', 'profession-search')]),
    'job-form-validation': stage([feature('Jobs/JobFormWorkflowTest.php', 'JobRequestsTest.php', 'ApiPerformance/Money/SalaryMinorUnitsTest.php')]),
    'public-pages': stage([feature('Jobs/PublicHomeTest.php', 'Jobs/PublicJobDiscoveryTest.php', 'Companies/PublicCompanyDirectoryTest.php', 'Content/PublicContactTest.php', 'Content/PublicRecoveryTest.php')], [
        browser('public-home', 'public-companies', 'public-job-discovery', 'job-search-center', 'contact-page', 'public-help'),
    ]),
    seo: stage(gates.seo, [browser('public-job-discovery', 'job-detail', 'public-seo', 'seo-manager')]),
    'seo-sitemap': stage([featureFilter('WebRoutesTest.php', 'test_sitemap_indexes_the_public_site')], [browser('public-job-discovery')]),
    'seo-structured-data': stage([featureFilter('WebRoutesTest.php', 'test_job_posting_markup_uses_visible_locations')], [browser('job-detail')]),
    'seo-hreflang': stage([featureFilter('Jobs/PublicJobDiscoveryTest.php', 'test_metadata_uses_real_locale_urls')]),
    'seo-canonical': stage([
        featureFilter('WebRoutesTest.php', 'test_open_vacancy_has_search_metadata'),
        featureFilter('Jobs/PublicJobDiscoveryTest.php', 'test_metadata_uses_real_locale_urls'),
    ]),
    authentication: stage([feature('Identity', 'VersionedApi/Auth')], [browser('account', 'onboarding', 'registration-guide', 'two-factor')]),
    candidate: stage([feature('Cabinets/Candidate', 'CandidatePreferences')], [
        feature(...resumeTests, ...interviewTests),
        browser(
            'candidate-dashboard', 'candidate-professional-records', 'candidate-work-history', 'candidate',
            'candidate-profile-rich-text', 'candidate-lifecycle', 'resume-manager', ...interviewScenarios,
        ),
    ]),
    resumes: stage([feature(...resumeTests)], [browser('resume-manager')]),
    employer: stage([feature('Cabinets/Employer/EmployerDashboardTest.php', 'Cabinets/Employer/CompanyTeamWorkflowTest.php', 'Cabinets/Employer/CompanyProfileTest.php')], [browser('employer-dashboard', 'employer', 'company-profile')]),
    'company-management': stage([feature('Companies', 'Database/CompanyModernSeederTest.php', 'Jobs/JobFormWorkflowTest.php', 'Database/AnalyticsEloquentTest.php')], [
        browser('company-management-employer', 'company-management-directory', 'company-media-metadata'),
    ]),
    'candidate-search': stage([feature('CandidateTest.php', 'Cabinets/Employer/CandidateSearchCenterTest.php')], [browser('candidate-search', 'preferences-search')]),
    ats: stage([feature('Cabinets/Employer/RecruitmentTest.php', 'Cabinets/Employer/CompanyOperationsTest.php')], [browser('pipeline-views', 'recruitment-content-rich-text')]),
    interviews: stage([feature(...interviewTests)], [browser(...interviewScenarios)]),
    messaging: stage([feature('Chat/ChatWorkspaceTest.php', 'Notifications')], [browser('chat', 'candidate-notifications', 'employer-notifications')]),
    notifications: stage([feature('Notifications', 'Cabinets/Employer/CompanyOperationsTest.php', 'Localization/EnumRegistryTest.php')], [browser('candidate-notifications', 'employer-notifications')]),
    admin: stage([feature('Cabinets/Admin', 'Cabinets/JobModerationVisibilityTest.php', 'Settings')], [browser('execution-smoke', 'admin-application-review', 'geography', 'translation-workspace', 'system-data')]),
    analytics: stage([feature('Cabinets/Employer/EmployerDashboardTest.php', 'Cabinets/Employer/CompanyOperationsTest.php')], [browser('employer-dashboard')]),
    reports: stage([feature('Cabinets/ReportTest.php', 'Cabinets/Employer/CompanyOperationsTest.php')], [browser('employer-reports')]),
    api: stage(gates.api, [feature('ApiPerformance')]),
    frontend: stage([npm('check:types'), npm('lint')], gates.frontend.slice(2)),
    accessibility: stage(gates.accessibility, gates.visual),
    visual: stage(gates.visual),
    factories: stage([feature('Database')], [feature('Cabinets/CabinetMigrationDataTest.php')]),
    seeders: stage(gates.seeders, [feature('DatabaseSeederTest.php', 'GeographyImportTest.php'), browser('system-data', 'platform-dataset-sync')]),
    'seeder-idempotency': stage([featureFilter('Database/SystemSeederTest.php', 'test_reseed_fills_missing_defaults_and_preserves_admin_changes_and_stable_ids')]),
    testing: stage([phpTest('tests/Unit')], [phpTest('tests/Feature'), ...gates.browser]),
    deployment: stage([...gates.environment, ...gates.git, ['composer', 'validate', '--strict'], ['composer', 'check-platform-reqs', '--lock', '--no-dev']], [npm('check:types'), npm('build'), ...gates.security.slice(0, 2)]),
    backup: stage([[php, 'tools/execution/backup-policy.php']], [feature('Cabinets/Admin/AdminCabinetTest.php')]),
    performance: stage([feature('ApiPerformance')], gates.performance.slice(1)),
    automation: stage([[process.execPath, '--test', 'tools/execution/quality.test.mjs', 'tools/execution/protocol.test.mjs', 'tools/testing/fixture.test.mjs']], [...gates.environment, ...gates.documentation, ...gates.git]),
    isolation: stage([[process.execPath, '--test', 'tools/testing/fixture.test.mjs']]),
    final: stage(gates.environment),
};

const stagesByGroup = {
    AUDIT: 'audit', SEC: 'security', DB: 'database', API: 'api', PERF: 'performance', ENUM: 'enums', VAL: 'validation',
    I18N: 'translation-manager', GEO: 'geography', UI: 'design-system', PUBLIC: 'public-pages', AUTH: 'authentication',
    CANDIDATE: 'candidate', EMPLOYER: 'employer', JOB: 'job-details', ATS: 'ats', ADMIN: 'admin', CHAT: 'messaging',
    NOTIFY: 'notifications', SEO: 'seo', TEST: 'testing', DOCS: 'audit', CI: 'audit',
};

const taskOverrides = {
    'REL-107': 'deployment', 'REL-004': 'deployment', 'CLEAN-001': 'clean-assets', 'DOCS-005': 'release-journal',
    'REL-003': 'deployment',
    'REL-002': 'deployment', 'REL-005': 'deployment', 'REL-006': 'release-journal', 'REL-007': 'deployment', 'REL-008': 'deployment',
    'JOB-004': 'job-form-validation', 'JOB-005': 'job-forms', 'JOB-007': 'job-forms', 'JOB-008': 'job-forms',
    'JOB-009': 'occupation-tree', 'JOB-010': 'occupation-tree',
    'REL-012': 'mobile-release', 'REL-013': 'mobile-release', 'REL-014': 'release-journal', 'REL-015': 'mobile-release', 'REL-016': 'mobile-release', 'REL-017': 'deployment',
    'JOB-061': 'public-pages', 'UI-064': 'mobile-release', 'UI-065': 'public-pages', 'UI-066': 'place-labels', 'UI-067': 'public-pages', 'UI-068': 'regional-jobs', 'UI-069': 'mobile-release', 'UI-070': 'regional-jobs', 'UI-071': 'regional-jobs', 'UI-072': 'regional-jobs', 'UI-073': 'regional-jobs', 'UI-074': 'public-pages', 'UI-075': 'input-actions', 'UI-076': 'release-journal', 'UI-077': 'release-journal', 'UI-078': 'release-journal', 'UI-079': 'release-journal', 'UI-080': 'release-journal', 'UI-081': 'release-journal', 'UI-082': 'admin', 'UI-083': 'admin', 'UI-084': 'admin', 'UI-085': 'admin', 'AUDIT-090': 'authentication', 'UI-088': 'authentication', 'UI-096': 'authentication', 'UI-095': 'authentication', 'UI-094': 'authentication', 'UI-093': 'authentication', 'UI-092': 'authentication', 'UI-091': 'authentication', 'UI-090': 'authentication', 'UI-089': 'authentication', 'UI-087': 'authentication', 'UI-086': 'authentication',
    'UI-058': 'page-composition',
    'UI-056': 'contact-design', 'UI-057': 'vue-views', 'QA-090': 'vue-views',
    'UI-055': 'policy-pages',
    'UI-052': 'register-guide', 'UI-053': 'common-header', 'UI-054': 'common-header', 'REL-011': 'deployment',
    'UI-049': 'place-labels', 'UI-050': 'faq-library', 'UI-051': 'faq-library',
    'UI-042': 'page-composition', 'UI-043': 'account-layout', 'UI-044': 'icon-alignment',
    'UI-045': 'account-layout', 'UI-046': 'shared-styles', 'UI-047': 'account-layout', 'UI-048': 'page-composition',
    'UI-029': 'icons', 'UI-030': 'premium-visual', 'MED-001': 'avatars', 'MED-002': 'media',
    'ATS-002': 'interviews', 'DB-002': 'isolation', 'DB-004': 'seeders', 'DB-005': 'seeders', 'SEC-003': 'reports',
    'UI-005': 'platform-theme', 'UI-007': 'platform-pages', 'UI-009': 'menus', 'UI-010': 'public-header-order', 'UI-013': 'input-actions', 'VAL-002': 'candidate-headline-limit',
    'ADMIN-002': 'seeders', 'ADMIN-003': 'settings-revisions', 'ADMIN-004': 'platform-quality',
    'EMPLOYER-004': 'company-management', 'PUBLIC-003': 'company-management', 'DB-006': 'company-management', 'UI-015': 'header-language',
    'REL-009': 'deployment', 'REL-010': 'release-journal', 'JOB-039': 'salary-search',
    'I18N-039': 'header-selected-language', 'GEO-039': 'regional-jobs', 'AUTH-003': 'account-sessions', 'UI-039': 'search-layout',
    'UI-017': 'section-layouts', 'UI-018': 'header-selected-language',
    'UI-027': 'navigation-actions', 'UI-028': 'guest-header', 'REL-001': 'deployment',
    'VAL-003': 'platform-forms', 'VAL-004': 'platform-forms', 'UI-011': 'platform-theme', 'UI-012': 'premium-visual',
    'CI-003': 'automation', 'CI-004': 'dependencies', 'CI-005': 'automation',
};
export const stageForTask = (id) => taskOverrides[id] ?? stagesByGroup[id.split('-')[0]];
