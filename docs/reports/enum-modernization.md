# Модернизация фиксированных значений JobBoard

Работы начаты 10 декабря 2026 года в существующем рабочем дереве `main`. Перечисления применены в действующих сценариях с сохранением строковых кодов HTTP и SQLite. Список реализованных изменений и границы проверки приведены ниже. Примеры кодов из запроса сверены с реальным хранением и опубликованными контрактами.

## Аудит и принятые решения

- Первичная инвентаризация охватила 1416 PHP-файлов, 208 JS, 14 MJS, 55 TS и 222 Vue-файла в рабочих исходниках, инструментах, тестах и историях Storybook. Поиск выделил фиксированные наборы, литералы в запросах и вариантах форм, дефолты, ключи статусов и числовые пороги. Разбор скриптов и шаблонов Vue прошёл без синтаксических ошибок. Места в тестах, миграциях, технических протоколах, переводах и сторонних контрактах оценивались с учётом их назначения.
- Действующая SQLite открывалась на месте через подключение только для чтения. Проверены целостность, внешние ключи, значения скалярных casts, JSON с назначенными разрешениями и источники проекции статуса отклика. Строгие ограничения таблицы вакансий и порядок публичной выдачи сохранены. План использует существующий индекс `job_listings_public_listing`. В действующей базе встречались прежние `active`, `approved`, `seeker`, `employer` и коды истории откликов. Для пустых групп использованы свежие тестовые фикстуры. Преобразование существующих записей и новые миграции данных для реализованных casts не потребовались.
- Роли платформы, административные уровни и роли компании имеют отдельные типы. `CompanyPermission` описывает поддерживаемые системные права. Назначение остаётся отдельной операцией со своей проверкой полномочий, текущей компании и назначенных вакансий. Обычная форма команды использует серверный список делегируемых ролей. Передача владельца остаётся отдельной операцией.
- Управляемые справочники занятости, форматов работы, договоров, образования, профессий, навыков, стран, регионов, населённых пунктов, валют и языков сохраняют свои ключи и модели данных. Названия и порядок этапов ATS, категории резерва и причины отказа остаются управляемыми записями. `JobWorkMode` описывает три существующих сокращения поиска, а редактор вакансии принимает активные значения управляемого справочника формата работы и сохраняет ранее выбранный код после его деактивации.

## Хранение и переходы процессов

| Процесс | Типы и совместимость | Переходы и права |
| --- | --- | --- |
| Вакансия | `JobStatus` покрывает хранимые `active` и `closed`. `JobLifecycle` вычисляется по признакам записи. `ModerationStatus` хранит прежние коды модерации. | Черновик, пауза и закрытие допускают публикацию при выполнении условий. Повтор публикации активной вакансии и повтор приостановки сохраняют идемпотентность. Закрытие и продление учитывают состояние и сроки. Архив завершает жизненный цикл исходной записи. Копирование создаёт отдельный черновик. |
| Отклик | `ApplicationStatus` сохраняет старые статусы и историю ATS. `CandidateApplicationStatus` описывает нормализованное представление кандидата, включая `submitted` и `reviewing`. | Работодатель меняет доступный этап своей компании через существующую операцию. Правила назначения, причины отказа и приватная история обновляются в предметном слое. Отзыв и статусы действий с предложением имеют отдельные пути. |
| Собеседование | `InterviewStatus` и `InterviewFormat` сохраняют значения `invited`, `accepted`, `reschedule_requested`, `remote` и другие действующие коды. | Приглашение допускает ответ соискателя, дальнейшую координацию и завершение. Отменённое или завершённое собеседование закрыто для повторного открытия. Повтор той же операции отмены или завершения идемпотентен. Отказавшегося кандидата работодатель может пригласить на перенесённую встречу по действующим правилам. |
| Предложение | `OfferStatus` и отдельные команды и ответы сохраняют согласование до отправки и различают отзыв, отказ и истечение. | `draft → pending / withdrawn`, `pending → approved / draft / withdrawn`, `approved → sent / withdrawn`, `sent → accepted / declined / expired / withdrawn`. В действиях проверяются актуальная версия, права и состояние отклика. |
| Команда и верификация | Членство и приглашение используют один ролевой тип. Статус приглашения отличает `pending`, `accepted`, `expired`, `revoked`. Статус проверки компании использует действующую проекцию, включая `documents_requested`. | Активация членства требует действующего приглашения и совпадения получателя. Верификация и ограничение публикации выполняются через отдельные административные команды. |
| Задачи и оценка | `TaskStatus` сохраняет `open / in_progress / done`, приоритет использует `TaskPriority`, рейтинг использует целые `1…5`. | Выдача, обновление и видимость выполняются в области текущей компании и полномочий. Переход задачи сохраняет действующий контракт. |
| Резюме | `ResumeVisibility` читает исторические `applications` и `shared`. Запись и выдача нормализуют их до `applications_only` и `discoverable`. Версия использует nullable `ResumeTemplate` и `ResumeFormat`. | Переход к закрытой видимости отзывает выданный доступ, ранее поданная версия сохраняет контракт отклика. Приватный PDF и DOCX проверяются по содержимому. Поддерживаемый формат не означает прохождение антивирусной проверки. |
| Настройки приватности и дайджеста | JSON хранит прежние коды, включая алиасы аудитории и `off / daily / weekly`. | Доступ проверяется по действующей компании, видимости поля и истории откликов. Поле резюме имеет собственный ограниченный набор режимов. |
| Модерация и отчётность | `ReportStatus`, `ReportPriority`, `ExportFormat`, `RecruitmentReportGroup` и `RecruitmentMetric` ограничивают допустимые значения. | Переоткрытие жалобы сохраняет действующий контракт. Экспорт строит SQL только из известных групп и экспортирует разрешённые столбцы. |

## Генерация, локализация и библиотеки

- `composer enums:generate` собирает `as const` и одноимённые типы в `resources/js/generated/enums/index.ts`. Команда `composer enums:check` сравнивает содержимое без записи и проверяет подписи всех опубликованных вариантов. PHP задаёт также подмножества `ApplicationStatusPipeline`, `InterviewStatusUpcoming` и наборы публичного справочника. CI контролирует синхронизацию с PHP и экспортом OpenAPI.
- `GET /api/v1/public/enums` отдаёт список групп. `GET /api/v1/public/enums/{enumGroup}` отдаёт локализованные пары `value` и `label` по явному реестру. Совпадающее гостевое представление поддерживает 304, язык и тип содержимого участвуют в ETag. Для Vue используется обычный маршрут загрузки группы `enums`. Общие формы принимают стабильные коды. `EnumSelect` и генератор вариантов переиспользуют `FormSelect`. Статусы вакансий используют `UiStatusBadge`, семантический токен, текст и зарегистрированный Lucide-значок.
- В `lang/{de,en,es,et,fr,it,lt,lv,pl,pt,ru,uk}/enums.php` добавлены группы `enums.job_search_status.*`, `enums.job_search_sort.*`, `enums.language_proficiency.*`, `enums.resume_template.*`, `enums.resume_visibility.*`, `enums.salary_period.*` и `enums.work_mode.*`. Интерфейсные словари дополнены ключом `employer.verification.documentsRequested` для всех встроенных языков. Для существующих внутренних вариантов продолжают работать предметные словари.
- Добавлены dev-зависимости `spatie/laravel-typescript-transformer 3.3.0` с `spatie/typescript-transformer 3.3.1` и `dedoc/scramble 0.13.55`. Spatie используется для чтения и преобразования PHP, Scramble для схем перечислений внутри текущего контролируемого генератора OpenAPI. Служебные маршруты Scramble не подключаются. В lock-файл также добавлены `jetbrains/phpstorm-stubs 2026.2`, `phpstan/phpdoc-parser 2.6.1`, `roave/better-reflection 6.75.0`, `spatie/file-system-watcher 1.2.1`, `spatie/laravel-package-tools 1.93.3` и `spatie/php-structure-discoverer 2.4.4`. [Spatie Laravel TypeScript Transformer](https://packagist.org/packages/spatie/laravel-typescript-transformer) · [Scramble](https://packagist.org/packages/dedoc/scramble)
- Действующие `sandermuller/laravel-fluent-validation 1.54.0`, `larastan/larastan 3.16.0`, `rector/rector 2.9.4` и `laravel/pint 1.32.3` сохранены. Composer разрешил новые зависимости без смены прежних пакетов. Текущий `spatie/laravel-data 4.23.1` совместим с Laravel 13 по ограничению пакета. Существующие DTO и проверяемые схемы OpenAPI покрывают эту границу. [Fluent Validation](https://packagist.org/packages/sandermuller/laravel-fluent-validation) · [Laravel Data](https://packagist.org/packages/spatie/laravel-data)

## Границы выполненного

Инвентаризация включала все рабочие файлы, а внедрение сосредоточено на подтверждённых бизнес-наборах. В оставшемся коде встречаются строки, требующие отдельного предметного решения. Полная миграция каналов уведомлений, типов сообщений и дополнительных аналитических фильтров, а также сплошное удаление литералов во всех Vue-страницах остаются открытыми. Состояния антивирусного сканирования, автоматического резервирования, импорта и асинхронного экспорта требуют соответствующих рабочих процессов. Генератор контролирует полноту переводов опубликованного справочника. Покрытие единым каталогом всех внутренних пользовательских названий остаётся открытым. Сквозная проверка не заменяет проверку конкретных наборов данных на целевом хостинге.

## Изменённые перечисления и файлы

### Добавленные перечисления

| Каталог | Файлы |
| --- | --- |
| `app/Enums/Analytics` | `DashboardPeriod.php` |
| `app/Enums/Applications` | `CandidateApplicationStatus.php` |
| `app/Enums/CandidateProfiles` | `JobSearchStatus.php`, `LanguageProficiency.php`, `ProfileEntryType.php`, `RemoteWorkPreference.php` |
| `app/Enums/Candidates` | `CandidateAdminStatus.php`, `CandidateSearchMode.php`, `SkillProficiency.php` |
| `app/Enums/Companies` | `CompanyCatalogSort.php`, `CompanyMediaType.php`, `CompanyVerificationStatus.php` |
| `app/Enums/CompanyTeams` | `CompanyInvitationStatus.php`, `CompanyPermission.php` |
| `app/Enums/ContentManagement` | `ContactMessageStatus.php` |
| `app/Enums/Geography` | `LocationKind.php`, `LocationSort.php` |
| `app/Enums/Identity` | `AuthenticationAttempt.php`, `UserRole.php` |
| `app/Enums/JobOffers` | `OfferStatus.php` |
| `app/Enums/Jobs` | `ApplicationMethod.php`, `JobAdminSort.php`, `JobContactVisibility.php`, `JobDateFilter.php`, `JobDraftStatus.php`, `JobLifecycle.php`, `JobManagementSort.php`, `JobPriority.php`, `JobScheduleType.php`, `JobSearchSort.php`, `JobWorkMode.php`, `MatchingSalaryPeriod.php`, `ProbationPeriodUnit.php`, `SalaryPeriod.php`, `SalaryTaxType.php`, `ScreeningQuestionType.php` |
| `app/Enums/Localization` | `PublicEnumGroup.php` |
| `app/Enums/Moderation` | `ReportPriority.php` |
| `app/Enums/Notifications` | `CandidateActivityKind.php`, `DigestFrequency.php` |
| `app/Enums/Recruitment` | `ScorecardRating.php` |
| `app/Enums/Reports` | `ExportFormat.php`, `RecruitmentMetric.php`, `RecruitmentReportGroup.php` |
| `app/Enums/Resumes` | `ResumeFormat.php`, `ResumeVisibility.php` |
| `app/Enums/Settings` | `ProfileAudience.php` |
| `app/Enums/System` | `SortDirection.php` |
| `app/Enums/Tasks` | `TaskPriority.php`, `TaskStatus.php` |
| `app/Enums/Users` | `AccountStatus.php`, `UserCatalogSort.php` |

### Обновлённые перечисления

`ApplicationStatus`, `BusinessModule`, `CompanyReviewAction`, `TeamMemberRole`, `Cabinet`, `DeviceTokenAbility`, `InterviewResponse`, `InterviewStatus`, `OfferAction`, `OfferResponse`, `JobCommand`, `ModerationStatus`, `ReportStatus`, `PrivacyRequestStatus`. Переиспользуемый `HasValues` извлекает значения из нативных cases. `ResumeTemplate` и `InterviewFormat` подключены к новым моделям и потребителям с прежними определениями cases.

### Заменённые списки и операционные литералы

Удалены дублирующие списки `JobFormValidation::PRIORITIES`, `SALARY_PERIODS`, `SALARY_BASES`, `WORK_FORMATS`, `CONTACT_VISIBILITIES`, `SCHEDULE_TYPES`, `PROBATION_LIMITS`, `ScreeningQuestions::TYPES` и `JobCommand::bulkValues()`. Их места заняли предметные cases, правила числовых единиц или действующие справочники. В командах и ролях компании удалены `CompanyAccess::ROLES`, `CompanyAccess::ABILITIES` и `CompanyMedia::TYPES`. Для резюме удалены `Resume::ACCEPTED_VISIBILITIES` и `Resume::DISCOVERABLE`. Типами заменены `ValidLanguageLevel::LEVELS`, `ProfileSchema::ENTRY_TYPES`, `WorkPreferences::SALARY_PERIODS`, `SEARCH_STATUSES`, `REMOTE_PREFERENCES`, `TaskInput::STATUSES`, `TaskInput::PRIORITIES`, `RecruitmentReportDefinition::METRICS` и `RecruitmentOffer::ACTIVE`.

В сравнении, фильтрации, расчётах и сериализации заменены буквальные коды из таблицы переходов, диапазоны рейтинга и числа дней в новом поиске, форматы отчётов и резюме, ключи сортировки и направления, статусы обработки обращений и коды активности соискателя. Конкретные значения отражены в [сгенерированном перечне](../../resources/js/generated/enums/index.ts). Оставшиеся проходы через строку выполняются на границах JSON, SQLite и HTTP.

### Модели, запросы, правила, операции, ресурсы, выборки и тестовые данные

| Каталог | Изменённые файлы |
| --- | --- |
| `app/Actions/Applications` | `RecordResumeDownload.php`, `SubmitApplication.php` |
| `app/Actions/AtsPipeline` | `AssignApplication.php`, `MarkApplicationViewed.php`, `TransitionApplicationStage.php`, `UpdatePipelineStages.php` |
| `app/Actions/Candidates` | `InviteCandidate.php`, `ViewCandidateProfile.php` |
| `app/Actions/Companies` | `ManageCompanyMedia.php` |
| `app/Actions/CompanyTeams` | `AcceptTeamInvitation.php`, `InviteTeamMember.php`, `RevokeTeamInvitation.php`, `TransferCompanyOwnership.php`, `UpdateTeamMember.php` |
| `app/Actions/Identity` | `AuthenticateCredentials.php`, `ManageTwoFactorAuthentication.php`, `PasswordRecovery.php`, `RegisterUser.php`, `VerifyAccountEmail.php` |
| `app/Actions/Interviews` | `CancelInterview.php`, `CompleteInterview.php`, `RespondToInterview.php` |
| `app/Actions/JobOffers` | `ChangeRecruitmentOfferState.php`, `CreateRecruitmentOffer.php`, `MoveApplicationStage.php`, `RespondToRecruitmentOffer.php`, `UpdateRecruitmentOffer.php` |
| `app/Actions/Jobs` | `CopyJob.php`, `CreateJob.php`, `DeleteJobDraft.php`, `ModerateJob.php`, `PauseJob.php`, `UpdateJob.php` |
| `app/Actions/Moderation` | `UpdateReport.php` |
| `app/Actions/Recruitment` | `UpdateJobRecruitment.php` |
| `app/Actions/Resumes` | `DuplicateResume.php`, `ManageResumeGrant.php`, `UpdateResume.php` |
| `app/Actions/Users` | `ChangeUserRole.php`, `DeleteCandidateAccount.php`, `ReviewPrivacyRequest.php` |
| `app/Http/Requests/Administration` | `DashboardFiltersRequest.php` |
| `app/Http/Requests/Applications` | `SearchAdminApplicationsRequest.php` |
| `app/Http/Requests/AtsPipeline` | `UpdatePipelineStagesRequest.php` |
| `app/Http/Requests/CandidateProfiles` | `SearchProfileEntriesRequest.php`, `StoreProfileEntryRequest.php`, `UpdateWorkPreferencesRequest.php` |
| `app/Http/Requests/Candidates` | `AdminCandidateCatalogRequest.php` |
| `app/Http/Requests/Companies` | `CompanyMediaRequest.php`, `SearchAdminCompaniesRequest.php` |
| `app/Http/Requests/CompanyTeams` | `EligibleTeamMembersRequest.php`, `TeamMemberRequest.php` |
| `app/Http/Requests/ContentManagement` | `ListContactMessagesRequest.php` |
| `app/Http/Requests/Geography` | `SearchLocationsRequest.php` |
| `app/Http/Requests/Identity` | `IssueScopedClientTokenRequest.php`, `RegistrationRequest.php` |
| `app/Http/Requests/Interviews` | `CandidateInterviewResponseRequest.php`, `InterviewRequest.php`, `UpdateInterviewRequest.php` |
| `app/Http/Requests/JobOffers` | `RecruitmentOfferActionRequest.php`, `RespondRecruitmentOfferRequest.php` |
| `app/Http/Requests/Jobs` | `BulkJobActionRequest.php`, `EmployerJobsRequest.php`, `JobActionRequest.php`, `JobDiscoveryRequest.php`, `JobMatchingRules.php`, `PublishJobFormRequest.php`, `SearchAdminJobsRequest.php`, `UpdateJobRequest.php` |
| `app/Http/Requests/Messaging` | `StartConversationRequest.php` |
| `app/Http/Requests/Moderation` | `ModerateCompanyRequest.php`, `UpdateReportRequest.php` |
| `app/Http/Requests/Recruitment` | `SaveScorecardRequest.php`, `UpdateJobRecruitmentRequest.php` |
| `app/Http/Requests/Reports` | `RecruitmentExportRequest.php` |
| `app/Http/Requests/Resumes` | `ResumeDocumentRequest.php`, `UpdateResumeRequest.php` |
| `app/Http/Requests/SystemHealth` | `ShowSystemHealthRequest.php` |
| `app/Http/Requests/Tasks` | `RecruitmentTaskIndexRequest.php`, `StoreRecruitmentTaskRequest.php` |
| `app/Http/Requests/Users` | `AdminUserCatalogRequest.php`, `ResolvePrivacyRequest.php`, `StorePrivacyRequest.php`, `UserAdminAction.php` |
| `app/Http/Resources/Analytics` | `RecruitmentAnalyticsResource.php` |
| `app/Http/Resources/Applications` | `ApplicationSummaryResource.php` |
| `app/Http/Resources/Applications/Admin` | `ApplicationAdminResource.php` |
| `app/Http/Resources/Applications/Candidate` | `ApplicationResource.php` |
| `app/Http/Resources/Applications/Employer` | `ApplicationEmployerResource.php` |
| `app/Http/Resources/AtsPipeline` | `PipelineStageResource.php` |
| `app/Http/Resources/Candidates` | `CandidateDirectoryResource.php`, `CandidateEmployerResource.php` |
| `app/Http/Resources/Companies/Admin` | `CompanyAdminResource.php` |
| `app/Http/Resources/CompanyTeams` | `CompanyTeamResource.php`, `TeamInvitationPreviewResource.php`, `TeamInvitationResource.php`, `TeamMemberResource.php` |
| `app/Http/Resources/Identity` | `LegacyAccountResource.php` |
| `app/Http/Resources/Interviews` | `InterviewResource.php` |
| `app/Http/Resources/JobOffers/Candidate` | `OfferSummaryResource.php`, `RecruitmentOfferResource.php` |
| `app/Http/Resources/JobOffers/Employer` | `RecruitmentOfferSummaryResource.php` |
| `app/Http/Resources/Jobs` | `JobEmployerResource.php`, `JobListResource.php`, `JobManagementResource.php` |
| `app/Http/Resources/Jobs/Admin` | `JobAdminResource.php` |
| `app/Http/Resources/Jobs/Candidate` | `JobCardStateResource.php` |
| `app/Http/Resources/Localization` | `EnumGroupResource.php` |
| `app/Http/Resources/Recruitment` | `EmployerDashboardResource.php` |
| `app/Http/Resources/Reports` | `RecruitmentReportResource.php` |
| `app/Http/Resources/Resumes/Candidate` | `EmployerResumeGrantResource.php`, `ResumeFileResponse.php`, `ResumeResource.php`, `ResumeVersionResource.php` |
| `app/Http/Resources/Users/Admin` | `UserAdminResource.php`, `UserCatalogCsv.php` |
| `app/Models/Applications` | `Application.php` |
| `app/Models/CompanyTeams` | `CompanyInvitation.php`, `CompanyMember.php` |
| `app/Models/Interviews` | `RecruitmentInterview.php` |
| `app/Models/JobOffers` | `RecruitmentOffer.php` |
| `app/Models/Jobs` | `JobFormDetails.php`, `JobListing.php` |
| `app/Models/Resumes` | `Resume.php`, `ResumeGrant.php`, `ResumeVersion.php` |
| `app/Models/Settings` | `UserSetting.php` |
| `app/Models/Users` | `User.php` |
| `app/Queries/Administration` | `DashboardOverview.php` |
| `app/Queries/Analytics` | `DashboardStatistics.php`, `RecruitmentAnalyticsQuery.php`, `RecruitmentMetrics.php` |
| `app/Queries/Applications` | `AdminApplications.php`, `CandidateApplications.php` |
| `app/Queries/Candidates` | `AdminCandidateCatalog.php`, `CandidateDashboard.php` |
| `app/Queries/Companies` | `AdminCompanyCatalog.php` |
| `app/Queries/CompanyTeams` | `CompanyTeam.php` |
| `app/Queries/Geography` | `SearchLocationsQuery.php` |
| `app/Queries/Interviews` | `InterviewQuery.php` |
| `app/Queries/JobOffers` | `RecruitmentOffers.php` |
| `app/Queries/Jobs` | `AdminJobs.php`, `JobFormQuery.php`, `JobManagementQuery.php`, `JobQuery.php` |
| `app/Queries/Moderation` | `ReportedContent.php` |
| `app/Queries/Recruitment` | `WorkspaceQuery.php` |
| `app/Queries/Tasks` | `RecruitmentTasks.php` |
| `app/Rules/CandidateProfiles` | `ProfileSchema.php`, `ValidLanguageLevel.php` |
| `app/Rules/Candidates` | `CandidateSearchFilters.php` |
| `app/Rules/JobOffers` | `ValidApplicationStatusTransition.php` |
| `app/Rules/Jobs` | `JobFormRules.php`, `JobFormValidation.php` |
| `app/Rules/Reports` | `RecruitmentReportDefinition.php` |
| `app/Rules/Resumes` | `ResumeFields.php`, `ValidResumeFile.php` |
| `app/Rules/Tasks` | `TaskInput.php` |
| `database/factories/Applications` | `ApplicationFactory.php` |
| `database/factories/CompanyTeams` | `CompanyMemberFactory.php` |
| `database/factories/Interviews` | `RecruitmentInterviewFactory.php` |
| `database/factories/JobOffers` | `RecruitmentOfferFactory.php` |
| `database/factories/Jobs` | `JobListingFactory.php` |
| `database/factories/Resumes` | `ResumeFactory.php`, `ResumeVersionFactory.php` |
| `database/factories/Users` | `UserFactory.php` |
| `database/seeders` | `AdminSeeder.php`, `HiringScenarioSeeder.php` |

### Vue с новыми источниками вариантов и статусов

| Каталог | Компоненты |
| --- | --- |
| `resources/js/components/applications` | `CandidateOfferPanel.vue`, `JobApplicationDialog.vue`, `OfferPanel.vue` |
| `resources/js/components/companies` | `CompanyMediaEditor.vue` |
| `resources/js/components/forms` | `EnumSelect.vue` |
| `resources/js/components/jobs` | `JobCard.vue`, `JobSearchCatalog.vue` |
| `resources/js/components/resumes` | `ResumeBuilder.vue` |
| `resources/js/modules/applications/pages` | `ApplicationView.vue`, `CandidateApplicationsView.vue` |
| `resources/js/modules/candidate-preferences/pages` | `PreferencesView.vue` |
| `resources/js/modules/candidate-profile/pages` | `CandidateDetail.vue` |
| `resources/js/modules/companies/components` | `TeamActivityPanels.vue` |
| `resources/js/modules/companies/pages` | `CompanyForm.vue`, `CompanyInvitationView.vue`, `TeamView.vue` |
| `resources/js/modules/identity/pages` | `RegisterView.vue` |
| `resources/js/modules/interviews/pages` | `CalendarView.vue`, `InterviewsView.vue` |
| `resources/js/modules/jobs/components` | `JobFilters.vue`, `JobManagementDialog.vue` |
| `resources/js/modules/jobs/components/editor` | `JobApplication.vue`, `JobCompensation.vue`, `JobConditions.vue`, `JobPreview.vue` |
| `resources/js/modules/jobs/pages` | `JobDetailView.vue`, `JobFormView.vue`, `JobIndex.vue`, `JobShow.vue`, `JobsView.vue` |
| `resources/js/modules/recruitment/components` | `ScorecardPanel.vue` |
| `resources/js/modules/recruitment/pages` | `PipelineView.vue`, `TasksView.vue` |
| `resources/js/modules/reports/pages` | `ReportsView.vue` |
| `resources/js/modules/resumes/pages` | `ResumesView.vue` |
| `resources/js/modules/settings/pages` | `CandidatePrivacyView.vue`, `EmployerSettingsView.vue` |

## Измерения

Две серии выполнены на этом компьютере командой `php tools/perf/measure.php --api=v1 --endpoint=jobs,applications --runs=20`. В каждой серии после прогрева запросы обрабатывались последовательно внутри HTTP-ядра. PHP 8.6.0, Laravel 13.46.0, SQLite 3.45.2. Идентичность синтетического набора подтверждена по отпечатку. Набор включает 840 пользователей, 1500 вакансий и 6000 откликов. Проверка `compare.php --strict` прошла. В сравниваемых прогонах действующая SQLite и файловые данные сохранили прежнее состояние. Параллельный разведочный прогон исключён из сравнения из-за одновременных проверок и их записей в кеш анализатора.

| Операция API v1 | HTTP | SQL-запросы | SQL p50, мс до → после | Время p50 / p95 / p99, мс до → после | Память, КиБ до → после | Ответ, байт |
| --- | --- | --- | --- | --- | --- | --- |
| `jobs.index` | 200 | 10 → 10 | 1.69 → 1.48 | 4.88 / 5.28 / 5.29 → 4.45 / 4.72 / 4.77 | 371.5 → 371.2 | 20340 |
| `jobs.index.page-100` | 200 | 10 → 10 | 4.17 → 3.59 | 7.72 / 8.54 / 8.55 → 6.71 / 7.04 / 7.05 | 403.5 → 403.2 | 20488 |
| `jobs.index.search` | 200 | 10 → 10 | 1.84 → 1.52 | 5.09 / 5.33 / 5.62 → 4.48 / 4.65 / 4.67 | 328.4 → 328.0 | 20037 |
| `jobs.index.boolean` | 200 | 4 → 4 | 0.66 → 0.54 | 1.92 / 2.12 / 2.15 → 1.76 / 1.94 / 2.1 | 129.4 → 130.1 | 614 |
| `jobs.index.category` | 200 | 11 → 11 | 0.99 → 0.85 | 3.96 / 4.39 / 4.49 → 3.67 / 3.78 / 3.8 | 326.0 → 325.5 | 20051 |
| `jobs.index.type` | 200 | 10 → 10 | 0.94 → 0.79 | 4.03 / 4.34 / 4.35 → 3.64 / 3.81 / 3.82 | 358.8 → 358.4 | 20191 |
| `jobs.index.combined` | 200 | 11 → 11 | 1.3 → 1.05 | 4.65 / 5.11 / 5.32 → 4.07 / 4.23 / 4.47 | 337.3 → 336.9 | 19277 |
| `jobs.show` | 200 | 10 → 10 | 0.2 → 0.18 | 1.22 / 1.41 / 1.58 → 1.12 / 1.21 / 1.26 | 86.1 → 86.1 | 1537 |
| `employer.applications` | 200 | 11 → 11 | 0.6 → 0.46 | 3.1 / 3.43 / 3.44 → 2.6 / 2.72 / 2.73 | 250.3 → 256.5 | 7240 |
| `seeker.applications` | 200 | 12 → 12 | 0.33 → 0.27 | 3.69 / 3.99 / 4.02 → 3.21 / 3.33 / 3.75 | 342.1 → 365.1 | 19247 |
| `seeker.applications.for-job` | 200 | 12 → 12 | 0.24 → 0.2 | 1.78 / 2.12 / 2.19 → 1.51 / 1.64 / 1.74 | 91.5 → 92.1 | 1712 |

Все замеренные ответы сохранили объём, статус и число SQL-запросов. Изменения времени отражают два локальных прогона и колебания окружения. Замер под конкурентной нагрузкой и парный замер на целевом хостинге остаются открытыми.

Микрозамер сравнил прежнее правило `Rule::in` с `Rule::enum` на допустимом коде резюме и прежнюю строковую нормализацию со считыванием Enum cast при сериализации. В одном процессе чередовались серии по 400 операций, SQL не выполнялся. Обе проекции формируют одинаковые 65 байт JSON.

| Вариант | p50, мкс | p95, мкс | p99, мкс |
| --- | --- | --- | --- |
| Валидация списка | 21.274 | 43.106 | 52.018 |
| Валидация Enum | 148.789 | 277.550 | 365.589 |
| Сериализация строки | 4.449 | 7.029 | 11.010 |
| Сериализация Enum | 5.211 | 8.438 | 8.683 |

Базовый чанк приложения по выводам Vite составлял 275,14 кБ и 98,39 кБ gzip. После подключения справочника и статусов — 275,47 кБ и 98,47 кБ gzip. Ленивая загрузка кабинетов сохраняется, проверка верхней границы исходного JS проходит.

Локальные измерения не подтверждают универсального выигрыша от Enum. Стабильность контракта, проверка типов и явные допустимые состояния остаются основной целью перехода.

## Проверки

- Полный PHPUnit прошёл на изолированной среде. Предметные проверки покрывают модельные casts, сохранение прежних скаляров, неизвестный ввод, nullable шаблон резюме, назначение прав, условные ответы, этапы найма, доступ к компании и термины отчётов. На новой SQLite искусственно внесённое неизвестное значение обнаружено инструментом аудита с ожидаемым отказом. На действующей базе проверка завершилась успешно.
- Vitest, TypeScript, ESLint, Stylelint, локализация, Vite и проверка архитектуры прошли. Проверены ограничения фильтра задач, наборы Enum в полях, локализованный статус и точные экспорты Lucide. В первой браузерной серии возник конфликт временного файла трассировки. Повторный полный Chromium прошёл, затем адресный проход проверил профиль и приватность после последнего изменения их правил.
- Прошли Rector dry-run, настроенный Larastan, аудит Fluent Validation, проверка OpenAPI, TypeScript из OpenAPI, проверка Enum-генерации и инвентаризации маршрутов. При обновлении инвентаризации зафиксированы также ранее добавленные маршруты обработки обращений. `composer check-platform-reqs` прошёл, `composer audit --locked` показал существующий заброшенный пакет без опубликованной уязвимости. Дополнительная проверка PHPStan на полном серверном дереве остаётся открытой.
