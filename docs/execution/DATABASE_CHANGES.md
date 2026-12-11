# Миграции и целостность SQLite

[Миграция редактируемых связей профессий](../../database/migrations/2026_12_26_000110_allow_editing_occupation_links.php) добавляет признак активности к уже установленным связям. Прежние связи считаются активными. Выключенная администратором строка сохраняет тот же составной ключ при повторном посеве. На тестовой SQLite проверены обновление и откат с ранее созданной связью. Откат сохраняет строки и удаляет признак активности, поэтому снятые назначения снова становятся видимыми в предыдущей версии приложения.

[Миграция дерева профессий](../../database/migrations/2026_12_26_000100_add_occupation_reference_links.php) добавляет карту внешних URI, типизированные связи действующих справочных записей и индекс ветви. Для поиска сохранённой профессии используется виртуальный столбец SQLite в `job_form_details`. Новая миграция и повторный посев проверены на чистой тестовой SQLite. [Загрузка каталога](../reports/esco-reference-import.md#хранение-и-запуск)

Миграция `2026_12_24_030400_categorize_cabinet_notifications` добавляет категорию, идентификатор связанной записи, необязательную компанию и индекс по получателю, категории и идентификатору уведомления. Прежние строки получают категорию `system`. Настройки используют существующее поле `user_settings.data`. Фильтрация и отметки чтения сохраняют область получателя и выбранной компании.

10 декабря 2026 года. Исходная проверка `php artisan migrate:status --no-ansi` показала 68 применённых миграций. Проверка текущей базы в режиме `PRAGMA query_only=ON` вернула `quick_check=ok` и ноль нарушений внешних ключей. Исправления анкеты и формата работы используют действующую схему. При контрольном чтении состояния в рабочем дереве появились две ожидающие миграции из параллельной работы по переносу данных и календарю. В рабочей базе они оставались `Pending`.

Детали существующих связей, ограничений и индексов находятся в [аудите схемы](../reports/database-schema-audit.md). Изменения схемы проверяются на вновь созданных фикстурах. Рабочая SQLite проверяется на месте. Автоматические задания резервирования выключены.

| Миграция | Пакет | Состояние |
| --- | ---: | --- |
| [0001_01_01_000000_create_users_table](../../database/migrations/0001_01_01_000000_create_users_table.php) | 1 | Применена |
| [0001_01_01_000001_create_cache_table](../../database/migrations/0001_01_01_000001_create_cache_table.php) | 1 | Применена |
| [0001_01_01_000002_create_jobs_table](../../database/migrations/0001_01_01_000002_create_jobs_table.php) | 1 | Применена |
| [2026_01_28_095237_create_job_board_tables](../../database/migrations/2026_01_28_095237_create_job_board_tables.php) | 1 | Применена |
| [2026_01_28_095251_create_personal_access_tokens_table](../../database/migrations/2026_01_28_095251_create_personal_access_tokens_table.php) | 1 | Применена |
| [2026_02_12_123911_create_resume_alerts_table](../../database/migrations/2026_02_12_123911_create_resume_alerts_table.php) | 1 | Применена |
| [2026_02_12_123911_create_skills_tables](../../database/migrations/2026_02_12_123911_create_skills_tables.php) | 1 | Применена |
| [2026_02_16_103000_create_chat_tables](../../database/migrations/2026_02_16_103000_create_chat_tables.php) | 1 | Применена |
| [2026_12_20_000100_add_cabinet_columns_to_users_table](../../database/migrations/2026_12_20_000100_add_cabinet_columns_to_users_table.php) | 2 | Применена |
| [2026_12_20_000200_add_moderation_columns_to_job_listings_table](../../database/migrations/2026_12_20_000200_add_moderation_columns_to_job_listings_table.php) | 2 | Применена |
| [2026_12_20_000300_add_verification_columns_to_companies_table](../../database/migrations/2026_12_20_000300_add_verification_columns_to_companies_table.php) | 2 | Применена |
| [2026_12_20_000400_create_user_settings_table](../../database/migrations/2026_12_20_000400_create_user_settings_table.php) | 2 | Применена |
| [2026_12_20_000500_create_platform_settings_table](../../database/migrations/2026_12_20_000500_create_platform_settings_table.php) | 2 | Применена |
| [2026_12_20_000600_create_audit_logs_table](../../database/migrations/2026_12_20_000600_create_audit_logs_table.php) | 2 | Применена |
| [2026_12_20_000700_create_security_events_table](../../database/migrations/2026_12_20_000700_create_security_events_table.php) | 2 | Применена |
| [2026_12_20_000800_create_reports_table](../../database/migrations/2026_12_20_000800_create_reports_table.php) | 2 | Применена |
| [2026_12_21_000000_enforce_unique_job_applications](../../database/migrations/2026_12_21_000000_enforce_unique_job_applications.php) | 2 | Применена |
| [2026_12_21_000001_add_conversation_company_context](../../database/migrations/2026_12_21_000001_add_conversation_company_context.php) | 2 | Применена |
| [2026_12_21_000002_add_job_matching_requirements](../../database/migrations/2026_12_21_000002_add_job_matching_requirements.php) | 2 | Применена |
| [2026_12_21_000003_add_vacancy_screening_questions](../../database/migrations/2026_12_21_000003_add_vacancy_screening_questions.php) | 2 | Применена |
| [2026_12_21_01000_create_admin_operations_tables](../../database/migrations/2026_12_21_01000_create_admin_operations_tables.php) | 2 | Применена |
| [2026_12_21_02000_create_candidate_career_tables](../../database/migrations/2026_12_21_02000_create_candidate_career_tables.php) | 2 | Применена |
| [2026_12_21_03000_create_company_recruitment_tables](../../database/migrations/2026_12_21_03000_create_company_recruitment_tables.php) | 2 | Применена |
| [2026_12_21_040000_add_registration_details_to_users_table](../../database/migrations/2026_12_21_040000_add_registration_details_to_users_table.php) | 3 | Применена |
| [2026_12_21_050000_create_job_form_details_table](../../database/migrations/2026_12_21_050000_create_job_form_details_table.php) | 3 | Применена |
| [2026_12_21_060000_add_candidate_workflow_data](../../database/migrations/2026_12_21_060000_add_candidate_workflow_data.php) | 3 | Применена |
| [2026_12_21_070000_add_chat_controls](../../database/migrations/2026_12_21_070000_add_chat_controls.php) | 4 | Применена |
| [2026_12_21_080000_create_geography_tables](../../database/migrations/2026_12_21_080000_create_geography_tables.php) | 5 | Применена |
| [2026_12_21_081000_add_company_profile_geography](../../database/migrations/2026_12_21_081000_add_company_profile_geography.php) | 5 | Применена |
| [2026_12_21_082000_index_geography_city_search](../../database/migrations/2026_12_21_082000_index_geography_city_search.php) | 5 | Применена |
| [2026_12_21_090000_index_recruitment_search_lookups](../../database/migrations/2026_12_21_090000_index_recruitment_search_lookups.php) | 6 | Применена |
| [2026_12_21_100000_create_recruitment_offers_table](../../database/migrations/2026_12_21_100000_create_recruitment_offers_table.php) | 8 | Применена |
| [2026_12_22_000100_register_supported_interface_languages](../../database/migrations/2026_12_22_000100_register_supported_interface_languages.php) | 7 | Применена |
| [2026_12_22_000200_add_rich_text_to_public_content](../../database/migrations/2026_12_22_000200_add_rich_text_to_public_content.php) | 9 | Применена |
| [2026_12_22_000300_add_rich_text_to_recruitment_offers](../../database/migrations/2026_12_22_000300_add_rich_text_to_recruitment_offers.php) | 10 | Применена |
| [2026_12_22_000400_index_candidate_application_timeline](../../database/migrations/2026_12_22_000400_index_candidate_application_timeline.php) | 15 | Применена |
| [2026_12_22_000500_add_delivery_key_to_cabinet_notifications](../../database/migrations/2026_12_22_000500_add_delivery_key_to_cabinet_notifications.php) | 11 | Применена |
| [2026_12_22_000600_create_resume_write_requests](../../database/migrations/2026_12_22_000600_create_resume_write_requests.php) | 15 | Применена |
| [2026_12_22_000700_add_account_deletion_state](../../database/migrations/2026_12_22_000700_add_account_deletion_state.php) | 15 | Применена |
| [2026_12_22_010000_add_editor_documents_to_recruitment_content](../../database/migrations/2026_12_22_010000_add_editor_documents_to_recruitment_content.php) | 12 | Применена |
| [2026_12_23_000000_add_idempotency_to_applications](../../database/migrations/2026_12_23_000000_add_idempotency_to_applications.php) | 15 | Применена |
| [2026_12_24_000100_add_search_index](../../database/migrations/2026_12_24_000100_add_search_index.php) | 15 | Применена |
| [2026_12_24_000200_add_feed_indexes](../../database/migrations/2026_12_24_000200_add_feed_indexes.php) | 15 | Применена |
| [2026_12_24_000300_store_exact_salary_amounts](../../database/migrations/2026_12_24_000300_store_exact_salary_amounts.php) | 15 | Применена |
| [2026_12_24_000400_index_company_job_timeline](../../database/migrations/2026_12_24_000400_index_company_job_timeline.php) | 15 | Применена |
| [2026_12_24_000500_enforce_unique_skill_links](../../database/migrations/2026_12_24_000500_enforce_unique_skill_links.php) | 15 | Применена |
| [2026_12_24_000600_create_skill_synonyms_table](../../database/migrations/2026_12_24_000600_create_skill_synonyms_table.php) | 15 | Применена |
| [2026_12_24_000700_guard_company_relations](../../database/migrations/2026_12_24_000700_guard_company_relations.php) | 15 | Применена |
| [2026_12_24_000800_normalize_reference_catalogs](../../database/migrations/2026_12_24_000800_normalize_reference_catalogs.php) | 15 | Применена |
| [2026_12_24_000900_link_recruitment_rejection_reasons](../../database/migrations/2026_12_24_000900_link_recruitment_rejection_reasons.php) | 15 | Применена |
| [2026_12_24_001000_add_two_factor_authentication_to_users](../../database/migrations/2026_12_24_001000_add_two_factor_authentication_to_users.php) | 15 | Применена |
| [2026_12_24_001100_add_resume_version_language_and_activity_index](../../database/migrations/2026_12_24_001100_add_resume_version_language_and_activity_index.php) | 13 | Применена |
| [2026_12_24_001200_add_employer_candidate_collections](../../database/migrations/2026_12_24_001200_add_employer_candidate_collections.php) | 15 | Применена |
| [2026_12_24_001300_expand_company_profile](../../database/migrations/2026_12_24_001300_expand_company_profile.php) | 15 | Применена |
| [2026_12_24_001400_extend_company_teams](../../database/migrations/2026_12_24_001400_extend_company_teams.php) | 15 | Применена |
| [2026_12_24_001500_index_vacancy_favorites](../../database/migrations/2026_12_24_001500_index_vacancy_favorites.php) | 15 | Применена |
| [2026_12_24_001600_add_candidate_search_lists](../../database/migrations/2026_12_24_001600_add_candidate_search_lists.php) | 15 | Применена |
| [2026_12_24_001700_create_contact_messages_table](../../database/migrations/2026_12_24_001700_create_contact_messages_table.php) | 14 | Применена |
| [2026_12_24_020000_create_translation_revisions](../../database/migrations/2026_12_24_020000_create_translation_revisions.php) | 16 | Применена |
| [2026_12_24_020100_extend_translation_languages_and_access](../../database/migrations/2026_12_24_020100_extend_translation_languages_and_access.php) | 16 | Применена |
| [2026_12_24_020200_create_translation_glossary](../../database/migrations/2026_12_24_020200_create_translation_glossary.php) | 16 | Применена |
| [2026_12_24_020300_create_translation_tasks](../../database/migrations/2026_12_24_020300_create_translation_tasks.php) | 17 | Применена |
| [2026_12_24_020400_create_platform_content_revisions](../../database/migrations/2026_12_24_020400_create_platform_content_revisions.php) | 17 | Применена |
| [2026_12_24_020500_create_translation_provider_credentials](../../database/migrations/2026_12_24_020500_create_translation_provider_credentials.php) | 17 | Применена |
| [2026_12_24_020600_add_localized_geography_descriptions](../../database/migrations/2026_12_24_020600_add_localized_geography_descriptions.php) | 18 | Применена |
| [2026_12_24_020700_localize_search_filter_references](../../database/migrations/2026_12_24_020700_localize_search_filter_references.php) | 19 | Применена |
| [2026_12_24_030000_add_terms_version_to_users](../../database/migrations/2026_12_24_030000_add_terms_version_to_users.php) | 20 | Применена |
| [2026_12_24_030100_create_onboarding_progress_table](../../database/migrations/2026_12_24_030100_create_onboarding_progress_table.php) | 20 | Применена |
| [2026_12_24_030200_create_deployment_data_links](../../database/migrations/2026_12_24_030200_create_deployment_data_links.php) | — | Ожидает применения |
| [2026_12_24_030300_extend_interview_schedule](../../database/migrations/2026_12_24_030300_extend_interview_schedule.php) | — | Ожидает применения |

Миграция `2026_12_24_030400_categorize_cabinet_notifications` добавляет `category` с начальным значением `system`, необязательные `related_id` и `company_id`, внешний ключ компании и индекс `user_id, category, id`. Проверка на сформированной SQLite сохранила идентификатор, содержимое и дату чтения прежней записи. Проверка внешних ключей прошла. В рабочей SQLite миграция остаётся `Pending`. [Миграция](../../database/migrations/2026_12_24_030400_categorize_cabinet_notifications.php) · [Проверка](../../tests/Feature/Cabinets/CabinetMigrationDataTest.php)

## Изоляция проверок

Командный протокол добавляет проверку новой файловой SQLite и SQLite в памяти. Перед записью сверяются путь базы, драйвер, сессии, кеш и фактические диски Laravel. После применения сверяются все миграции, `PRAGMA integrity_check` и `PRAGMA foreign_key_check`. Рабочий файл остаётся доступен для проверки чтением на месте. Изменений продуктовой схемы в задачах `CI-003` и `DB-002` нет. [Команды](COMMANDS.md#изолированные-данные)

`DB-003` добавляет диагностику новой SQLite с текущей схемой. Просмотр внешних ключей и индексов, план выборки и подсчёт нарушений выполняются в режиме чтения. Тесты сверяют контрольную сумму файла до и после диагностики. Изменений продуктовой схемы для этой задачи нет. [Команды](COMMANDS.md#изолированные-данные)

## Поисковые значения справочников

`2026_12_26_000120_prepare_eloquent_catalog_search` добавляет `directory_kind` странам, регионам и городам. Две записи справочников получают `search_terms`, который заполняется из подписей и синонимов источника. Миграция сохраняет исходные поля, заполняет проекцию локальной версией модели и удаляет производные поля при откате. Полный набор миграционных регрессий прошёл. В прикладных запросах по этим полям используется Eloquent, историческая цепочка установок пока выявляется строгой проверкой. [Отчёт](../reports/eloquent-only-database-modernization.md#справочники-география-и-перенос-данных-11-декабря-2026-года)

## Модельная диагностика SQLite

Проверка внешних ключей, физической целостности и индексов читает встроенные источники через модели. На подготовленной фикстуре сверены существующие метаданные и сохранность установленных триггеров. На рабочем локальном файле в режиме чтения подтверждена регистрация всех миграций, отмеченных строгим аудитом. Схема и исторические файлы текущим изменением не менялись. [Отчёт](../reports/eloquent-only-database-modernization.md#модельная-диагностика-sqlite-и-счётчики-навыков)
