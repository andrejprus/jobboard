# Тестовый контракт модернизации JobBoard

> Архивный аудит на 9 декабря 2026 года. Числа, требования исходных проверок и ожидаемые изменения относятся к исходному коммиту. Действующие команды и сценарии перечислены в [руководстве по тестированию](../testing.md), текущий HTTP-контракт описан в [документации API](../api.md) и [реестре контрактов](../api-contracts/README.md).

Исторический документ 3 из 4 по узлу 1.1.3. Остальные части — `inventory.md`, `strings-inventory.md` и `plan.md`. Дата аудита — 2026-12-09. Анализ проводили в режиме чтения. Изменения затронули четыре Markdown-файла этого узла в `docs/migration/`.

READ означает результат чтения указанной строки. RAN — результат команды без записи данных, например подсчёта, поиска или сверки имён скриптом на Python. MEASURED означает число из замеров другой задачи в `docs/perf/`. UNVERIFIED — прогноз, который требовал бы запуска проверки или изменения кода.

На дату аудита не запускали проверки из `.unlazy/checks`, PHPUnit и Vitest. Условия исходной работы запрещали `build.mjs`, а другие проверки затрагивали контрольный отпечаток рабочей базы и `public/build`. Прогнозы падения тестов основаны на чтении утверждений и имеют пометку READ. Пометка RAN означает, что результат команды наблюдали непосредственно.

## 0. Исходное состояние тестов

| Факт | Значение | Подтверждение |
|---|---|---|
| Методы тестов PHP | 133 объявления `public function test_` в 24 файлах. Из них 121 метод в 20 файлах `tests/Feature` и 12 методов в 4 файлах `tests/Unit`. Всего 132 разных имени, одно встречается дважды | RAN, поиск по коду и подсчёт имён на Python |
| HTTP-запросы в тестах PHP | 173 вызова `getJson/postJson/putJson/deleteJson/patchJson`. Во всех указан буквальный путь `/api/...`. Имена маршрутов для построения URL не использовались | RAN, поиск `route(` в `tests/Feature` находит только имена методов тестов |
| Аутентификация в тестах PHP | 79 вызовов `Sanctum::actingAs` и 3 запроса с bearer-токеном (`withToken` в `AuthTest.php:53,225,234`) | RAN, поиск по коду |
| Файлы и тесты JavaScript | 16 файлов в `tests/js` плюс `helpers.js` и `setup.js`. 156 строк с `it(` или `test(` и один вызов `.each`, всего 157 мест вызова. Различных названий было 154 | RAN, поиск по коду и подсчёт на Python |
| Монтирование в тестах JavaScript | Все 113 рендеров проходили через `mountPage` в `tests/js/helpers.js:36-47`. Прямых вызовов `mount(` и `shallowMount` не было | RAN, поиск по коду |
| Подмена API в JavaScript | 13 файлов использовали `vi.mock('@/services/api', ...)`. Тесты JavaScript не обращались к серверу и не проверяли форму его ответов | RAN, поиск по коду |
| Проверки текста в JavaScript | 135 вызовов `toContain/toMatch` и 175 чтений `.text()`, с возможными пересечениями. Все литералы были английскими | RAN, поиск по коду |
| Проверки структуры DOM | В `resources/js` было 39 строк с атрибутом `data-test`. Тесты использовали 34 разных селектора `data-test` в 127 местах | RAN, поиск по коду |
| Реестры регрессий | В `.unlazy/bugs-php.json` было 16 записей B1–B16, ссылавшихся на 21 метод. В `.unlazy/bugs-js.json` было 24 записи F1–F24, ссылавшиеся на 41 название теста. Все имена присутствовали | RAN, сверка на Python |
| Критерии приёмки | 8 скриптов G1–G8 в `.unlazy/checks/` | READ |

Два свойства определяли риски рефакторинга.

1. Тесты PHP фиксировали исходный сетевой формат, включая буквальные пути, точные тела ответов, ключи стандартного пагинатора и английские строки. Тесты JavaScript фиксировали DOM и английский текст, подменяя сервер. Из-за отсутствия связующей проверки обе группы тестов могли проходить после удаления поля, которое SPA ещё читало. В § 7 предложен тест контракта для этого случая.
2. Проверки требовали 100% покрытия методов и операторов в `app/`, `database/factories`, `database/seeders` и `database/migrations` (`php-tests.mjs:54-66`), а также 100% покрытия функций в файлах `.js` и `.vue` (`js-tests.mjs:27-36`). Каждый новый класс, ветвь и миграция требовали запуска соответствующим тестом. Файлы TypeScript не входили ни в один из этих замеров.

## 1. Как обеспечивался тестовый контракт

Скрипты `.unlazy/checks/*.mjs` (G1–G7) и `live-smoke.sh` (G8) запускали наборы тестов и выполняли дополнительные проверки. В `lib.mjs:86-89` проверялось наличие записей B1–B16 и F1–F24. Строки `lib.mjs:107-116` проверяли, что каждый тест из `.unlazy/bugs-php.json` или `bugs-js.json` выполнен успешно в том же отчёте JUnit. Поиск выполнялся по точному имени, суффиксу ` > <title>` или условию `endsWith(title)` (`lib.mjs:111`).

- Реализацию регрессионного теста можно было менять, сохраняя имя метода или название. Переименование требовало обновления соответствующего JSON в том же изменении.
- Регрессионный тест должен был выполняться. Любой пропущенный тест приводил к сбою `php-tests.mjs:35` или `js-tests.mjs:24`.
- В таблице распределения задач не было отдельного владельца для `.unlazy/checks/**`, `.unlazy/bugs-*.json`, `phpunit.xml` и `tests/TestCase.php`. Эти файлы менял координатор или назначенный им исполнитель. Предложенные правки перечислены в § 6.

## 2. Критерии проверок и возможные конфликты при рефакторинге

| Проверка | Скрипт и строки | Исходное требование | Возможная причина сбоя при переносе | Предложенная правка |
|---|---|---|---|---|
| G1. Структура | `structure.mjs:6-8,10-16,18-19,23` | Каталоги `backend/` и `frontend/` запрещены. Обязательны 16 путей, в том числе `routes/api.php`, `app/Http/Controllers/Api`, `resources/js/app.js`, `resources/js/App.vue`, `vite.config.js`, `vitest.config.js`, `resources/css/tailwind.css` и `resources/scss/app.scss`. Вне `node_modules vendor .git .unlazy storage public` допускается ровно один `package.json` и один `composer.json` (`lib.mjs:44`) | Переименование точки входа в `main.ts`, переименование `App.vue` или смена расширения `vite.config.js` на `.ts` нарушали G1. Отдельный `package.json` для Playwright, например `e2e/package.json`, нарушал строку 19. При переносе маршрутов в `routes/api/v1/*.php` требовалось сохранить `routes/api.php`, а каталогу `app/Http/Controllers/Api` предстояло стать родителем `V1/` | Оставить прежние имена либо вместе с переименованием изменить `structure.mjs:10-16`. Playwright и инструменты используют корневой `package.json` |
| G2. Tailwind | `tailwind.mjs:11-17,105-112` | Команда `npm view` (строка 11) требует сети. Установленные пакеты Tailwind должны соответствовать последним версиям npm, а `package.json` — указывать `^latest`. Все классы в `.vue`, `.blade.php` и `.js` должны соответствовать Tailwind v4 | Проверка захватывала новые SEO-шаблоны Blade в `resources/views` (строка 106). Неподдерживаемый класс приводил к сбою. Обновление Tailwind требовало спецификации `^latest`. Без сети проверка не выполнялась | Координатор отмечает сетевую зависимость в `plan.md` |
| G3. Гигиена исходников | `hygiene.mjs:7-13,24-27` | Пять регулярных выражений проверяли `resources/js/**/*.vue\|js`. Прямой импорт axios допускался только в `services/api.js`. Проверка также искала `localStorage.getItem\|setItem('token'\|'user')`, литерал заголовка `Authorization`, хост localhost и блокирующий `alert(` | Файлы `.ts` в строке 24 отсутствовали. После миграции на TypeScript правила переставали действовать на перенесённый код. Строка 25 требовала больше 20 файлов `.vue\|.js`, и их число могло стать меньше | До миграции в 1.4.1 перенести пять правил в ESLint (`no-restricted-imports`, `no-restricted-syntax`) и архитектурную проверку 1.5.4. Затем координатор расширяет `hygiene.mjs:24` на `.ts` |
| G4. Маршруты | `routes.mjs:9-27` | После запуска приложения каждый маршрут с действием `Class@method` в `App\` должен указывать на существующий метод. Требовалось больше 20 маршрутов `api/` и выполнение условия `checked >= api` | Laravel представляет вызываемые контроллеры как `Class@__invoke` (`vendor/laravel/framework/src/Illuminate/Routing/RouteAction.php:94`), поэтому строка 15 их проверяла, а `method_exists($class,'__invoke')` давала успешный результат. Отрицательный контроль в строке 11 обращался к `App\Http\Controllers\Api\JobController::definitelyMissing`. После переноса класса `class_exists` возвращал бы ложь и контроль перестал бы подтверждать проверку метода. Маршруты с замыканиями пропускались в строке 15. Устаревшие псевдонимы увеличивали счётчик без нарушения проверки | В строке 11 указать класс, который существует после переноса. При необходимости отдельно запретить замыкания в маршрутах `api/` |
| G5. Тесты PHP | `php-tests.mjs:8-18,23-26,30-35,54-66,68,70-71` и `lib.mjs:33-42` | Требовался PHP 8.6.x по абсолютному пути (`lib.mjs:9-10`), рабочая база с пользователями (строка 18) и неизменный контрольный отпечаток базы (строка 71). Расширение pcov загружалось на процесс (строка 24). Проверка запрещала падения и пропуски тестов. Требовалось покрытие каждого метода (строка 58) и оператора (строка 66) в четырёх каталогах, включая `up()` и `down()` миграций, и наличие регрессионных имён (строка 68) | В R9–R11 описано, почему новые ветви требовали тестов, а миграции — рабочего `down()`. Проверка версии SQLite в миграции могла оставить непокрытую ветвь. Классы DTO, ресурсов и действий входили в покрытие. Путь PHP 8.6 и ini зависели от машины (INV-ARC-02). Этот аудит не запускал G5. Расширение pcov по умолчанию не загружалось и подключалось на процесс (`environment-compat.md:35,194`) | Координатор редактирует наборы и `<source>` в `phpunit.xml`. Перед настройкой CI в 1.5.5 планировалось адаптировать `lib.mjs:9-10,56` для переносимого запуска |
| G6. Тесты JavaScript | `js-tests.mjs:12-16,24,27-36,38-39` и `vitest.config.js:16,25` | Vitest должен проходить без пропусков. В отчёте о покрытии требовался каждый файл `.js\|.vue` из `resources/js` со 100% покрытия функций, свыше 50 функций суммарно и названия регрессионных тестов. `public/hot` оставался неизменным | Vitest включал только `tests/js/**/*.{test,spec}.js` (`vitest.config.js:16`), поэтому `*.test.ts` незаметно пропускался. В покрытие входили только `resources/js/**/*.{js,vue}` (строка 25), а проверка обходила лишь `.js\|.vue` (`js-tests.mjs:27`). Файлы `.ts` могли выйти из 100% покрытия без сбоя | До первого файла `.ts` узел 1.4.1 и координатор расширяют `vitest.config.js:16,25` на `{js,ts}`, `js-tests.mjs:27` на `\.(js\|ts\|vue)$` и обновляют `hygiene.mjs:24` и `source-hygiene.test.js:19` |
| G7. Сборка | `build.mjs:8,11-17` | Скрипт сначала удалял `public/build/manifest.json` (строка 8), затем выполнял `npm run build` и завершался с ошибкой при совпадении вывода с `warn\|warning`. Манифест должен был содержать `resources/css/tailwind.css`, `resources/scss/app.scss` и `resources/js/app.js` | Скрипт удалял манифест обслуживаемой копии сайта, поэтому исполнители узлов не запускали его. Ошибку вызывало любое предупреждение, в том числе о размере чанка, устаревшей настройке или Sass. При ленивой загрузке отдельных языков требовалось учесть лимит чанка или согласованно задать `build.chunkSizeWarningLimit`. Имя точки входа `resources/js/app.js` было зашито в условие | Этот скрипт запускал только координатор по одному разу на этапе |
| G8. Проверка работающего сайта | `live-smoke.sh:14-18,20-28,43-51,56,66-69,74-75` | На `https://jobboard.test` пути SPA отдавали оболочку. `/api/jobs`, `/api/jobs/{slug}` и справочники отвечали 200, включая `data[0].slug` и ключи `id,title,company,category,type,skills,status` (строки 21, 26). Проверялись настоящий вход, ответ `/api/user` с полями `role`, `skills` и `company` на верхнем уровне (строка 45), маршруты работодателя и соискателя, загрузка резюме с 201 и `application.resume_path`, ответ 200 на `GET /storage/$RESUME` (строка 69), доставка Mailpit и выход | Строка 69 фиксировала публичный URL резюме и закономерно падала при переносе файла в приватное хранилище. Строки 21–26 фиксировали оболочку `{data}` для списка и карточки вакансии. Строки 50, 55 и 61 обращались к спискам откликов как к массивам (`[0]['id']`, `a['job_id']`), поэтому `{data: [...]}` менял контракт. Строка 47 фиксировала 200 для четырёх списков работодателя, строка 56 — 403 для соискателя на `/api/candidates`. Скрипт выполнял вход с `password` и записывал токен, поэтому в рамках аудита его не запускали | Вместе с изменением контракта координатор обновляет строки 21–26, 45, 50–55, 61 и 69. Для строки 69 предложены успешное скачивание через сеанс работодателя (200) и отказ анонимному пользователю (401 или 403) |

## 3. Сопоставление известных ошибок с тестами (B1–B16, F1–F24)

В таблицах приведены точные названия из JSON. В последнем столбце указана проверка, которую могло затронуть запланированное изменение. Название регрессионного теста сохраняется по правилам § 1.

### 3.1 PHP (`.unlazy/bugs-php.json`)

| Идентификатор | Регрессионный тест | Файл | Запланированные изменения, которые касаются его | Риск |
|---|---|---|---|---|
| B1 | `test_regression_company_routes_are_implemented` | `CompanyTest.php` | Переход компаний на Resources и v1 | Исходные ключи пагинации в `CompanyTest.php:42-47` и `assertExactJson` на `:93,:147`. |
| B2 | `test_regression_update_job_route_is_implemented` | `JobTest.php:259` | `PUT /api/jobs/{id}` сохраняет адресацию по ID (`RoleAccessTest.php:31`). Правила переходят в отдельный класс Form Request. | `JobRequestsTest.php:36-50` создаёт классы запросов по имени. |
| B3 | `test_regression_store_job_strips_company_name_and_skills_from_the_insert` | `JobTest.php:171` | Операция и DTO создания вакансии. | DTO не передаёт `company_name` и `skills` в `create()` (`JobTest.php:171-193`). |
| B4 | `test_regression_destroy_job_by_employer_without_company_is_forbidden` | `JobTest.php:389` | Policy заменяет встроенную проверку. | Для работодателя с `company === null` сохраняется 403. |
| B5 | `test_regression_register_logs_the_spa_into_the_session` | `AuthTest.php` | Операция `RegisterUser`. | Создание сессии остаётся частью запроса регистрации. |
| B6 | `test_regression_login_regenerates_the_session_id` | `AuthTest.php` | Операция `LoginUser`. | Сохраняется `session()->regenerate()`. См. раздел 18 инвентаризации. |
| B7 | `test_regression_user_endpoint_includes_skills_and_company` | `AuthTest.php` | Ресурс `UserResource`. | `skills` и `company` остаются на верхнем уровне `/api/user`. G8 читает их в `live-smoke.sh:45`. |
| B8 | `test_regression_candidate_routes_require_an_employer_and_job_ownership`, `test_regression_employer_routes_reject_seekers_and_guests` | `CandidateTest.php`, `RoleAccessTest.php:37-57` | Проверка роли, Policies и структура ошибки. | Полные тела ошибок в `CandidateTest.php:166,175` и `RoleAccessTest.php:52`. |
| B9 | `test_regression_candidate_search_supports_boolean_queries`, `test_regression_skills_filter_accepts_arrays_and_comma_separated_ids_and_ranks_by_matches` | `CandidateTest.php` | Поиск FTS5, триграммы и общий поиск. | Сохраняются AND, OR, NOT, кавычки, `-term` и резервный `LIKE`. |
| B10 | `test_regression_match_always_returns_the_job_and_a_paginator`, `test_regression_match_orders_seekers_by_matched_skill_count` | `CandidateTest.php:192-198` | Ресурс кандидата и пагинация | `assertExactJsonStructure` закрепляет `job{id,title,slug}` и исходную структуру пагинации в `candidates`. |
| B11 | `test_regression_employers_cannot_apply_and_closed_jobs_reject_applications`, `test_regression_applying_twice_returns_409` | `ApplicationTest.php:85,91,105` | Операция подачи отклика, перечисления и формат ответа | 403/422/409 и точные сообщения; `Mail::assertNothingSent` при `:94,:108` |
| B12 | `test_regression_chat_requires_a_real_seeker_and_the_employers_own_job` | `ChatTest.php:58-83` | Операция чата и Policy. | Тот же файл закрепляет точные сообщения в `ChatTest.php:106,164,188`. |
| B13 | `test_regression_email_renders_markdown_and_links_to_the_employer_dashboard` | `JobAppliedMailTest.php:36-54` | Локализация писем и очередь | Регулярные выражения для `<h1>`, `<li><strong>Name:</strong>` и ссылки `button` закрепляют вывод шаблона `emails.job-applied` (`:30`). |
| B14 | `test_regression_seeder_runs_and_every_company_is_owned_by_an_employer`, `test_regression_company_factory_owner_is_an_employer_and_new_factories_exist` | `DatabaseSeederTest.php`, `FactoryTest.php` | Приведение `role` и `status` к перечислениям, размеры фикстур. | Точные количества в `DatabaseSeederTest.php:23-55`. См. 4.8. |
| B15 | `test_regression_spa_paths_that_merely_start_with_reserved_words_reach_the_spa` | `WebRoutesTest.php:32-37` | Серверные SEO-страницы Blade, `/api/v1` и защищённое скачивание. | Маршрут SPA из `routes/web.php:8` продолжает принимать `/updates /upload /apiary /api-docs /sanctums /storagex /up/more`. |
| B16 | `test_regression_job_resource_exposes_ids_company_details_and_skills` | `JobTest.php:138-170` | Изменение ресурса вакансии, даты ISO и `created_at`. | `'ago'` в `JobTest.php:154` и полный массив `JobResourceTest.php:51-65`. |

### 3.2 JavaScript (`.unlazy/bugs-js.json`)

| Идентификатор | Файл (все под `tests/js/`) | Запланированные изменения, которые касаются его | Риск |
|---|---|---|---|
| F1 | `views/JobShow.test.js` (пять тестов) | Типизированный клиент, локализация и снятие обёртки `{data}`. | Исходный английский текст, запрос `/jobs/${SLUG}` и сообщение 409. |
| F2 | `views/ChatView.test.js` | Курсор истории чата и типизированный клиент. | Сообщения автора определяются по пользователю в хранилище аутентификации. |
| F3 | `source-hygiene.test.js`, `views/employer-views.test.js` | TypeScript и ESLint. | `source-hygiene.test.js:19` проверяет только `.js\|.vue`. `Authorization\|Bearer` запрещены в исходниках (`:29`), как и `localStorage.<x>` (`:28`). |
| F4 | `views/employer-views.test.js` | Ресурс подбора кандидатов. | URL `/jobs/43/matches` и форма `{job, candidates}`. |
| F5 | `views/Profile.test.js` | Навыки профиля. | Запросы `/user` и `/profile/skills`. |
| F6 | `router.test.js`, `views/auth-views.test.js` | Защита маршрутов в TypeScript и `meta.role`. | Названия маршрутов и `meta` использует `helpers.js:14-19`. |
| F7 | `stores/auth.test.js`, `views/auth-views.test.js` | Общий формат ошибки. | Чтение `response.data.errors` в `stores/auth.js:38`. |
| F8 | `components/SkillPicker.test.js` | Общий поиск. | Кодирование `params` и маршрут `/skills`. |
| F9 | `views/Profile.test.js` | Ресурс списка откликов соискателя. | Запрос `/seeker/applications`. |
| F10 | `components/components.test.js`, `views/employer-views.test.js` | Локализация подписей статусов. | Стиль метки зависит от значения статуса. |
| F11 | `source-hygiene.test.js` | Tailwind и компоненты в стиле shadcn. | Удалённые классы Tailwind 3. Проверка читает `resources/css/tailwind.css`. |
| F12 | `services/api.test.js` | Типизированный HTTP-клиент. | `FormData` сохраняет свой тип. Заголовок `Content-Type` по умолчанию не выставляется. |
| F13 | `router.test.js` | Маршрутизатор. | Неизвестный путь открывает страницу ошибки. |
| F14 | `components/components.test.js` | Локализация карточки `JobCard`. | Многоточие отображается только при усечении строки. |
| F15 | `components/SkillPicker.test.js` | Обновление поля `SkillPicker`. | Клавиша `Enter` выбирает первую подсказку. |
| F16 | `views/jobs-views.test.js` | TanStack Query. | Список начинается с первой страницы. |
| F17 | `components/components.test.js` | Отложенный вызов в `JobFilters`. | При размонтировании вызов отменяется. |
| F18 | `views/employer-views.test.js` | Сводка работодателя. | Ссылка на подбор доступна и для вакансии без откликов. |
| F19 | `views/ChatView.test.js` | Чат. | После сбоя отправки текст остаётся в поле. |
| F20 | `views/jobs-views.test.js` | Форма вакансии. | Ошибки, отличные от 422, отображаются общим сообщением. |
| F21 | `views/employer-views.test.js` | Уведомления о резюме. | Ошибку загрузки видно пользователю. |
| F22 | `views/employer-views.test.js`, два теста | Разметка диалога. Библиотека без собственного оформления, например reka-ui, относилась к области `frontend-ux` в разделе 8 `plan.md` | Тест проверяет панель поверх подложки и селектор `[role="dialog"]`. Перенос диалога в другой участок DOM требует обновления селектора. См. R13. |
| F23 | `App.test.js` (два теста) | Обновление шапки. | Селекторы `nav a`, `nav > div` в `App.test.js:11-17`. |
| F24 | `App.test.js` | Каркас приложения. | Корневой контейнер выстроен колонкой, основная часть растягивается. |


## 4. Что закрепляли тесты PHP

### 4.1 Ошибки и сообщения

Четырнадцать проверок `assertExactJson(['message' => ...])` сравнивали полное тело ошибки. Английский текст приходил из контроллеров или middleware, в том числе из `EnsureUserHasRole.php:18`. Такие проверки меняются при добавлении `code`, `status` и `correlation_id`.

- `ApplicationTest.php:85,91,105,207`, `CandidateTest.php:166,175`, `ChatTest.php:106,164,188`, `CompanyTest.php:93,147`, `ResumeAlertTest.php:69` и `RoleAccessTest.php:52,72`. В последнем тесте циклы охватывают 12 маршрутов работодателя (`:22-33`) и два маршрута соискателя (`:62`).
- `Unit/EnsureUserHasRoleTest.php:35` сравнивает декодированный ответ middleware с одноэлементным массивом через `assertSame`.
- Частичные утверждения продолжают работать, пока английский текст не меняется. Зафиксированы `AuthTest.php:216,275` (`Unauthenticated.`), `JobTest.php:252,340,380`, `ApplicationTest.php:53`, `WebRoutesTest.php:41-43` (`assertJsonStructure(['message'])`), `CompanyTest.php:63,114` и `JobTest.php:131-136`.
- 30 вызовов `assertJsonValidationErrors` в восьми файлах проверяют имена полей. `AuthTest.php:146` дополнительно фиксирует `The provided credentials do not match our records.` из `auth.failed`. Ключ `errors` должен оставаться доступен в виде `{field: [messages]}`.
- Точные успешные ответы проверяют `SkillAndProfileTest.php:69-72` (`message` и `skills`), `AuthTest.php:228` (`Logged out successfully`), `JobTest.php:368` (`Job deleted successfully`). Изменение обёртки на `{data, message}` затрагивает эти проверки.

### 4.2 Токены и сессии

Исторические тесты ожидали `token` и запись в `personal_access_tokens` при входе и регистрации. `AuthTest.php:41` сравнивал структуру, `:53` выполнял запрос с выданным токеном, `:136-137` проверял одну запись, `:157` — отсутствие записи при ошибке, `:222-234` — отзыв только текущего токена с сохранением `other_device`, `:230-231` и `:258` дополняли проверку.

SPA не читала этот токен (`resources/js/services/api.js:8-16`). Для совместимого `/api/*` план D2 сохранял `token`, а для `/api/v1` предлагал отдельную именованную выдачу токена с ограниченным сроком действия. Контракт v1 в таком случае проверяет отсутствие токена в ответе браузерного входа. См. INV-SEC-01/02 и [действующие правила API](../api.md).

### 4.3 Пагинация

- Исходные пагинаторы компаний и кандидатов использовали поля `total`, `current_page`, `data.N.jobs_count`, `per_page` и другие стандартные ключи. Их закрепляли `CompanyTest.php:42-47`, `CandidateTest.php:65-66`, `:111-155`, `:190-198`. Полная структура `candidates` включала `current_page, data, first_page_url, from, last_page, last_page_url, links, next_page_url, path, per_page, prev_page_url, to, total`.
- Вакансии использовали `meta.current_page`, `meta.last_page`, `meta.total`, `links.first/last/prev/next` (`JobTest.php:72-75`). В `JobTest.php:78-97` проверялись 12 вакансий, 10 на первой странице и две на второй. Вариант D3 допускал сохранить десять элементов через `config/api.php` или согласованно перейти на 15. SPA читала `meta.current_page/last_page/total` (`stores/job.js:30-33`).
- Массив верхнего уровня проверялся в `ApplicationTest.php:173`, `live-smoke.sh:50,55,61`, `LookupTest.php:21,32` и `SkillAndProfileTest.php:32`. Переход на `{data}` приводил к изменению контракта из R4.

### 4.4 Представление вакансии

`Unit/JobResourceTest.php:51-65` сравнивал полный массив через `assertSame`, включая `'created_at' => '2 days ago'` и `'posted_at' => '2026-03-08T12:00:00+00:00'`. Строки `:69-78` закрепляли пары `[id, name]` в `skills` при загруженной связи. `JobTest.php:153-154` ожидал `2026-01-02T03:04:05+00:00` в `posted_at` и `ago` в `created_at`. Список полей также проверял `live-smoke.sh:26`. Переход к ISO 8601 и браузерному форматированию (INV-RES-11) затрагивал обработку SPA, `tests/js/helpers.js:88` и `components/components.test.js:23` (`2 hours ago`).

### 4.5 Файлы, почта и журналы

- Исходный публичный диск был закреплён в `ApplicationTest.php:30` (`Storage::fake('public')`), `:61` (`Storage::disk('public')->assertExists($path)`), `:59,62`, `FactoryTest.php:71`, `WebRoutesTest.php:45-49` и `live-smoke.sh:69`. Путь `/storage/resumes/missing.pdf` не должен был вести в SPA. Действующий доступ описан в [руководстве по резюме](../modules/resume-manager.md).
- `ApplicationTest.php:31,64,94,108` использовал `Mail::fake()` и `assertSent`. Очередь требует `assertQueued` в этих проверках. Ветка диагностики находится в `vendor/laravel/framework/src/Illuminate/Support/Testing/Fakes/MailFake.php:76`. Строки `:142-152` закрепляли синхронный сбой через `Mail::shouldReceive('to')->once()->with('boss@example.com')->andThrow(...)` и `Log::shouldHaveReceived('error')->once()->with('Failed to send job application email: SMTP down')`. INV-ERR-05 предлагал изменить строку 151, чтобы не записывать полное исключение.
- `JobAppliedMailTest.php:29-33` ожидал `New Job Application: Vue Developer`, шаблон `emails.job-applied` и точный `['dashboardUrl' => ...]`. Добавление `locale` затрагивает `:31`. Строки `:36-54` проверяли HTML, `:61` — `No cover letter provided.`.

### 4.6 Приведения перечислений

После преобразования `users.role`, `job_listings.status` и `applications.status` в перечисления 18 проверок `assertSame('<string>', $model->attr)` требовали сравнения объекта или его значения. Места: `DatabaseSeederTest.php:35,41`, `FactoryTest.php:26,31,32,34,40,53,69,70,75,76,84`, `ModelRelationsTest.php:82,98,99,108`, `JobTest.php:289`.

JSON сериализует значение перечисления как строку. `forceFill(['role' => 'employer'])` в `ModelHelpersTest.php:15` и `EnsureUserHasRoleTest.php:23,31,38` и `create(['status' => 'closed'])` сохраняют поддержку исходных значений. `JobRequestsTest.php:89,93` проверял строки ввода. `Rule::enum` отклоняет `archived`, пока его нет в наборе. INV-ENM-05 насчитывал 93 строковых употребления в 26 файлах, из которых непосредственно затронуты перечисленные 18.

### 4.7 Маршруты и SPA

- `ApplicationBootTest.php:21-22` ожидал псевдоним `role` для `EnsureUserHasRole` и `role:employer` на `GET /api/candidates`. При смене адреса или способа авторизации проверьте совместимый маршрут.
- `RoleAccessTest.php:22-33,62` проверял 12 маршрутов работодателя и два маршрута соискателя. Гость получает 401, неверная роль получает 403 до поиска записи или валидации. Полномочие проверяется в middleware или `authorize()`.
- `WebRoutesTest.php:22` закреплял `<title>` как `config('app.name')`. Список путей SPA приведён на `:27`, пути с зарезервированными частями — на `:34`, префиксы — на `:41-53`. Отдельные SEO-страницы затрагивают эти проверки, как описано в INV-I18N-08.

### 4.8 Миграции и фикстуры

`MigrationTest.php:13-17` перечислял таблицы. Строки `:19-33` выполняли `migrate:reset` и `migrate`, а `:30-32` проверяли поля. Новые таблицы нужно учитывать в `TABLES`, а миграции проверять в обоих направлениях. `DatabaseSeederTest.php:23-55` закреплял 21 компанию, пять вакансий демонстрационного работодателя, пять типов занятости, восемь категорий, 15 навыков и 11 соискателей. Пределы количества вакансий `5 + 20x2 .. 5 + 20x6` проверялись на `:53-54`. Нагрузочные данные относятся к `tools/perf/dataset.php`. `FactoryTest.php` и `ModelRelationsTest.php` проверяли отношения и строки перечислений.

## 5. Историческое распределение тестов

| Файлы | Узел плана | Зона |
| --- | --- | --- |
| `JobTest`, `LookupTest`, `JobRequestsTest`, `JobListingScopesTest`, `Unit/JobResourceTest` | 1.3.1 | Вакансии и справочники. |
| `BooleanSearchQueryTest`, `Unit/BooleanSearchParseTest` | 1.2.3 | Поиск. |
| `CompanyTest`, `ApplicationTest`, `JobAppliedMailTest` | 1.3.2 | Компании, отклики и почта. |
| `CandidateTest`, `SkillAndProfileTest`, `ResumeAlertTest` | 1.3.3 | Кандидаты, навыки и уведомления. |
| `AuthTest`, `ChatTest`, `RoleAccessTest`, `Unit/EnsureUserHasRoleTest`, предложенный `Unit/ModelHelpersTest` | 1.3.4 | Аккаунт, переписка, роли и помощники `User`. См. A5. |
| `ApplicationBootTest`, `WebRoutesTest`, `MigrationTest`, `FactoryTest`, `ModelRelationsTest`, `DatabaseSeederTest` | 1.3.5 | Интеграция. |
| Конкретные строки из 4.1 и 4.6 | 1.2.2, волна 3 | Изменения форматов ошибок и перечислений до параллельной разработки. |
| `tests/TestCase.php`, `phpunit.xml`, `.unlazy/**`, `tests/js/helpers.js`, `tests/js/setup.js`, `vitest.config.js` | Координатор или 1.4.1 для JS | Общие файлы. |

По A10 помощники размещались в `tests/Support/<Module>/**`, чтобы параллельные задачи не меняли `tests/TestCase.php`.

## 6. Плановые изменения тестов

| ID | Проверка и действие |
| --- | --- |
| R1 | 173 исходных обращения к `/api/...` оставались совместимыми при сохранении методов и путей. Новый `tests/Feature/Foundation/V1ParityTest.php` должен был пройти `Route::getRoutes()`, сравнить статусы и формы `/api/v1/...`, проверить `Deprecation`, `Sunset` и `Link` по A6 и D1. Два маршрута с `->name('jobs.index')` ломают `route:cache` с `LogicException: Unable to prepare route [...] for serialization. Another route has already been assigned name [...]` (`vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:253`). В A6 предлагается именовать v1 и оставить псевдонимы без имени. При новом верхнеуровневом префиксе пересмотрите `WebRoutesTest.php:34` и `routes/web.php:8`. Для Blade по `/jobs/{slug}` меняется ожидание `/jobs/some-slug` на `WebRoutesTest.php:27`. |
| R2 | `routes.mjs` распознаёт `@__invoke` (`RouteAction.php:94`). Исторический отрицательный контроль с `routes.mjs:11` должен указывать на реально существующий класс. Перенос `Api/V1/<Module>` затрагивает импорты `StoreJobRequest`, `UpdateJobRequest`, `JobResource` в `JobRequestsTest.php:5-6` и `JobResourceTest.php:5`. Старый файл удаляет владелец, согласованный в плане. |
| R3 | Сверьте 14 полных сравнений и `EnsureUserHasRoleTest.php:35`. Пример перехода приведён ниже. `lang/en/errors.php` сохраняет старый английский текст для частичных сравнений. Для `Unauthenticated.` и `No query results for model [...]` сохраняйте требования формы ответа. `services/api.js:19-27` читает `data.message`, а `stores/auth.js:38`, `Employer/ResumeAlerts.vue:36`, `Jobs/JobShow.vue:93`, `Jobs/JobCreate.vue:61` читают `data.errors`. Проверки в `services/api.test.js:55,59,60` и `stores/auth.test.js:58,130`. |
| R4 | При нормализации `{data}` учитывайте исходные `{user, token}` (`AuthTest.php:41`), `{message, application}` (`ApplicationTest.php:53,59`), `{message, skills}` (`SkillAndProfileTest.php:69-72`), `{job, candidates}` (`CandidateTest.php:190-198`), массивы и пагинаторы из раздела 4. Решение D1 сохраняет старые формы, кроме приватных полей, и вводит новый контракт под v1. Прямое изменение старых URL одновременно затрагивало `live-smoke.sh` и 13 фикстур JS. |
| R5 | Меняйте приведение и упомянутые в 4.6 проверки вместе. Примеры: `assertSame(UserRole::Employer, $user->role)` и `->value`. План распределял `User.php` в 1.3.4, `JobListing.php` в 1.3.1 и `Application.php` в 1.3.2. Из-за рассредоточенных тестов предлагалась единая правка 1.2.2. В SQLite расширение `varchar CHECK (...)` новым состоянием вроде `draft` или `archived` требует обратимой миграции по INV-ENM-04. |
| R6 | Проверки переходят на `Storage::fake('private')` и `Storage::disk('private')->assertExists($path)` в `ApplicationTest.php:30,61`. Префикс `resumes/` нужен `FactoryTest.php:71`. Проверяйте 401 гостю, 403 чужому соискателю и работодателю, 200 уполномоченному работодателю и правильный `Content-Disposition`. `resources/js/views/Employer/EmployerDashboard.vue:130` ранее строил `'/storage/' + application.resume_path`. Старые четыре файла `storage/app/public/resumes` уже перенесены по действующим правилам. Историческая проверка `live-smoke.sh:69` подлежит замене проверкой защищённого скачивания на фикстуре. |
| R7 | При ошибке SMTP `ApplicationTest.php:142-152` проверял синхронный формат и точную строку журнала. Полный текст исключения не записывают. Ответ 201 соискателю на `:148` сохраняется. |
| R8 | При переходе на очередь `ApplicationTest.php:64,94,108` использует `assertQueued` и `assertNothingQueued`. Тест сбоя почты заменяется проверкой задания очереди. `QUEUE_CONNECTION=sync` из `phpunit.xml:33` требует явной подмены очереди. Язык берётся у получателя `->locale($employer->locale)`, чтобы не менять точный `with` из `JobAppliedMailTest.php:31` и тему из `:29,33` без причины. |
| R9 | Исторический `php-tests.mjs:54-66` требовал полного покрытия операторами. Условие `if (DB::getDriverName() !== 'sqlite')` и переход FTS5 к `LIKE` требуют отдельных ветвей теста. Проверка конструктора и свойств readonly DTO под pcov тогда оставалась непроверенной. Область источников из `phpunit.xml:15-22` включает `app/Support`, а `routes/`, `config/` и `bootstrap/` в исходный счётчик не входили. |
| R10 | Действия `up()` и `down()` проверяйте на отдельной SQLite. Первый план добавлял `users.locale`, уникальные и составные индексы, виртуальные таблицы и триггеры FTS5. Для `Schema::hasTable` на виртуальной таблице требовалась проверка или запрос к `sqlite_master`. Обработчик ошибок уникальности INV-ERR-08 нужно проверять вместе с миграцией, включая 409/422. |
| R11 | `.unlazy/bugs-php.json` и `.unlazy/bugs-js.json` сопоставлялись по `name === title`, ` > title` или `endsWith(title)` через `lib.mjs:111`. Переименование теста обновляет соответствующую запись. Правка тела сохраняет проверяемое поведение из `summary`. |
| R12 | В `phpunit.xml:7-14` существовали `Unit` и `Feature`. Дополнительные `Architecture`, `Contract`, `Integration` и `Performance` требуют явной настройки, если хранятся отдельно. `php-tests.mjs:25` запускает все наборы без `--testsuite`. Статические проверки на `nikic/php-parser` обходят файлы, крупная фикстура на 1 500 вакансий запускается через `tools/perf`. |
| R13 | При добавлении `.ts` расширьте прежние проверки G3 и G6, `hygiene.mjs`, `source-hygiene.test.js:19` и `js-tests.mjs:27`. `tests/js/helpers.js:44` использовал `plugins: [pinia, router]`; добавление `useI18n()` требовало `createI18n` в `mountPage` для 113 монтирований и в `@/app.js` (`entry.test.js:21`). `employer-views.test.js:224,290` закреплял `1 Matched Skills` и `2 Matched Skills`; корректная английская форма — `1 Matched Skill`. `localStorage.<member>` запрещался в `.js\|.vue` тестом `source-hygiene.test.js:28`, а `Authorization\|Bearer` искались даже в комментариях на `:29`. `entry.test.js:14-15,30` закреплял `/user` и `/jobs` с `{ params: { page: 1 } }`. `api.test.js:17,39` меняется вместе с `baseURL` `/api/v1`. Для `[role="dialog"]` и `nav a`, `nav > div` пересмотрите `App.test.js:11-17`, F22 и F24 при переносе диалога в `document.body`, например через `attachTo` и `findComponent`. При снятии обёртки `{data}` обновляется 57 моков `mockResolvedValue`/`mockImplementation` и `helpers.js:21-29,88`. |
| R14 | Исторические абсолютные пути в `lib.mjs:9-10`, `lib.mjs:56` и `live-smoke.sh:7`, зависимость от `database/database.sqlite` в `php-tests.mjs:18`, сеть в `tailwind.mjs:11` и адрес `https://jobboard.test` с Mailpit `127.0.0.1:8025` делали часть проверок локальными. Для CI используются отдельные фикстуры и переносимые команды. [Действующее тестирование](../testing.md) |

Пример изменения проверки R3 (`ApplicationTest.php:85`).

```php
->assertExactJson(['message' => 'This action is only available to seekers.']);
```

```php
->assertJson(['message' => 'This action is only available to seekers.', 'code' => 'forbidden', 'status' => 403])->assertJsonStructure(['message', 'code', 'status', 'correlation_id']);
```

## 7. Что исходные тесты не покрывали

1. Совпадение между ответом PHP и читаемыми полями SPA. Предлагалось по одному `tests/Feature/<Module>/SpaReadSetTest.php` с `assertJsonStructure` и проверкой отсутствия закрытых полей INV-RES-02–INV-RES-08. Узел 1.5.4 собирал их в `tests/Contract/**`.
2. Бюджет SQL на малых фикстурах через `DB::listen`. Исходный замер `docs/perf/results-before.json` — 41 сценарий, 292 запроса, 46 повторов. Крупные нагрузки остаются в `tools/perf`.
3. Запрет чтения и записи чужого отклика, диалога, уведомления, компании и CV. Первоначальные проверки 403 охватывали только часть девяти ручных проверок из INV-SEC-04.
4. 429 и `Retry-After` для `api-public`, `api-auth`, `api-search`, `api-write`, `api-chat` и `api-upload`. Предложено сбрасывать состояние через `RateLimiter::clear` и `array` из `phpunit.xml:28`.
5. Выбор языка `Accept-Language`, запасной `en`, предпочтение `users.locale`, язык письма получателя, множественные формы `ru`, `uk`, `pl`, `lt`, `lv` и проверка `dir="rtl"` на псевдолокали.
6. Серверные и клиентские архитектурные ограничения, включая `response()->json(['message' =>`, `$guarded = []`, `DB::raw` с переменными, `v-html`, `{!!`, axios вне клиента, токены `localStorage` и строки интерфейса в шаблонах. Исполняемый охват современных правил описан в [GATES.md](../../GATES.md).
7. Отдельный браузерный Playwright с axe, запускаемый из единого `package.json` вне `tests/js`. [Текущая конфигурация](../testing.md)

## 8. Воспроизведение исходной инвентаризации

- Исторические счётчики получены командами `grep -rh "public function test_" tests | wc -l` и `grep -rhE "^\s*(it|test)\(" tests/js | wc -l`. Результат исходного чтения — 133 и 156.
- Проверкой списка `tests[]` из двух JSON и объявлений `function test_*`, `it(` и `test(` подтверждено ноль пропущенных имён.
- Полные ответы: `grep -rn "assertExactJson" tests`. Токены: `grep -n "personal_access_tokens\|withToken" tests/Feature/AuthTest.php`. Сравнения перечислений: `grep -rn "assertSame(.*->role\|assertSame(.*->status" tests`.
- Источник проверки коллизий имён: `vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:240-258`. Во время этой исторической инвентаризации PHPUnit, Vitest и полные критерии не запускались.

[Исходный английский документ в Git](https://github.com/andrejprus/jobboard/blob/1789198/docs/migration/test-contract.md) сохраняет полный набор исходных формулировок и ссылок на строки. [Действующие проверки](../testing.md)
