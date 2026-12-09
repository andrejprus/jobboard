# Карта маршрутов интерфейса (P0-D)

Это историческая карта миграции. Часть 1 связывает старые маршруты SPA, компоненты и вызовы API. Часть 2 перечисляет эндпоинты, для которых тогда не было экрана. Часть 3 сохраняет предложенное дерево, включая маршруты, которые изменились при реализации. Для разработки используйте [текущую архитектуру интерфейса](../frontend.md) и [действующие маршруты API](../api.md).

Идентификаторы `FE-nnn` относятся к [`frontend-inventory.md`](frontend-inventory.md), разделы S9–S42 и уровни работ — к [`feature-gap-matrix.md`](feature-gap-matrix.md). Части 1 и 2 основаны на чтении `resources/js/router/index.js`, компонентов и `routes/api.php` без запуска приложения.

## Часть 1. Маршруты SPA на момент проверки

Маршрутизатор использовал `createWebHistory()`, глобальную проверку `authGuard` (`router/index.js:96-112`) и `scrollBehavior` для возврата к прежней позиции прокрутки или к началу страницы (`114-116`). Laravel отдавал оболочку SPA для всех путей, кроме `api`, `sanctum`, `storage` и `/up`. Ответ для оболочки всегда имел HTTP 200 (`routes/web.php:8`, FE-009). `meta.requiresAuth` требовал входа, `meta.role` ограничивал доступ ролью, `meta.guestOnly` перенаправлял вошедших пользователей. При загрузке страницы проверка один раз ожидала `GET /api/user` (`router/index.js:100`).

| № | Путь и имя | Компонент и строка в `router/index.js` | Ограничение | Вызовы API и место вызова | Примечание |
|---|---|---|---|---|---|
| 1 | `/` (`home`) | `HomeView.vue` (статический импорт, 12) | Нет | `GET /api/jobs?page=1` через `jobStore.fetchJobs` (`HomeView.vue:11`, `stores/job.js:29`) | Полоса с вымышленными компаниями (FE-022) |
| 2 | `/login` (`login`) | `Auth/LoginView.vue` (17) | `guestOnly` | `GET /sanctum/csrf-cookie`, `POST /api/login` (`stores/auth.js:64-65`) | `safeRedirect` учитывал `?redirect=`, цель по умолчанию — `/jobs` |
| 3 | `/register` (`register`) | `Auth/RegisterView.vue` (23) | `guestOnly` | `GET /sanctum/csrf-cookie`, `POST /api/register` (`stores/auth.js:52-53`) | Выбор роли, по умолчанию работодатель (FE-026) |
| 4 | `/jobs` (`jobs`) | `Jobs/JobIndex.vue` (29) | Нет | `GET /api/jobs` с параметрами `page`, `search`, `category_id`, `type` (`stores/job.js:29`). `JobFilters` вызывает `GET /api/categories` и `GET /api/job-types` (`JobFilters.vue:22-23`) | Состояние фильтров отсутствовало в URL (FE-037) |
| 5 | `/jobs/create` (`job-create`) | `Jobs/JobCreate.vue` (34) | `requiresAuth`, `role: employer` | `GET /api/categories`, `GET /api/job-types` (`JobCreate.vue:32-33`), `GET /api/skills?query=` (SkillPicker, `SkillPicker.vue:49`), `POST /api/jobs` (`stores/job.js:66`) | Требовалось объявить раньше `/jobs/:slug` |
| 6 | `/jobs/:slug` (`job-details`) | `Jobs/JobShow.vue` (40) | Нет | `GET /api/jobs/{slug}` (`stores/job.js:50`). Для соискателя — `GET /api/seeker/applications` (`JobShow.vue:48`), `POST /api/jobs/{id}/apply` с multipart (`JobShow.vue:84`) | Страница вакансии предназначалась для поисковой индексации (S37) |
| 7 | `/about` (`about`) | `AboutView.vue` (45) | Нет | Нет | Текст-заполнитель (FE-020) |
| 8 | `/contact` (`contact`) | `ContactView.vue` (80) | Нет | Нет, отправка через `console.log` (FE-021) | Сообщение об успехе без отправки |
| 9 | `/employer/dashboard` (`employer-dashboard`) | `Employer/EmployerDashboard.vue` (50) | `requiresAuth`, `role: employer` | `GET /api/employer/applications` (`EmployerDashboard.vue:65`), `POST /api/conversations` (`:46`), публичная ссылка на резюме `/storage/{resume_path}` (`:130`, FE-034) | Ссылки на строки 5 (`EmployerDashboard.vue:93`), 6 (`:105`), 10 (`:82`), 11 (`:83`), 12 (`:106`) и 14 (вызов перехода в `:54`) |
| 10 | `/employer/search` (`candidate-search`) | `Employer/CandidateSearch.vue` (56) | `requiresAuth`, `role: employer` | `GET /api/candidates` с параметрами `search` и `skills[]` (`CandidateSearch.vue:20`), `GET /api/skills` | Только первая страница (FE-032) |
| 11 | `/employer/alerts` (`resume-alerts`) | `Employer/ResumeAlerts.vue` (62) | `requiresAuth`, `role: employer` | `GET /api/alerts`, `POST /api/alerts`, `DELETE /api/alerts/{id}` (`ResumeAlerts.vue:17`, `31`, `47`) | Оповещения сохранялись без проверки совпадений (FE-030) |
| 12 | `/jobs/:id/match` (`candidate-match`) | `Employer/CandidateMatch.vue` (68) | `requiresAuth`, `role: employer` | `GET /api/jobs/{id}/matches` (`CandidateMatch.vue:18`) | Только собственные вакансии работодателя, иначе 403 |
| 13 | `/profile` (`profile`) | `Seeker/Profile.vue` (74) | `requiresAuth` для обеих ролей | `GET /api/user` (`Profile.vue:33`). Для соискателя — `GET /api/seeker/applications` (`:22`), `POST /api/profile/skills` (`:43`), `GET /api/skills` | Одна страница на две роли (FE-027) |
| 14 | `/chat` (`chat`) | `ChatView.vue` (85) | `requiresAuth` для обеих ролей | `GET /api/conversations` (`ChatView.vue:54`), `GET /api/conversations/{id}` (`:41`), `POST /api/conversations/{id}/messages` (`:75`). `?id=` выбирает диалог | Без периодического обновления (FE-040) |
| 15 | `/:pathMatch(.*)*` (`not-found`) | `NotFoundView.vue` (91) | Нет | Нет | Клиентская страница 404 при HTTP 200 (FE-009) |

Вызовы вне конкретных маршрутов: `GET /api/user` из проверки входа (`stores/auth.js:86`), `POST /api/logout` (`stores/auth.js:75`, вызов из `App.vue:14-17`).

При посещении закрытого маршрута гостем сохранялся обратный адрес в `{ name: 'login', query: { redirect } }` (`router/index.js:102-104`). Для неподходящей роли выполнялось перенаправление на `jobs` (`105-107`). Предложили заменить это стартовой страницей роли или экраном 403 (FE-008). Для вошедшего пользователя маршрут `guestOnly` вызывал `safeRedirect(query.redirect)` с запасным переходом на `/jobs` (`108-110`). В плане запасной целью становился кабинет роли.

## Часть 2. Серверные операции без экрана на момент проверки

Источник — `routes/api.php`. Экран считался подключённым, если маршрут или компонент SPA вызывал операцию.

| Операция | Доступ | Контроллер | Экран | Примечание |
|---|---|---|---|---|
| `GET /api/companies` | Публичный | `CompanyController@index` (`:14`) | Нет | По 15 компаний со счётчиками активных вакансий. Предназначался для каталога `/companies` (S22, S10) |
| `GET /api/companies/{slug}` | Публичный | `CompanyController@show` (`:24`) | Нет | Компания и активные вакансии для `CompanyShow` |
| `POST /api/companies` | Работодатель | `CompanyController@store` (`:33`) | Нет | Регистрация уже создавала компанию (`AuthController.php:35-41`), зарегистрированные работодатели получали 409 |
| `PUT /api/companies/{id}` | Работодатель | `CompanyController@update` (`:50`) | Нет | Для `CompanyForm`. При смене названия менялся slug (`:59-61`) |
| `PUT /api/jobs/{id}` | Работодатель | `JobController@update` (`:86`) | Нет | Редактирование и закрытие вакансий (S14), принимал `status` active/closed |
| `DELETE /api/jobs/{id}` | Работодатель | `JobController@destroy` (`:106`) | Нет | Для удаления и архивирования |
| `POST /api/skills` | Любой вошедший пользователь | `SkillController@store` (`:30`) | Нет | Возможность создать навык из селектора. Отсутствие ограничения записи ставило вопрос о модерации (S39) |
| `token` в ответах `POST /api/login` и `/api/register` | | `AuthController.php:50`, `73` | Игнорировался | SPA использовала cookie-сессию (FE-115) |

Приложение использовало `register`, `login`, `logout`, `user`, операции списка, просмотра и создания `jobs`, `categories`, `job-types`, список `skills`, `profile/skills`, `employer/applications`, `seeker/applications`, `jobs/{id}/apply`, `candidates`, `jobs/{id}/matches`, список, создание и удаление `alerts`, а также список, создание, просмотр и сообщения `conversations`.

По тогдашнему интерфейсу не хватало эндпоинтов для смены статуса отклика (FE-029), восстановления пароля, подтверждения email, формы связи и жалобы на вакансию.

## Часть 3. Предложенное дерево маршрутов

Для каждой аудитории предлагался свой макет: `PublicLayout`, `AuthLayout`, `CandidateLayout`, `EmployerLayout`, `AdminLayout` и `ErrorLayout`. Маршрут задавал бы `meta.layout`, `meta.role` со значением `guest`, `any`, `seeker`, `employer` или `admin`, `meta.verified` для подтверждённого email (T2), `meta.title` как ключ перевода для `document.title` и `meta.breadcrumb`.

В `users.role` использовались `seeker` и `employer`. Возможность `admin` обсуждалась как флаг `is_admin` либо новое значение поля (C11 в матрице). В адресах использовались сегменты «candidate» и «employer». Пометка `SSR` означает серверный маршрут Blade перед общим маршрутом SPA (S37) с сохранением клиентского маршрута. SSR относился к этапу S37 (T2), даже для экранов T1. Для `API` переведены исторические пометки `ok` и `new` о существовавших и новых операциях.

### 3.1 Публичный макет

| Путь | Страница | Доступ | SSR | Уровень | API |
|---|---|---|---|---|---|
| `/` | Главная (S10) | Все | Да | T1 | Новый `GET /home`, существующий `GET /jobs`, новый `GET /locations` (T2) |
| `/jobs` | JobSearch (S11), фильтры в строке запроса | Все | Да | T1 / полные фильтры T2 | Расширить `GET /jobs`, добавить `GET /jobs/facets` (T2) и `POST /saved-searches` для соискателя |
| `/jobs/:slug` | JobDetail (S13) | Все, отклик требует `seeker` | Да | T1 | Расширить `GET /jobs/{slug}`, добавить `GET /jobs/{slug}/similar` и `POST /reports` |
| `/companies` | Каталог компаний | Все | Да | T1 | Существующий `GET /companies` |
| `/companies/:slug` | CompanyShow (S22) | Все | Да | T1 | Расширить `GET /companies/{slug}` |
| `/jobs/category/:slug`, `/jobs/in/:city` | Посадочные страницы для поисковых систем | Все | Сначала Blade | T2 | Как для `/jobs` |
| `/about` | О проекте | Все | Да | T1 | Нет |
| `/contact` | ContactForm | Все | Да | T2 | Новый `POST /contact` |
| `/help` | Справка | Все | Да | T2 | Контент либо новый `GET /help-articles` |
| `/help/faq` | Частые вопросы | Все | Да | T2 | Контент |
| `/privacy`, `/terms`, `/cookies`, `/accessibility` | Правовые документы и заявление о доступности | Все | Да | T1 | Нет |
| `/report` | Жалоба на контент, также диалог из вакансии, компании или чата | Все | Нет | T2 | Новый `POST /reports` |
| `/offline` | Страница для отсутствия соединения, цель service worker | Все | Статическая | T3 | Нет |

### 3.2 Макет входа и регистрации

| Путь | Страница | Доступ | Уровень | API |
|---|---|---|---|---|
| `/login` | Вход | Гость | T1 | Существующий `POST /login` с ограничением частоты и без токена |
| `/register` | Выбор регистрации соискателя или работодателя | Гость | T1 | Нет |
| `/register/candidate` | RegisterCandidate | Гость | T1 | Новый `POST /register/candidate` либо `POST /register` с `role` |
| `/register/employer` | RegisterEmployer, создание компании | Гость | T1 | Новый `POST /register/employer` |
| `/forgot-password` | ForgotPassword | Гость | T1 | Новый `POST /forgot-password` |
| `/reset-password/:token` | ResetPassword | Гость | T1 | Новый `POST /reset-password` |
| `/verify-email` | Подтверждение и повторная отправка письма | Вошедший пользователь с неподтверждённым email | T2 | Новый `POST /email/verification-notification` |
| `/verify-email/:id/:hash` | Обработчик подписанной ссылки | Вошедший пользователь | T2 | Новый подписанный `GET /email/verify/{id}/{hash}` |

### 3.3 Макет соискателя, роль `seeker`

| Путь | Страница | Уровень | API |
|---|---|---|---|
| `/candidate` | CandidateDashboard (S21) | Виджеты T2, в T1 переход к откликам | Новый `GET /candidate/dashboard` |
| `/candidate/profile` и `/:section` | Профиль (S16–S18), личные данные, опыт, образование, сертификаты, навыки, языки, предпочтения, зарплата, доступность и видимость | T2 | Новый `GET/PUT /candidate/profile`, существующий `POST /profile/skills` с последующим добавлением уровней навыков |
| `/candidate/documents` | ResumeManager (S19) | Скачивание T1, управление T2 | Новые `GET/POST/PATCH/DELETE /resumes` и защищённый `GET /resumes/{id}/download` |
| `/candidate/documents/builder` | ResumeBuilder | T3 | Новый `GET/PUT /resume-documents` |
| `/candidate/applications` | История откликов в DataTable | T1 | Существующий `GET /seeker/applications` с пагинацией, фильтрами и Resource |
| `/candidate/applications/:id` | Отклик, история статусов и отзыв | T2 | Новые `GET /applications/{id}` и `POST /applications/{id}/withdraw` |
| `/candidate/favorites` | Избранное | T2 | Новые `GET /favorites` и `PUT/DELETE /jobs/{id}/favorite` |
| `/candidate/saved-searches` | Сохранённые поиски | T2 | Новый `GET/POST/PATCH/DELETE /saved-searches` |
| `/candidate/messages` и `/:conversationId` | Чат (S27) | T1 | Существующие `GET /conversations` с поиском и непрочитанными, `GET /conversations/{id}` с курсором, `POST /conversations/{id}/messages`. Отметка чтения добавлялась |
| `/candidate/notifications` | Список уведомлений (S28) | T2 | Новые `GET /notifications`, `POST /notifications/{id}/read` и `POST /notifications/read-all` |
| `/candidate/settings` и `/notifications`, `/privacy`, `/security` | Настройки | Аккаунт T1, остальное T2 | Новые `PATCH /account`, `PUT /account/password`, `GET/PUT /notification-preferences` |

Отклик предполагалось подавать через `ApplicationDialog` со страницы `/jobs/:slug` или карточки вакансии, без отдельного маршрута. Для этого расширялся `POST /jobs/{id}/apply`.

### 3.4 Макет работодателя, роль `employer`

| Путь | Страница | Уровень | API |
|---|---|---|---|
| `/employer` | EmployerDashboard (S23), показатели, новые отклики, собеседования и диаграммы | T1 / диаграммы T3 | Новый `GET /employer/dashboard` |
| `/employer/jobs` | Таблица вакансий с массовыми действиями | T1 | Новый `GET /employer/jobs` с серверной обработкой и отдельная массовая операция |
| `/employer/jobs/new` | Создание через JobForm (S14) | T1 / T2 | Расширенный `POST /jobs`, существующие `GET /categories`, `/job-types`, `/skills` и новые справочники |
| `/employer/jobs/:id/edit` | Редактирование вакансии через JobForm | T1 | Новый `GET /employer/jobs/{id}`, существующий `PUT /jobs/{id}` |
| `/employer/jobs/:id/duplicate` | JobForm с предзаполненной копией | T2 | Новый `POST /jobs/{id}/duplicate` |
| `/employer/jobs/:id/applications` | ATS, таблица и Kanban (S25) | T2 / Kanban T3 | Новые `GET /employer/jobs/{id}/applications` и `PATCH /applications/{id}/status` |
| `/employer/applications` и `/:id` | Все отклики и карточка с заметками, историей и резюме | T2 | Существующий `GET /employer/applications` с пагинацией и Resource, новый `GET /applications/{id}` и операции заметок |
| `/employer/jobs/:id/matches` | Подбор кандидатов, ранее `/jobs/:id/match` | T1 | Существующий `GET /jobs/{id}/matches` |
| `/employer/candidates` | CandidateSearch (S24) | T1 / T2 | Существующий `GET /candidates` с учётом приватности и пагинацией |
| `/employer/candidates/:id` | Просмотр профиля кандидата | T2 | Новый `GET /candidates/{id}` |
| `/employer/candidates/lists` | Списки сохранённых кандидатов | T2 | Новый `GET/POST /candidate-lists` |
| `/employer/alerts` | Оповещения о резюме | T2 | Существующий `GET/POST/DELETE /alerts`, требовался обработчик (FE-030) |
| `/employer/interviews` и `/calendar` | Собеседования (S26) | T3 | Новый `GET/POST/PATCH /interviews` |
| `/employer/messages` и `/:conversationId` | Чат | T1 | Как у соискателя, также `POST /conversations` для создания диалога |
| `/employer/notifications` | Уведомления | T2 | Как у соискателя |
| `/employer/company` | CompanyForm (S22) | T1 / T2 | Существующий `PUT /companies/{id}`, новые операции загрузки |
| `/employer/settings` с подразделами | Настройки | T1 / T2 | Как у соискателя |

### 3.5 Административный макет, роль `admin`

Весь раздел отнесён к уровню T3 (S39). Списки предполагали DataTable с серверной пагинацией.

| Путь | Страница | Предложенный API в `/api/admin/*` |
|---|---|---|
| `/admin` | Главная, счётчики и очереди | `GET /admin/stats` |
| `/admin/users`, `/:id` | Пользователи | `GET/PATCH /admin/users`, блокировка, опциональный вход от лица пользователя |
| `/admin/candidates` | Профили кандидатов | `GET /admin/candidates` |
| `/admin/companies`, `/:id` | Компании и верификация | `GET/PATCH /admin/companies`, `POST /admin/companies/{id}/verify` |
| `/admin/jobs` | Вакансии и модерация | `GET/PATCH /admin/jobs` |
| `/admin/applications` | Отклики | `GET /admin/applications` |
| `/admin/reference/countries`, `/regions`, `/cities`, `/languages` | Справочники | `/admin/countries`, `/regions`, `/cities`, `/languages` |
| `/admin/skills`, `/admin/categories` | Навыки и категории | `/admin/skills`, `/admin/categories` |
| `/admin/translations` | Редактор переводов | `/admin/translations` |
| `/admin/reports`, `/admin/moderation` | Жалобы и очередь модерации | `/admin/reports` |
| `/admin/verification` | Очередь верификации | `/admin/verifications` |
| `/admin/settings` | Настройки сайта | `/admin/settings` |
| `/admin/audit-log` | Журнал аудита | `GET /admin/audit-logs` |

### 3.6 Макет ошибок

План предусматривал вывод через Blade для ошибок HTTP и через SPA для клиентских состояний.

| Путь или условие | Экран | Примечание |
|---|---|---|
| `/401` или HTTP 401 от API | Повторный вход с сохранением `?redirect` | Переход на `/login?redirect=` через перехватчик (F4) |
| `/403` или HTTP 403 от API | Доступ запрещён | Вместо неявного перенаправления (FE-008) |
| Общий маршрут `/:pathMatch(.*)*` | NotFound и настоящий HTTP 404 для поисковых роботов | Обработчик Blade должен исключить HTTP 200 для неизвестных путей (FE-009) |
| `/419` | Сессия истекла, перезагрузите страницу и повторите | Ошибка CSRF |
| `/429` | Слишком много запросов | Показывает `Retry-After` |
| `/500` | Ошибка сервера | С идентификатором запроса |
| `/503` | Обслуживание | Статический экран, без JS |
| `/offline` | Нет сети | T3, S36 |

### 3.7 Совместимые перенаправления

План сохранял входящие ссылки и смысл 166 тестов, существовавших на момент миграции.

| Старый адрес | Предложенное перенаправление | Условие |
|---|---|---|
| `/jobs/create` | `/employer/jobs/new` | Работодатель |
| `/employer/dashboard` | `/employer` | Работодатель |
| `/employer/search` | `/employer/candidates` | Работодатель |
| `/jobs/:id/match` | `/employer/jobs/:id/matches` | Работодатель. Здесь `:id` числовой, в `/jobs/:slug` используется `:slug` |
| `/profile` | `/candidate/profile` для соискателя или `/employer/company` для работодателя | По роли |
| `/chat?id=N` | `/candidate/messages/N` или `/employer/messages/N` | По роли |
| `/login?redirect=...` | Без изменений | Строка запроса сохраняется |

### 3.8 Правила планирования маршрутов

- Статические сегменты располагались перед параметрами. Перенос `/jobs/create` в `/employer/jobs/new` устранял конфликт с `/jobs/:slug`. Для новых вакансий предлагалось резервировать slug `create`, `facets` и `new`.
- Веб-сервер обрабатывает существующие файлы `public/` раньше Laravel, включая шрифты, `build/`, `manifest.webmanifest` и `sw.js`. Типовой `.htaccess` направляет в `index.php` лишь отсутствующие файлы, эквивалент в nginx — `try_files`.
- В плане Blade-маршруты для SEO регистрировались до `Route::view('/{any?}', 'app')` (`routes/web.php:8`): `/`, `/jobs`, `/jobs/{slug}`, `/companies*`, правовые страницы, `sitemap.xml` и `robots.txt`. Общий маршрут исключал лишь `api`, `sanctum`, `storage` и `up`. Остальные префиксы (`sitemap.xml`, `robots.txt`, `.well-known`, `fonts`, `build`, `manifest.webmanifest`, `sw.js`) предлагалось исключить или обслуживать раньше на веб-сервере.
- Предлагавшийся порядок проверки: сессия через `GET /api/user`, затем `guestOnly`, роль и `verified`. При неподходящей роли предполагался экран 403.
- Для каждого маршрута предусматривались заголовок, хлебные крошки и макет. Новый заголовок должен объявляться вспомогательным технологиям (FE-006).
- Для адресов, которыми можно поделиться, сохранялись договорённости о строке запроса `/jobs?q=&category=&type=&location=&mode=&sort=&page=` (S11) и `/login?redirect=`.
