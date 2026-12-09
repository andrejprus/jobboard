# Архивная инвентаризация строк интерфейса

Дата аудита — 2026-12-09. Проверку выполнил агент P0-C без изменения приложения. Все строки извлечены парсером, каждое место `file:line` автоматически сверено с исходным файлом на дату аудита.

Документ описывает состояние до модернизации. За действующей схемой переводов обращайтесь к [руководству по локализации](../localization.md) и [правилам локализации компонентов](../design-system/localization.md).

Метод аудита

- В шаблонах Vue парсер `@vue/compiler-sfc` извлекал из AST текстовые узлы, статические атрибуты, выражения директив и подстановок. Блоки `<script>` и файлы `.js` разбирались через `@babel/parser` для получения строковых и шаблонных литералов. Использовались установленные зависимости репозитория из `node_modules`.
- Файлы PHP из `app/`, `routes/`, `bootstrap/app.php`, `database/{seeders,factories,migrations}` и `resources/views` разобраны через `token_get_all`.
- Каждому найденному тексту назначался предлагаемый ключ. Скрипт проверил полноту сопоставления, наличие текста на указанной строке и все вручную добавленные элементы, включая вывод серверных сообщений, форматы, Blade и строки фреймворка. Итоги получены из таблицы.
- Предлагались семантические ключи вида `module.section.name`. Для подписей, вычислявшихся из данных, в том числе статусов откликов, ролей и названий справочников, перечислены отдельные ключи.
- Фигурные скобки в ключах обозначают перечисление вариантов (`enums.application_status.{pending,reviewed,rejected,hired}`) или подстановку идентификатора из данных (`lookups.job_types.{slug}`). Метки `errors.codes.*` и `validation.*` относятся к текстам, которые выбирал сервер. В аудите предложено сопоставить их машинные коды с ключами интерфейса.

## 1. Общие итоги

| Показатель | Количество |
|---|---|
| Строки таблицы. Одно вхождение занимает одну строку, части предложения объединены | 427 |
| Переводимые вхождения с конкретным ключом | 336 |
| Уникальные предлагаемые ключи после раскрытия списков `{a,b}` | 299 |
| Места отображения серверных текстов с ключами `errors.codes.*` и `validation.*` | 33 |
| Сообщения журналов на английском, скрытые от пользователей | 7 |
| Литералы без перевода, включая символы, имена, тестовые данные и сообщения для разработчиков | 43 |
| Ложные срабатывания парсера, включая классы Tailwind, заголовки HTTP и SQL | 8 |

Распределение по областям

| Область | Строки | Переводимые |
|---|---|---|
| Серверный PHP (`app/`, `routes/`) | 61 | 57 |
| Blade | 13 | 12 |
| Начальные и справочные данные базы | 36 | 13 |
| Строки фреймворка (`vendor/`) | 10 | 7 |
| Интерфейс (`resources/js`) | 307 | 247 |

## 2. Итоги по модулям

Модуль — первый сегмент ключа. Аудит предлагал отдельные файлы `lang/<locale>/<module>.php` и `locales/<locale>/<module>.json`.

| Модуль | Вхождения | Уникальные ключи | Примечание |
|---|---|---|---|
| `jobs` | 49 | 46 | Список, карточка, фильтры, форма и страница вакансии |
| `validation` | 32 | 27 | Сообщения проверки и подписи атрибутов |
| `nav` | 30 | 19 | Шапка, мобильное меню и подвал |
| `applications` | 27 | 26 | Форма отклика, списки откликов работодателя и соискателя, серверные сообщения |
| `chat` | 21 | 19 | Диалоги, форма сообщения, окно начала переписки |
| `common` | 21 | 16 | Общие действия, состояния, пагинация, ошибки и название приложения |
| `candidates` | 20 | 17 | Поиск и подбор кандидатов |
| `lookups` | 20 | 15 | Названия категорий и типов занятости из базы |
| `auth` | 16 | 14 | Формы входа и регистрации, сообщения сервера |
| `profile` | 16 | 16 | Профиль соискателя и работодателя |
| `alerts` | 16 | 14 | Уведомления о резюме |
| `errors` | 12 | 12 | Страница 404, сообщения о ролях и ошибки HTTP фреймворка |
| `mail` | 12 | 12 | Письмо об отклике |
| `home` | 9 | 9 | Главная страница |
| `companies` | 7 | 6 | Значения по умолчанию и ошибки компании |
| `contact` | 7 | 7 | Форма обратной связи без серверной обработки |
| `employer` | 6 | 6 | Главная страница работодателя |
| `skills` | 5 | 5 | Выбор навыков |
| `enums` | 4 | 7 | Подписи ролей и состояний откликов и вакансий |
| `search` | 3 | 3 | Операторы логического поиска |
| `about` | 3 | 3 | Временные тексты страницы о проекте |
| **Итого** | **336** | **299** |  |

Распределение переводимых вхождений по видам. Ссылки — 45, подписи — 45, ошибки — 41, атрибуты валидации — 30, заголовки — 26, кнопки — 21, обычный текст — 17, справочные данные — 13, пустые состояния — 13, письма — 12, подсказки в полях — 11, загрузка — 9, сообщения об успехе — 8, серверные тексты — 7, строки фреймворка — 7, подписи ARIA — 5, подписи перечислений — 4, сохраняемые значения по умолчанию — 3, форматы — 3, элементы синтаксиса — 3, тексты для экранных дикторов — 3, формы множественного числа — 3, сообщения валидации — 2, название продукта — 2, подтверждение — 1, альтернативный текст — 1, заголовок документа — 1.

## 3. Итоги по файлам

| Файл | Строки | Переводимые | Вывод серверных строк | Журналы | Без перевода | Ложные срабатывания |
|---|---|---|---|---|---|---|
| `app/Http/Controllers/Api/ApplicationController.php` | 7 | 6 | 0 | 1 | 0 | 0 |
| `app/Http/Controllers/Api/AuthController.php` | 9 | 8 | 0 | 0 | 1 | 0 |
| `app/Http/Controllers/Api/CandidateController.php` | 2 | 2 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/ChatController.php` | 8 | 8 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/CompanyController.php` | 6 | 6 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/JobController.php` | 4 | 4 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/ProfileController.php` | 2 | 2 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/ResumeAlertController.php` | 4 | 4 | 0 | 0 | 0 | 0 |
| `app/Http/Controllers/Api/SkillController.php` | 2 | 2 | 0 | 0 | 0 | 0 |
| `app/Http/Middleware/EnsureUserHasRole.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `app/Http/Requests/StoreJobRequest.php` | 8 | 8 | 0 | 0 | 0 | 0 |
| `app/Http/Requests/UpdateJobRequest.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `app/Http/Resources/JobResource.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `app/Mail/JobAppliedMail.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `app/Support/BooleanSearch.php` | 4 | 3 | 0 | 0 | 0 | 1 |
| `database/factories/ResumeAlertFactory.php` | 1 | 0 | 0 | 0 | 1 | 0 |
| `database/migrations/2026_02_16_103000_create_chat_tables.php` | 1 | 0 | 0 | 0 | 0 | 1 |
| `database/seeders/DatabaseSeeder.php` | 34 | 13 | 0 | 0 | 21 | 0 |
| `resources/js/App.vue` | 23 | 23 | 0 | 0 | 0 | 0 |
| `resources/js/components/SkillPicker.vue` | 6 | 5 | 0 | 0 | 1 | 0 |
| `resources/js/components/StatusBadge.vue` | 6 | 1 | 0 | 0 | 0 | 5 |
| `resources/js/components/job/JobCard.vue` | 5 | 3 | 0 | 0 | 2 | 0 |
| `resources/js/components/job/JobFilters.vue` | 9 | 8 | 0 | 1 | 0 | 0 |
| `resources/js/components/layout/Footer.vue` | 7 | 7 | 0 | 0 | 0 | 0 |
| `resources/js/services/api.js` | 3 | 2 | 0 | 0 | 0 | 1 |
| `resources/js/stores/auth.js` | 5 | 3 | 0 | 2 | 0 | 0 |
| `resources/js/stores/job.js` | 4 | 3 | 0 | 1 | 0 | 0 |
| `resources/js/views/AboutView.vue` | 3 | 3 | 0 | 0 | 0 | 0 |
| `resources/js/views/Auth/LoginView.vue` | 8 | 6 | 2 | 0 | 0 | 0 |
| `resources/js/views/Auth/RegisterView.vue` | 12 | 10 | 2 | 0 | 0 | 0 |
| `resources/js/views/ChatView.vue` | 17 | 14 | 3 | 0 | 0 | 0 |
| `resources/js/views/ContactView.vue` | 8 | 7 | 0 | 1 | 0 | 0 |
| `resources/js/views/Employer/CandidateMatch.vue` | 10 | 9 | 1 | 0 | 0 | 0 |
| `resources/js/views/Employer/CandidateSearch.vue` | 10 | 9 | 1 | 0 | 0 | 0 |
| `resources/js/views/Employer/EmployerDashboard.vue` | 24 | 22 | 2 | 0 | 0 | 0 |
| `resources/js/views/Employer/ResumeAlerts.vue` | 19 | 15 | 4 | 0 | 0 | 0 |
| `resources/js/views/HomeView.vue` | 16 | 9 | 0 | 0 | 7 | 0 |
| `resources/js/views/Jobs/JobCreate.vue` | 30 | 21 | 9 | 0 | 0 | 0 |
| `resources/js/views/Jobs/JobIndex.vue` | 7 | 6 | 1 | 0 | 0 | 0 |
| `resources/js/views/Jobs/JobShow.vue` | 43 | 36 | 5 | 1 | 1 | 0 |
| `resources/js/views/NotFoundView.vue` | 6 | 4 | 0 | 0 | 2 | 0 |
| `resources/js/views/Seeker/Profile.vue` | 26 | 21 | 2 | 0 | 3 | 0 |
| `resources/views/app.blade.php` | 2 | 1 | 0 | 0 | 1 | 0 |
| `resources/views/emails/job-applied.blade.php` | 11 | 11 | 0 | 0 | 0 | 0 |
| `routes/console.php` | 1 | 0 | 0 | 0 | 1 | 0 |
| `vendor/laravel/framework/src/Illuminate/Auth/Access/AuthorizationException.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Auth/AuthenticationException.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Database/Eloquent/ModelNotFoundException.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/PreventRequestForgery.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Routing/Middleware/ThrottleRequests.php` | 1 | 1 | 0 | 0 | 0 | 0 |
| `vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php` | 2 | 0 | 0 | 0 | 2 | 0 |
| `vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php` | 1 | 0 | 1 | 0 | 0 | 0 |
| **Итого** | **427** | **336** | **33** | **7** | **43** | **8** |

## 4. Исходные тексты

`file:line` обозначает первую строку текста, а `(+:N)` — дополнительные строки с частями того же предложения. В столбце «Исходный текст» сохранены английские строки и выражения с `{parameters}`. Комментарии описывают работу кода на дату аудита.

### 4.1 Интерфейс Vue и JavaScript, 279 строк

| Файл и строка | Исходный текст | Вид | Предлагаемый ключ | Примечание |
|---|---|---|---|---|
| `resources/js/App.vue:20` | `Home` | ссылка | `nav.main.home` |  |
| `resources/js/App.vue:21` | `Find Jobs` | ссылка | `nav.main.find_jobs` |  |
| `resources/js/App.vue:22` | `About Us` | ссылка | `nav.main.about` |  |
| `resources/js/App.vue:23` | `Contact Us` | ссылка | `nav.main.contact` |  |
| `resources/js/App.vue:32` | `Global` | ARIA | `nav.main.aria_label` |  |
| `resources/js/App.vue:35` | `Job Board` | название продукта | `common.app.name` |  |
| `resources/js/App.vue:40` | `Open main menu` | текст для экранного диктора | `nav.menu.open` |  |
| `resources/js/App.vue:56` | `Log in` | ссылка | `nav.auth.login` |  |
| `resources/js/App.vue:57` | `Register` | ссылка | `nav.auth.register` |  |
| `resources/js/App.vue:65` | `Profile` | ссылка | `nav.user.profile` |  |
| `resources/js/App.vue:66` | `Messages` | ссылка | `nav.user.messages` |  |
| `resources/js/App.vue:67` | `Dashboard` | ссылка | `nav.user.dashboard` |  |
| `resources/js/App.vue:68` | `Post a Job` | ссылка | `nav.user.post_job` |  |
| `resources/js/App.vue:69` | `Log out` | кнопка | `nav.user.logout` |  |
| `resources/js/App.vue:79` | `Job Board` | название продукта | `common.app.name` |  |
| `resources/js/App.vue:82` | `Close menu` | текст для экранного диктора | `nav.menu.close` |  |
| `resources/js/App.vue:101` | `Log in` | ссылка | `nav.auth.login` |  |
| `resources/js/App.vue:102` | `Register` | ссылка | `nav.auth.register` |  |
| `resources/js/App.vue:108` | `Profile` | ссылка | `nav.user.profile` |  |
| `resources/js/App.vue:109` | `Messages` | ссылка | `nav.user.messages` |  |
| `resources/js/App.vue:110` | `Dashboard` | ссылка | `nav.user.dashboard` |  |
| `resources/js/App.vue:111` | `Post a Job` | ссылка | `nav.user.post_job` |  |
| `resources/js/App.vue:112` | `Log out` | кнопка | `nav.user.logout` |  |
| `resources/js/components/job/JobCard.vue:42` | `{{ job.type }}` | текст сервера | `lookups.job_types.{slug}` | Название типа занятости из базы, показанное дословно |
| `resources/js/components/job/JobCard.vue:45` | `Salary not specified` | подпись | `jobs.salary.not_specified` |  |
| `resources/js/components/job/JobCard.vue:56` | `View Details` | ссылка | `jobs.card.view_details` | Исходный текст — `View Details →`. Стрелка была символом с `aria-hidden`, который предлагалось заменить иконкой |
| `resources/js/components/job/JobFilters.vue:54` | `Search` | подпись | `jobs.filters.search` |  |
| `resources/js/components/job/JobFilters.vue:59` | `Keywords, companies...` | подсказка | `jobs.filters.search_placeholder` |  |
| `resources/js/components/job/JobFilters.vue:66` | `Category` | подпись | `jobs.fields.category` |  |
| `resources/js/components/job/JobFilters.vue:72` | `All Categories` | подпись | `jobs.filters.all_categories` |  |
| `resources/js/components/job/JobFilters.vue:74` | `{{ cat.name }}` | текст сервера | `lookups.categories.{slug}` | Название категории из базы |
| `resources/js/components/job/JobFilters.vue:81` | `Job Type` | подпись | `jobs.fields.job_type` |  |
| `resources/js/components/job/JobFilters.vue:87` | `All Types` | подпись | `jobs.filters.all_types` |  |
| `resources/js/components/job/JobFilters.vue:89` | `{{ type.name }}` | текст сервера | `lookups.job_types.{slug}` | Название типа занятости из базы |
| `resources/js/components/layout/Footer.vue:4` | `Footer` | ARIA | `nav.footer.aria_label` |  |
| `resources/js/components/layout/Footer.vue:6` | `Home` | ссылка | `nav.main.home` |  |
| `resources/js/components/layout/Footer.vue:9` | `Find Jobs` | ссылка | `nav.main.find_jobs` |  |
| `resources/js/components/layout/Footer.vue:12` | `About` | ссылка | `nav.footer.about` |  |
| `resources/js/components/layout/Footer.vue:15` | `Contact` | ссылка | `nav.footer.contact` |  |
| `resources/js/components/layout/Footer.vue:21` | `GitHub` | текст для экранного диктора | `nav.footer.github` |  |
| `resources/js/components/layout/Footer.vue:27` | `© {year} {app}, Inc. All rights reserved.` | текст | `nav.footer.copyright` | Год 2026 задан литералом |
| `resources/js/components/SkillPicker.vue:14` | `Skills` | подпись | `skills.picker.label` |  |
| `resources/js/components/SkillPicker.vue:22` | `Type to search skills...` | подсказка | `skills.picker.placeholder` |  |
| `resources/js/components/SkillPicker.vue:55` | `Could not search skills.` | ошибка | `skills.picker.search_failed` |  |
| `resources/js/components/SkillPicker.vue:102` | `No skills match "{query}".` | пустое состояние | `skills.picker.no_match` |  |
| `resources/js/components/SkillPicker.vue:109` | `Remove {name}` | ARIA | `skills.picker.remove` |  |
| `resources/js/components/StatusBadge.vue:24` | `{{ status }}` | подпись перечисления | `enums.application_status.{pending,reviewed,rejected,hired}` | Подпись выводилась из перечисления (`pending`, `hired`). Предлагалась явная карта соответствия статусов ключам |
| `resources/js/services/api.js:22` | `Something went wrong. Please try again.` | ошибка | `common.errors.generic` |  |
| `resources/js/services/api.js:24` | `Could not reach the server. Check your connection and try again.` | ошибка | `common.errors.network` |  |
| `resources/js/stores/auth.js:40` | `Please check the form and try again.` | ошибка | `common.errors.check_form` |  |
| `resources/js/stores/auth.js:43` | `Your session expired. Please refresh the page and try again.` | ошибка | `common.errors.session_expired` |  |
| `resources/js/stores/auth.js:45` | `Something went wrong (HTTP {status}). Please try again.` | ошибка | `common.errors.generic_with_status` |  |
| `resources/js/stores/job.js:35` | `Failed to fetch jobs` | ошибка | `jobs.errors.load_failed` |  |
| `resources/js/stores/job.js:54` | `Failed to fetch job details` | ошибка | `jobs.errors.detail_load_failed` |  |
| `resources/js/stores/job.js:69` | `Failed to create job` | ошибка | `jobs.errors.create_failed` |  |
| `resources/js/views/AboutView.vue:3` | `About Us` | заголовок | `about.title` |  |
| `resources/js/views/AboutView.vue:6` | `Welcome to Job Board! We are dedicated to connecting talented professionals with top companies.` | текст | `about.intro` |  |
| `resources/js/views/AboutView.vue:9` | `This is a placeholder for the About Us page content.` | текст | `about.placeholder` |  |
| `resources/js/views/Auth/LoginView.vue:37` | `Sign in to your account` | заголовок | `auth.login.title` |  |
| `resources/js/views/Auth/LoginView.vue:44` | `{{ authStore.generalError }}` | текст сервера | `errors.codes.*` | Текст из ответа сервера или резервное сообщение хранилища |
| `resources/js/views/Auth/LoginView.vue:49` | `{{ errors[0] }}` | текст сервера | `validation.*` | Первое английское сообщение Laravel о проверке поля |
| `resources/js/views/Auth/LoginView.vue:54` | `Email address` | подпись | `auth.fields.email` |  |
| `resources/js/views/Auth/LoginView.vue:62` | `Password` | подпись | `auth.fields.password` |  |
| `resources/js/views/Auth/LoginView.vue:64` | `Forgot password?` | ссылка | `auth.login.forgot_password` |  |
| `resources/js/views/Auth/LoginView.vue:73` | `Sign in` | кнопка | `auth.login.submit` |  |
| `resources/js/views/Auth/LoginView.vue:78 (+:80)` | `Not a member? <link>Start a 14 day free trial</link>` | текст | `auth.login.no_account` | Предложение разбито на части вокруг `router-link` регистрации. Пробного периода не было |
| `resources/js/views/Auth/RegisterView.vue:40` | `Create your account` | заголовок | `auth.register.title` |  |
| `resources/js/views/Auth/RegisterView.vue:47` | `{{ authStore.generalError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Auth/RegisterView.vue:52` | `{{ errors[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Auth/RegisterView.vue:57` | `Full Name` | подпись | `auth.fields.name` |  |
| `resources/js/views/Auth/RegisterView.vue:64` | `Email address` | подпись | `auth.fields.email` |  |
| `resources/js/views/Auth/RegisterView.vue:71` | `Password` | подпись | `auth.fields.password` |  |
| `resources/js/views/Auth/RegisterView.vue:78` | `Confirm Password` | подпись | `auth.fields.password_confirmation` |  |
| `resources/js/views/Auth/RegisterView.vue:86` | `I am a...` | подпись | `auth.register.role_label` |  |
| `resources/js/views/Auth/RegisterView.vue:88` | `Job Seeker` | подпись перечисления | `enums.role.seeker` |  |
| `resources/js/views/Auth/RegisterView.vue:89` | `Employer` | подпись перечисления | `enums.role.employer` |  |
| `resources/js/views/Auth/RegisterView.vue:95` | `Register` | кнопка | `auth.register.submit` |  |
| `resources/js/views/Auth/RegisterView.vue:100 (+:102)` | `Already have an account? <link>Sign in</link>` | текст | `auth.register.have_account` |  |
| `resources/js/views/ChatView.vue:26` | `toLocaleTimeString([]` | формат | `common.format.time` | Используется язык браузера (`[]`) |
| `resources/js/views/ChatView.vue:45` | `Failed to load messages.` | ошибка | `chat.errors.messages_load_failed` |  |
| `resources/js/views/ChatView.vue:62` | `Failed to load conversations.` | ошибка | `chat.errors.conversations_load_failed` |  |
| `resources/js/views/ChatView.vue:83` | `Failed to send message.` | ошибка | `chat.errors.send_failed` |  |
| `resources/js/views/ChatView.vue:96` | `Messages` | заголовок | `chat.list.title` |  |
| `resources/js/views/ChatView.vue:99` | `Loading...` | загрузка | `common.states.loading` |  |
| `resources/js/views/ChatView.vue:100` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/ChatView.vue:102` | `No conversations yet.` | пустое состояние | `chat.list.empty` |  |
| `resources/js/views/ChatView.vue:120` | `Re: {title}` | подпись | `chat.list.regarding_short` |  |
| `resources/js/views/ChatView.vue:144` | `Regarding: {title}` | подпись | `chat.window.regarding` |  |
| `resources/js/views/ChatView.vue:152` | `Loading messages...` | загрузка | `chat.window.loading_messages` |  |
| `resources/js/views/ChatView.vue:153` | `{{ messagesError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/ChatView.vue:171` | `{{ sendError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/ChatView.vue:173` | `Type a message...` | подсказка | `chat.composer.placeholder` |  |
| `resources/js/views/ChatView.vue:173` | `Message` | ARIA | `chat.composer.aria_label` |  |
| `resources/js/views/ChatView.vue:177` | `Send` | кнопка | `chat.composer.send` |  |
| `resources/js/views/ChatView.vue:183` | `Select a conversation to start chatting` | пустое состояние | `chat.window.select_prompt` |  |
| `resources/js/views/ContactView.vue:21` | `Contact Us` | заголовок | `contact.title` |  |
| `resources/js/views/ContactView.vue:24` | `Thank you for contacting us! We'll get back to you soon.` | успех | `contact.thanks` |  |
| `resources/js/views/ContactView.vue:25` | `Send another message` | кнопка | `contact.send_another` |  |
| `resources/js/views/ContactView.vue:30` | `Name` | подпись | `contact.fields.name` |  |
| `resources/js/views/ContactView.vue:37` | `Email` | подпись | `contact.fields.email` |  |
| `resources/js/views/ContactView.vue:44` | `Message` | подпись | `contact.fields.message` |  |
| `resources/js/views/ContactView.vue:52` | `Send Message` | кнопка | `contact.submit` |  |
| `resources/js/views/Employer/CandidateMatch.vue:23` | `Failed to load matching candidates.` | ошибка | `candidates.errors.match_failed` |  |
| `resources/js/views/Employer/CandidateMatch.vue:34` | `Candidate Matches for {job}` | заголовок | `candidates.match.title` |  |
| `resources/js/views/Employer/CandidateMatch.vue:34` | `Job #{id}` | подпись | `candidates.match.job_fallback` |  |
| `resources/js/views/Employer/CandidateMatch.vue:36` | `Seekers ranked by how many of the job's skills they have.` | текст | `candidates.match.subtitle` |  |
| `resources/js/views/Employer/CandidateMatch.vue:37` | `View job` | ссылка | `candidates.match.view_job` |  |
| `resources/js/views/Employer/CandidateMatch.vue:40` | `Loading matches...` | загрузка | `candidates.match.loading` |  |
| `resources/js/views/Employer/CandidateMatch.vue:42` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/CandidateMatch.vue:45` | `Showing the top {shown} of {total} candidates.` | текст | `candidates.match.showing_top` |  |
| `resources/js/views/Employer/CandidateMatch.vue:53` | `{count} matched skill \| {count} matched skills` | форма числа | `candidates.fields.matched_skills` | Исходная подпись — `{count} Matched Skills`. Формы единственного числа не было |
| `resources/js/views/Employer/CandidateMatch.vue:73` | `No matching candidates found. Candidates are matched on the job's required skills.` | пустое состояние | `candidates.match.empty` |  |
| `resources/js/views/Employer/CandidateSearch.vue:24` | `Failed to search candidates.` | ошибка | `candidates.errors.search_failed` |  |
| `resources/js/views/Employer/CandidateSearch.vue:35` | `Candidate Search` | заголовок | `candidates.search.title` |  |
| `resources/js/views/Employer/CandidateSearch.vue:40` | `Keywords (Boolean Search)` | подпись | `candidates.search.keywords_label` |  |
| `resources/js/views/Employer/CandidateSearch.vue:44` | `e.g. PHP AND Laravel` | подсказка | `candidates.search.keywords_placeholder` |  |
| `resources/js/views/Employer/CandidateSearch.vue:49` | `Skills (Smart Search)` | подпись | `candidates.search.skills_label` |  |
| `resources/js/views/Employer/CandidateSearch.vue:54` | `Search Candidates` | кнопка | `candidates.search.submit` |  |
| `resources/js/views/Employer/CandidateSearch.vue:59` | `Loading...` | загрузка | `common.states.loading` |  |
| `resources/js/views/Employer/CandidateSearch.vue:61` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/CandidateSearch.vue:71` | `{count} matched skill \| {count} matched skills` | форма числа | `candidates.fields.matched_skills` |  |
| `resources/js/views/Employer/CandidateSearch.vue:91` | `No candidates found.` | пустое состояние | `candidates.search.empty` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:40` | `Please write a message first.` | ошибка | `chat.errors.message_required` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:57` | `Failed to start chat. Please try again.` | ошибка | `chat.errors.start_failed` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:68` | `Failed to load applications.` | ошибка | `applications.errors.employer_load_failed` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:80` | `Employer Dashboard` | заголовок | `employer.dashboard.title` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:82` | `Candidate Search` | ссылка | `candidates.search.title` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:83` | `Resume Alerts` | ссылка | `alerts.title` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:87` | `Loading applications...` | загрузка | `applications.list.loading` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:88` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:92` | `You haven't posted any jobs yet.` | пустое состояние | `employer.dashboard.no_jobs` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:93` | `Post your first job` | ссылка | `employer.dashboard.post_first_job` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:101` | `{count} application \| {count} applications` | форма числа | `applications.employer.count` | Форма числа строилась выражением `Application{{ n !== 1 ? 's' : '' }}`. Парсер не выделял суффикс, поэтому запись добавлена вручную |
| `resources/js/views/Employer/EmployerDashboard.vue:105` | `View Job` | ссылка | `employer.dashboard.view_job` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:106` | `Find Candidates` | ссылка | `employer.dashboard.find_candidates` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:128` | `Chat` | кнопка | `employer.dashboard.chat` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:131` | `View Resume` | ссылка | `applications.employer.view_resume` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:136` | `Cover Letter:` | подпись | `applications.employer.cover_letter` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:142` | `No applications received yet.` | пустое состояние | `applications.employer.empty` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:157` | `Start Conversation with {name}` | заголовок | `chat.start.title` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:159` | `Respond to their application for "{job}".` | текст | `chat.start.subtitle` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:160` | `Message` | ARIA | `chat.composer.aria_label` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:160` | `Enter your message...` | подсказка | `chat.start.placeholder` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:161` | `{{ chatError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:166` | `Send Message` | кнопка | `chat.start.submit` |  |
| `resources/js/views/Employer/EmployerDashboard.vue:169` | `Cancel` | кнопка | `common.actions.cancel` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:20` | `Failed to load alerts.` | ошибка | `alerts.errors.load_failed` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:37` | `Failed to create alert.` | ошибка | `alerts.errors.create_failed` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:44` | `Delete this alert?` | подтверждение | `alerts.confirm.delete` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:50` | `Failed to delete alert.` | ошибка | `alerts.errors.delete_failed` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:59` | `Resume Alerts` | заголовок | `alerts.title` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:63` | `Create New Alert` | заголовок | `alerts.create.title` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:64` | `{{ formError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:67` | `Alert Name` | подпись | `alerts.fields.name` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:70` | `e.g. Senior PHP Devs` | подсказка | `alerts.fields.name_placeholder` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:71` | `{{ formErrors.name[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:74` | `Keywords` | подпись | `alerts.fields.keywords` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:77` | `e.g. Laravel, Vue, MySQL` | подсказка | `alerts.fields.keywords_placeholder` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:78` | `{{ formErrors.keywords[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:82` | `Create Alert` | кнопка | `alerts.create.submit` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:89` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:90` | `Loading...` | загрузка | `common.states.loading` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:91` | `No alerts configured.` | пустое состояние | `alerts.list.empty` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:98` | `Keywords: {keywords}` | подпись | `alerts.list.keywords` |  |
| `resources/js/views/Employer/ResumeAlerts.vue:100` | `Delete` | кнопка | `common.actions.delete` |  |
| `resources/js/views/HomeView.vue:26` | `(decorative image: should become alt="")` | альтернативный текст | `home.hero.image_alt` |  |
| `resources/js/views/HomeView.vue:29` | `Find Your Dream Job Today` | заголовок | `home.hero.title` |  |
| `resources/js/views/HomeView.vue:30` | `Discover thousands of job opportunities from top companies. Your next career move is just a click away.` | текст | `home.hero.subtitle` |  |
| `resources/js/views/HomeView.vue:32` | `Browse Jobs` | ссылка | `home.hero.browse_jobs` |  |
| `resources/js/views/HomeView.vue:33` | `Get Started` | ссылка | `home.hero.get_started` |  |
| `resources/js/views/HomeView.vue:43` | `Featured Jobs` | заголовок | `home.featured.title` |  |
| `resources/js/views/HomeView.vue:44` | `Explore the latest opportunities hand-picked for you.` | текст | `home.featured.subtitle` |  |
| `resources/js/views/HomeView.vue:50` | `View all jobs` | ссылка | `home.featured.view_all` |  |
| `resources/js/views/HomeView.vue:58` | `Trusted by the world’s most innovative teams` | заголовок | `home.trusted.title` |  |
| `resources/js/views/Jobs/JobCreate.vue:38` | `Could not load categories and job types.` | ошибка | `jobs.errors.options_load_failed` |  |
| `resources/js/views/Jobs/JobCreate.vue:63` | `Could not post the job. Please try again.` | ошибка | `jobs.form.submit_failed` |  |
| `resources/js/views/Jobs/JobCreate.vue:73` | `Post a New Job` | заголовок | `jobs.form.title_new` |  |
| `resources/js/views/Jobs/JobCreate.vue:78` | `{{ submitError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:82` | `Job Title` | подпись | `jobs.fields.title` |  |
| `resources/js/views/Jobs/JobCreate.vue:84` | `e.g. Senior Software Engineer` | подсказка | `jobs.fields.title_placeholder` |  |
| `resources/js/views/Jobs/JobCreate.vue:85` | `{{ errors.title[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:91` | `Company Name` | подпись | `jobs.fields.company_name` |  |
| `resources/js/views/Jobs/JobCreate.vue:93` | `e.g. Acme Corp` | подсказка | `jobs.fields.company_name_placeholder` |  |
| `resources/js/views/Jobs/JobCreate.vue:94` | `{{ errors.company_name[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:101` | `Category` | подпись | `jobs.fields.category` |  |
| `resources/js/views/Jobs/JobCreate.vue:104` | `Select a category` | подпись | `jobs.form.select_category` |  |
| `resources/js/views/Jobs/JobCreate.vue:105` | `{{ cat.name }}` | текст сервера | `lookups.categories.{slug}` | Название категории из базы |
| `resources/js/views/Jobs/JobCreate.vue:107` | `{{ errors.category_id[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:113` | `Job Type` | подпись | `jobs.fields.job_type` |  |
| `resources/js/views/Jobs/JobCreate.vue:116` | `Select a job type` | подпись | `jobs.form.select_job_type` |  |
| `resources/js/views/Jobs/JobCreate.vue:117` | `{{ type.name }}` | текст сервера | `lookups.job_types.{slug}` | Название типа занятости из базы |
| `resources/js/views/Jobs/JobCreate.vue:119` | `{{ errors.job_type_id[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:126` | `Location` | подпись | `jobs.fields.location` |  |
| `resources/js/views/Jobs/JobCreate.vue:128` | `e.g. Remote, New York, NY` | подсказка | `jobs.fields.location_placeholder` |  |
| `resources/js/views/Jobs/JobCreate.vue:129` | `{{ errors.location[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:135` | `Salary Range` | подпись | `jobs.fields.salary_range` |  |
| `resources/js/views/Jobs/JobCreate.vue:137` | `e.g. $100k - $120k` | подсказка | `jobs.fields.salary_placeholder` |  |
| `resources/js/views/Jobs/JobCreate.vue:138` | `{{ errors.salary_range[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:144` | `Job Description` | подпись | `jobs.fields.description` |  |
| `resources/js/views/Jobs/JobCreate.vue:147` | `{{ errors.description[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:153` | `Required Skills` | подпись | `jobs.fields.skills_required` |  |
| `resources/js/views/Jobs/JobCreate.vue:154` | `{{ errors.skills[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobCreate.vue:158` | `Cancel` | кнопка | `common.actions.cancel` |  |
| `resources/js/views/Jobs/JobCreate.vue:159` | `Post Job` | кнопка | `jobs.form.submit` |  |
| `resources/js/views/Jobs/JobIndex.vue:32` | `Find Your Dream Job` | заголовок | `jobs.index.title` |  |
| `resources/js/views/Jobs/JobIndex.vue:40` | `Loading jobs...` | загрузка | `jobs.index.loading` |  |
| `resources/js/views/Jobs/JobIndex.vue:44` | `{{ jobStore.error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Jobs/JobIndex.vue:57` | `No jobs found matching your criteria.` | пустое состояние | `jobs.index.empty` |  |
| `resources/js/views/Jobs/JobIndex.vue:67` | `Previous` | кнопка | `common.pagination.previous` |  |
| `resources/js/views/Jobs/JobIndex.vue:70` | `Page {current} of {last}` | подпись | `common.pagination.page_of` |  |
| `resources/js/views/Jobs/JobIndex.vue:77` | `Next` | кнопка | `common.pagination.next` |  |
| `resources/js/views/Jobs/JobShow.vue:74` | `Please choose your resume (PDF, DOC or DOCX).` | ошибка | `applications.apply.errors.resume_required` |  |
| `resources/js/views/Jobs/JobShow.vue:86` | `Application submitted successfully!` | успех | `applications.apply.success` |  |
| `resources/js/views/Jobs/JobShow.vue:91` | `You have already applied for this job.` | ошибка | `applications.apply.errors.already_applied` |  |
| `resources/js/views/Jobs/JobShow.vue:96` | `This job is not accepting applications.` | ошибка | `applications.apply.errors.job_closed` |  |
| `resources/js/views/Jobs/JobShow.vue:99` | `Could not submit your application. Please try again.` | ошибка | `applications.apply.errors.submit_failed` |  |
| `resources/js/views/Jobs/JobShow.vue:110` | `Back to jobs` | ссылка | `jobs.show.back_to_jobs` |  |
| `resources/js/views/Jobs/JobShow.vue:114` | `Loading job...` | загрузка | `jobs.show.loading` |  |
| `resources/js/views/Jobs/JobShow.vue:118` | `Job not found` | заголовок | `jobs.show.not_found.title` |  |
| `resources/js/views/Jobs/JobShow.vue:119` | `This job may have been removed or the link is wrong.` | текст | `jobs.show.not_found.message` |  |
| `resources/js/views/Jobs/JobShow.vue:120` | `Browse all jobs` | ссылка | `jobs.show.not_found.browse` |  |
| `resources/js/views/Jobs/JobShow.vue:124` | `{{ jobStore.error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Jobs/JobShow.vue:125` | `Try again` | кнопка | `common.actions.try_again` |  |
| `resources/js/views/Jobs/JobShow.vue:145` | `{{ job.type }}` | текст сервера | `lookups.job_types.{slug}` | Название типа занятости из базы |
| `resources/js/views/Jobs/JobShow.vue:146` | `{{ job.category }}` | текст сервера | `lookups.categories.{slug}` | Название категории из базы |
| `resources/js/views/Jobs/JobShow.vue:147` | `Salary not specified` | подпись | `jobs.salary.not_specified` |  |
| `resources/js/views/Jobs/JobShow.vue:148` | `Closed` | подпись перечисления | `enums.job_status.closed` |  |
| `resources/js/views/Jobs/JobShow.vue:152` | `Posted {time}` | текст | `jobs.show.posted` |  |
| `resources/js/views/Jobs/JobShow.vue:157` | `Job description` | заголовок | `jobs.show.description_heading` |  |
| `resources/js/views/Jobs/JobShow.vue:161` | `Skills` | заголовок | `jobs.show.skills_heading` |  |
| `resources/js/views/Jobs/JobShow.vue:167` | `No specific skills listed.` | пустое состояние | `jobs.show.no_skills` |  |
| `resources/js/views/Jobs/JobShow.vue:174` | `Apply` | заголовок | `applications.apply.title` |  |
| `resources/js/views/Jobs/JobShow.vue:177` | `You posted this job.` | текст | `jobs.show.owner.posted_by_you` |  |
| `resources/js/views/Jobs/JobShow.vue:178` | `View matching candidates` | ссылка | `jobs.show.owner.view_matches` |  |
| `resources/js/views/Jobs/JobShow.vue:179` | `View applications` | ссылка | `jobs.show.owner.view_applications` |  |
| `resources/js/views/Jobs/JobShow.vue:182` | `This job is closed and no longer accepts applications.` | текст | `applications.apply.closed` |  |
| `resources/js/views/Jobs/JobShow.vue:186 (+:187)` | `<link>Log in to apply</link> for this job.` | ссылка | `applications.apply.guest_login` |  |
| `resources/js/views/Jobs/JobShow.vue:190 (+:191)` | `New here? <link>Create an account</link>` | текст | `applications.apply.guest_register` |  |
| `resources/js/views/Jobs/JobShow.vue:197` | `You have applied for this job.` | успех | `applications.apply.applied` |  |
| `resources/js/views/Jobs/JobShow.vue:198` | `Status: {status}` | подпись | `applications.apply.status_label` |  |
| `resources/js/views/Jobs/JobShow.vue:199` | `See all my applications` | ссылка | `applications.apply.see_all` |  |
| `resources/js/views/Jobs/JobShow.vue:203` | `{{ applyError }}` | текст сервера | `errors.codes.*` | Сообщение для HTTP 409 поступает от сервера |
| `resources/js/views/Jobs/JobShow.vue:207` | `{{ applyError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Jobs/JobShow.vue:210` | `Resume (PDF, DOC or DOCX, max {max} MB)` | подпись | `applications.apply.resume_label` |  |
| `resources/js/views/Jobs/JobShow.vue:213` | `{{ fieldErrors.resume[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobShow.vue:217` | `Cover letter (optional)` | подпись | `applications.apply.cover_letter_label` |  |
| `resources/js/views/Jobs/JobShow.vue:220` | `{{ fieldErrors.cover_letter[0] }}` | текст сервера | `validation.*` |  |
| `resources/js/views/Jobs/JobShow.vue:225` | `Submitting...` | кнопка | `applications.apply.submitting` |  |
| `resources/js/views/Jobs/JobShow.vue:225` | `Submit application` | кнопка | `applications.apply.submit` |  |
| `resources/js/views/Jobs/JobShow.vue:230` | `Employer accounts cannot apply to jobs.` | текст | `applications.apply.employer_note` |  |
| `resources/js/views/Jobs/JobShow.vue:234` | `About {name}` | заголовок | `jobs.show.about_company` |  |
| `resources/js/views/Jobs/JobShow.vue:237` | `No company description yet.` | пустое состояние | `companies.no_description` |  |
| `resources/js/views/NotFoundView.vue:4` | `Page not found` | заголовок | `errors.not_found.title` |  |
| `resources/js/views/NotFoundView.vue:5` | `Sorry, we couldn't find the page you're looking for.` | текст | `errors.not_found.message` |  |
| `resources/js/views/NotFoundView.vue:7` | `Go back home` | ссылка | `errors.not_found.home` |  |
| `resources/js/views/NotFoundView.vue:8` | `Browse jobs` | ссылка | `errors.not_found.browse_jobs` |  |
| `resources/js/views/Seeker/Profile.vue:25` | `Failed to load your applications.` | ошибка | `profile.errors.applications_load_failed` |  |
| `resources/js/views/Seeker/Profile.vue:49` | `Profile updated successfully.` | успех | `profile.skills.saved` |  |
| `resources/js/views/Seeker/Profile.vue:51` | `Failed to update profile.` | ошибка | `profile.errors.update_failed` |  |
| `resources/js/views/Seeker/Profile.vue:57` | `toLocaleDateString(undefined` | формат | `common.format.date` | Используется язык браузера (`undefined`) |
| `resources/js/views/Seeker/Profile.vue:64` | `My Profile` | заголовок | `profile.title` |  |
| `resources/js/views/Seeker/Profile.vue:67` | `Account` | заголовок | `profile.account.title` |  |
| `resources/js/views/Seeker/Profile.vue:70` | `Employer at {company}` | подпись | `profile.account.employer_at` | Фрагмент ` at {company}` выводится по условию. Предлагались два ключа или слот `{company}` vue-i18n с запасной формой |
| `resources/js/views/Seeker/Profile.vue:73` | `Dashboard` | ссылка | `nav.user.dashboard` |  |
| `resources/js/views/Seeker/Profile.vue:74` | `Post a Job` | ссылка | `nav.user.post_job` |  |
| `resources/js/views/Seeker/Profile.vue:75` | `Candidate Search` | ссылка | `candidates.search.title` |  |
| `resources/js/views/Seeker/Profile.vue:76` | `Resume Alerts` | ссылка | `alerts.title` |  |
| `resources/js/views/Seeker/Profile.vue:82` | `Manage Skills` | заголовок | `profile.skills.title` |  |
| `resources/js/views/Seeker/Profile.vue:85` | `{{ error }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Seeker/Profile.vue:87` | `empty-text="No skills added yet."` | пустое состояние | `profile.skills.empty` | Параметр компонента `SkillPicker`, атрибут которого парсер не распознавал как текст |
| `resources/js/views/Seeker/Profile.vue:87` | `Add Skills` | подпись | `profile.skills.picker_label` |  |
| `resources/js/views/Seeker/Profile.vue:91` | `Save Changes` | кнопка | `profile.skills.save` |  |
| `resources/js/views/Seeker/Profile.vue:97` | `My Applications` | заголовок | `profile.applications.title` |  |
| `resources/js/views/Seeker/Profile.vue:99` | `Loading applications...` | загрузка | `applications.list.loading` |  |
| `resources/js/views/Seeker/Profile.vue:100` | `{{ applicationsError }}` | текст сервера | `errors.codes.*` |  |
| `resources/js/views/Seeker/Profile.vue:102` | `You haven't applied to any jobs yet.` | пустое состояние | `profile.applications.empty` |  |
| `resources/js/views/Seeker/Profile.vue:103` | `Browse jobs` | ссылка | `profile.applications.browse_jobs` |  |
| `resources/js/views/Seeker/Profile.vue:111` | `Job no longer available` | подпись | `profile.applications.job_unavailable` |  |
| `resources/js/views/Seeker/Profile.vue:118` | `Applied {date}` | подпись | `profile.applications.applied_on` |  |

### 4.2 Серверный PHP, 57 строк

| Файл и строка | Исходный текст | Вид | Предлагаемый ключ | Примечание |
|---|---|---|---|---|
| `app/Http/Controllers/Api/ApplicationController.php:25` | `User does not have a company profile.` | ошибка | `companies.errors.profile_required` |  |
| `app/Http/Controllers/Api/ApplicationController.php:61` | `This job is no longer accepting applications.` | ошибка | `applications.errors.job_closed` |  |
| `app/Http/Controllers/Api/ApplicationController.php:65` | `You have already applied for this job.` | ошибка | `applications.errors.already_applied` |  |
| `app/Http/Controllers/Api/ApplicationController.php:69` | Атрибут `resume` | атрибут валидации | `validation.attributes.resume` |  |
| `app/Http/Controllers/Api/ApplicationController.php:70` | Атрибут `cover_letter` | атрибут валидации | `validation.attributes.cover_letter` |  |
| `app/Http/Controllers/Api/ApplicationController.php:90` | `Application submitted successfully!` | успех | `applications.messages.submitted` |  |
| `app/Http/Controllers/Api/AuthController.php:21` | Атрибут `name` | атрибут валидации | `validation.attributes.name` |  |
| `app/Http/Controllers/Api/AuthController.php:22` | Атрибут `email` | атрибут валидации | `validation.attributes.email` |  |
| `app/Http/Controllers/Api/AuthController.php:23` | Атрибут `password` | атрибут валидации | `validation.attributes.password` | Имя `password_confirmation` вычисляется по правилу `confirmed` |
| `app/Http/Controllers/Api/AuthController.php:24` | Атрибут `role` | атрибут валидации | `validation.attributes.role` |  |
| `app/Http/Controllers/Api/AuthController.php:37` | `{owner}'s Company` | сохраняемое значение по умолчанию | `companies.defaults.name` | Записывается в `companies.name` и преобразуется в `slug` при регистрации работодателя. Аудит предлагал хранить название как данные либо пользоваться нейтральным значением |
| `app/Http/Controllers/Api/AuthController.php:39` | `Default company profile.` | сохраняемое значение по умолчанию | `companies.defaults.description` |  |
| `app/Http/Controllers/Api/AuthController.php:65` | `The provided credentials do not match our records.` | ошибка | `auth.errors.invalid_credentials` |  |
| `app/Http/Controllers/Api/AuthController.php:90` | `Logged out successfully` | успех | `auth.messages.logged_out` |  |
| `app/Http/Controllers/Api/CandidateController.php:23` | Атрибут `search` | атрибут валидации | `validation.attributes.search` |  |
| `app/Http/Controllers/Api/CandidateController.php:55` | `You can only match candidates for your own jobs.` | ошибка | `candidates.errors.not_job_owner` |  |
| `app/Http/Controllers/Api/ChatController.php:40` | Атрибут `seeker_id` | атрибут валидации | `validation.attributes.seeker_id` |  |
| `app/Http/Controllers/Api/ChatController.php:41` | Атрибут `job_listing_id` | атрибут валидации | `validation.attributes.job_listing_id` |  |
| `app/Http/Controllers/Api/ChatController.php:46` | Атрибут `message` | атрибут валидации | `validation.attributes.message` |  |
| `app/Http/Controllers/Api/ChatController.php:48` | `The selected user is not a job seeker.` | валидация | `validation.custom.seeker_id.exists` |  |
| `app/Http/Controllers/Api/ChatController.php:49` | `The selected job does not belong to your company.` | валидация | `validation.custom.job_listing_id.exists` |  |
| `app/Http/Controllers/Api/ChatController.php:75` | `You are not part of this conversation.` | ошибка | `chat.errors.not_participant` |  |
| `app/Http/Controllers/Api/ChatController.php:91` | `You are not part of this conversation.` | ошибка | `chat.errors.not_participant` |  |
| `app/Http/Controllers/Api/ChatController.php:95` | Атрибут `content` | атрибут валидации | `validation.attributes.content` |  |
| `app/Http/Controllers/Api/CompanyController.php:38` | `You already have a company profile.` | ошибка | `companies.errors.already_exists` |  |
| `app/Http/Controllers/Api/CompanyController.php:55` | `You can only edit your own company.` | ошибка | `companies.errors.not_owner` |  |
| `app/Http/Controllers/Api/CompanyController.php:73` | Атрибут `name` | атрибут валидации | `validation.attributes.name` |  |
| `app/Http/Controllers/Api/CompanyController.php:74` | Атрибут `description` | атрибут валидации | `validation.attributes.description` |  |
| `app/Http/Controllers/Api/CompanyController.php:75` | Атрибут `website` | атрибут валидации | `validation.attributes.website` |  |
| `app/Http/Controllers/Api/CompanyController.php:76` | Атрибут `logo` | атрибут валидации | `validation.attributes.logo` |  |
| `app/Http/Controllers/Api/JobController.php:51` | `Default company profile.` | сохраняемое значение по умолчанию | `companies.defaults.description` |  |
| `app/Http/Controllers/Api/JobController.php:91` | `You can only edit your own job listings.` | ошибка | `jobs.errors.edit_forbidden` |  |
| `app/Http/Controllers/Api/JobController.php:111` | `You can only delete your own job listings.` | ошибка | `jobs.errors.delete_forbidden` |  |
| `app/Http/Controllers/Api/JobController.php:116` | `Job deleted successfully` | успех | `jobs.messages.deleted` |  |
| `app/Http/Controllers/Api/ProfileController.php:18` | Атрибут `skills` | атрибут валидации | `validation.attributes.skills` |  |
| `app/Http/Controllers/Api/ProfileController.php:26` | `Skills updated successfully.` | успех | `profile.messages.skills_updated` |  |
| `app/Http/Controllers/Api/ResumeAlertController.php:24` | Атрибут `name` | атрибут валидации | `validation.attributes.name` |  |
| `app/Http/Controllers/Api/ResumeAlertController.php:25` | Атрибут `keywords` | атрибут валидации | `validation.attributes.keywords` |  |
| `app/Http/Controllers/Api/ResumeAlertController.php:26` | Атрибут `search_criteria` | атрибут валидации | `validation.attributes.search_criteria` |  |
| `app/Http/Controllers/Api/ResumeAlertController.php:37` | `You can only delete your own alerts.` | ошибка | `alerts.errors.not_owner` |  |
| `app/Http/Controllers/Api/SkillController.php:18` | Атрибут `query` | атрибут валидации | `validation.attributes.query` |  |
| `app/Http/Controllers/Api/SkillController.php:32` | Атрибут `name` | атрибут валидации | `validation.attributes.name` |  |
| `app/Http/Middleware/EnsureUserHasRole.php:18` | `This action is only available to {role}s.` | ошибка | `errors.role_required.employer` | Подставляется роль работодателя или соискателя. Предлагались явные ключи `errors.role_required.employer` и `errors.role_required.seeker` |
| `app/Http/Requests/StoreJobRequest.php:28` | Атрибут `title` | атрибут валидации | `validation.attributes.title` |  |
| `app/Http/Requests/StoreJobRequest.php:29` | Атрибут `company_name` | атрибут валидации | `validation.attributes.company_name` |  |
| `app/Http/Requests/StoreJobRequest.php:30` | Атрибут `description` | атрибут валидации | `validation.attributes.description` |  |
| `app/Http/Requests/StoreJobRequest.php:31` | Атрибут `location` | атрибут валидации | `validation.attributes.location` |  |
| `app/Http/Requests/StoreJobRequest.php:32` | Атрибут `salary_range` | атрибут валидации | `validation.attributes.salary_range` |  |
| `app/Http/Requests/StoreJobRequest.php:33` | Атрибут `category_id` | атрибут валидации | `validation.attributes.category_id` |  |
| `app/Http/Requests/StoreJobRequest.php:34` | Атрибут `job_type_id` | атрибут валидации | `validation.attributes.job_type_id` |  |
| `app/Http/Requests/StoreJobRequest.php:35` | Атрибут `skills` | атрибут валидации | `validation.attributes.skills` |  |
| `app/Http/Requests/UpdateJobRequest.php:32` | Атрибут `status` | атрибут валидации | `validation.attributes.status` |  |
| `app/Http/Resources/JobResource.php:29` | `created_at: "2 hours ago"` | формат | `common.format.relative_time` | Относительное время формировалось на сервере на английском. В ответе также есть `posted_at` в ISO 8601 (строка 30), из которого клиент может построить подпись через `Intl.RelativeTimeFormat`. Прежнюю строку с `ago` проверяли `tests/Feature/JobTest.php:154` и `tests/Unit/JobResourceTest.php:59` |
| `app/Mail/JobAppliedMail.php:29` | `New Job Application: {title}` | письмо | `mail.job_applied.subject` |  |
| `app/Support/BooleanSearch.php:32` | Оператор `OR` | элемент синтаксиса | `search.operators.or` | Регистр букв не учитывался. Предлагалось сохранить английский оператор и при необходимости принимать локализованные варианты |
| `app/Support/BooleanSearch.php:39` | Оператор `AND` | элемент синтаксиса | `search.operators.and` |  |
| `app/Support/BooleanSearch.php:42` | Оператор `NOT` | элемент синтаксиса | `search.operators.not` |  |

### 4.3 Представления Blade и шаблон письма, 12 строк

| Файл и строка | Исходный текст | Вид | Предлагаемый ключ | Примечание |
|---|---|---|---|---|
| `resources/views/app.blade.php:7` | `<title>{{ config('app.name') }}</title>` | заголовок документа | `common.app.name` | Единственный заголовок документа. Заголовков по маршрутам и обращений к `document.title` в `resources/js` не было |
| `resources/views/emails/job-applied.blade.php:2` | `# New Job Application Received` | письмо | `mail.job_applied.title` |  |
| `resources/views/emails/job-applied.blade.php:4` | `Hello {{ $application->job->company->user->name }},` | письмо | `mail.job_applied.greeting` | После подстановки имени — `Hello {name},` |
| `resources/views/emails/job-applied.blade.php:6` | `You have received a new application for the position of **{{ $application->job->title }}**.` | письмо | `mail.job_applied.intro` | После подстановки должности — `You have received a new application for the position of **{title}**.` |
| `resources/views/emails/job-applied.blade.php:8` | `**Applicant Details:**` | письмо | `mail.job_applied.applicant_heading` |  |
| `resources/views/emails/job-applied.blade.php:10` | `- **Name:** {{ $application->user->name }}` | письмо | `mail.job_applied.name_label` |  |
| `resources/views/emails/job-applied.blade.php:11` | `- **Email:** {{ $application->user->email }}` | письмо | `mail.job_applied.email_label` |  |
| `resources/views/emails/job-applied.blade.php:13` | `**Cover Letter:**` | письмо | `mail.job_applied.cover_letter_label` |  |
| `resources/views/emails/job-applied.blade.php:15` | `{{ $application->cover_letter ?? 'No cover letter provided.' }}` | письмо | `mail.job_applied.no_cover_letter` |  |
| `resources/views/emails/job-applied.blade.php:17` | `You can view the full application and resume in your dashboard.` | письмо | `mail.job_applied.dashboard_hint` |  |
| `resources/views/emails/job-applied.blade.php:20` | `View Applications` | письмо | `mail.job_applied.button` |  |
| `resources/views/emails/job-applied.blade.php:23` | `Thanks,<br>` | письмо | `mail.signature.thanks` |  |

### 4.4 Справочники и начальные данные базы, 13 строк

| Файл и строка | Исходный текст | Вид | Предлагаемый ключ | Примечание |
|---|---|---|---|---|
| `database/seeders/DatabaseSeeder.php:22` | `Full-time` | справочные данные | `lookups.job_types.full-time` |  |
| `database/seeders/DatabaseSeeder.php:22` | `Part-time` | справочные данные | `lookups.job_types.part-time` |  |
| `database/seeders/DatabaseSeeder.php:22` | `Contract` | справочные данные | `lookups.job_types.contract` |  |
| `database/seeders/DatabaseSeeder.php:22` | `Freelance` | справочные данные | `lookups.job_types.freelance` |  |
| `database/seeders/DatabaseSeeder.php:22` | `Remote` | справочные данные | `lookups.job_types.remote` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Engineering` | справочные данные | `lookups.categories.engineering` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Design` | справочные данные | `lookups.categories.design` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Marketing` | справочные данные | `lookups.categories.marketing` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Sales` | справочные данные | `lookups.categories.sales` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Product` | справочные данные | `lookups.categories.product` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Customer Support` | справочные данные | `lookups.categories.customer-support` |  |
| `database/seeders/DatabaseSeeder.php:29` | `Finance` | справочные данные | `lookups.categories.finance` |  |
| `database/seeders/DatabaseSeeder.php:29` | `HR` | справочные данные | `lookups.categories.hr` |  |

### 4.5 Строки фреймворка из `vendor/`, 8 строк

| Файл и строка | Исходный текст | Вид | Предлагаемый ключ | Примечание |
|---|---|---|---|---|
| `vendor/laravel/framework/src/Illuminate/Auth/Access/AuthorizationException.php:32` | `This action is unauthorized.` | фреймворк | `errors.codes.forbidden` | Стандартное сообщение HTTP 403 после перехода от текстов по ролям к Laravel Policies и Gates |
| `vendor/laravel/framework/src/Illuminate/Auth/AuthenticationException.php:37` | `Unauthenticated.` | фреймворк | `errors.codes.unauthenticated` | Тело HTTP 401, которое дословно проверял `tests/Feature/AuthTest.php:216,275` |
| `vendor/laravel/framework/src/Illuminate/Database/Eloquent/ModelNotFoundException.php:42` | `No query results for model [{model}]` | фреймворк | `errors.codes.not_found` | Тело HTTP 404 для `findOrFail` и `firstOrFail` раскрывает имя класса модели даже при `APP_DEBUG=false` |
| `vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php:1103` | `Server Error` | фреймворк | `errors.codes.server_error` | Тело HTTP 500 при `APP_DEBUG=false` |
| `vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/PreventRequestForgery.php:107` | `CSRF token mismatch.` | фреймворк | `errors.codes.csrf_mismatch` | Тело HTTP 419. Интерфейс использует собственное сообщение (`stores/auth.js:43`) |
| `vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php:44` | `The route {path} could not be found.` | фреймворк | `errors.codes.route_not_found` | Тело HTTP 404 для неизвестных маршрутов `/api/*` |
| `vendor/laravel/framework/src/Illuminate/Routing/Middleware/ThrottleRequests.php:249` | `Too Many Attempts.` | фреймворк | `errors.codes.too_many_requests` | Предусмотрено для ограничителей частоты запросов, отсутствовавших на дату аудита |
| `vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php:1` | Каталог валидации целиком, около 100 сообщений | фреймворк | `validation.*` | Около 100 сообщений проверки берутся из английского файла фреймворка. Каталога `lang/` в проекте тогда не было |

## 5. Строки вне перевода

### 5.1 Сообщения журналов

Эти сообщения предназначены для разработчиков. Аудит предлагал сохранить английские тексты и передавать сведения отдельными полями журнала.

| Файл и строка | Исходный текст | Примечание |
|---|---|---|
| `app/Http/Controllers/Api/ApplicationController.php:85` | `Failed to send job application email:` | Вызов `Log::error('Failed to send job application email: '.$e->getMessage())`. Аудит предлагал сохранить английский текст и вынести сведения в отдельные поля |
| `resources/js/components/job/JobFilters.vue:29` | `Error fetching filter options` |  |
| `resources/js/stores/auth.js:77` | `Logout failed` |  |
| `resources/js/stores/auth.js:90` | `Fetch user failed:` |  |
| `resources/js/stores/job.js:37` | `Error fetching jobs:` |  |
| `resources/js/views/ContactView.vue:14` | `Form submitted:` | В консоль выводилась вся форма, включая имя, адрес почты и сообщение |
| `resources/js/views/Jobs/JobShow.vue:52` | `Failed to load your applications` |  |

### 5.2 Литералы без ключей перевода

| Файл и строка | Исходный текст | Вид | Причина |
|---|---|---|---|
| `app/Http/Controllers/Api/AuthController.php:38` | `'s Company` | сохраняемое значение по умолчанию | Идентификатор компании строился из той же строки, поэтому перевод изменил бы `slug` |
| `database/factories/ResumeAlertFactory.php:24` | `PHP AND Laravel` | начальные данные | Пример логического запроса в тестовых данных |
| `database/seeders/DatabaseSeeder.php:37` | `Test Employer` | начальные данные | Имя тестовой учётной записи |
| `database/seeders/DatabaseSeeder.php:44` | `Tech Corp` | начальные данные | Название тестовой компании |
| `database/seeders/DatabaseSeeder.php:65` | `PHP` | начальные данные | Собственные названия навыков и пользовательские данные |
| `database/seeders/DatabaseSeeder.php:65` | `Laravel` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Vue.js` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `React` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `JavaScript` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `HTML` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `CSS` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Tailwind` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `MySQL` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Node.js` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Python` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Django` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Git` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `Docker` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:65` | `AWS` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:75` | `Test Seeker` | начальные данные | Имя тестовой учётной записи |
| `database/seeders/DatabaseSeeder.php:79` | `PHP` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:79` | `Laravel` | начальные данные | Название навыка |
| `database/seeders/DatabaseSeeder.php:79` | `Vue.js` | начальные данные | Название навыка |
| `resources/js/components/job/JobCard.vue:14` | `...` | символ | Многоточие добавлялось после обрезки до 150 символов. Предлагались CSS `line-clamp` (в карточке уже был `line-clamp-2`) или сокращение на сервере |
| `resources/js/components/job/JobCard.vue:54` | `{{ job.created_at }}` | текст сервера | Сервер строил `2 hours ago` через `diffForHumans`. Клиенту предлагалось форматировать `posted_at` (ISO 8601) через `Intl.RelativeTimeFormat` |
| `resources/js/components/SkillPicker.vue:109` | `×` | символ | Знак умножения использовался для закрытия. Предлагалась иконка с `aria-hidden` |
| `resources/js/views/HomeView.vue:14` | `TechCorp` | демонстрационные данные | Временное имя компании. Предлагалось показывать компании из базы |
| `resources/js/views/HomeView.vue:15` | `InnovateX` | демонстрационные данные | Временное собственное имя компании |
| `resources/js/views/HomeView.vue:16` | `GreenEnergy` | демонстрационные данные | Временное собственное имя компании |
| `resources/js/views/HomeView.vue:17` | `FinanceFlow` | демонстрационные данные | Временное собственное имя компании |
| `resources/js/views/HomeView.vue:18` | `HealthPlus` | демонстрационные данные | Временное собственное имя компании |
| `resources/js/views/HomeView.vue:33` | `→` | символ | Стрелка в `span` с `aria-hidden`. Для RTL направление следует менять через иконку |
| `resources/js/views/HomeView.vue:50` | `→` | символ | Стрелка в `span` с `aria-hidden` |
| `resources/js/views/Jobs/JobShow.vue:152` | `{{ job.created_at }}` | текст сервера | Относительное время формировалось на сервере. Предлагалось использовать `posted_at` из того же `<time datetime>` |
| `resources/js/views/NotFoundView.vue:3` | `404` | символ | Код HTTP показан как декоративное число и сохраняется литералом |
| `resources/js/views/NotFoundView.vue:8` | `→` | символ | HTML-сущность стрелки в `span` с `aria-hidden` |
| `resources/js/views/Seeker/Profile.vue:68` | `·` | символ | Средняя точка между именем и адресом почты |
| `resources/js/views/Seeker/Profile.vue:84` | `{{ message }}` | текст сервера | Сообщение об успехе из `response.data.message` с запасным текстом на клиенте |
| `resources/js/views/Seeker/Profile.vue:113` | `·` | символ | Средняя точка между компанией и местоположением |
| `resources/views/app.blade.php:2` | `<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">` | метаданные | Атрибут `lang` получает значение `app()->getLocale()`. Атрибут `dir` отсутствовал |
| `routes/console.php:8` | `Display an inspiring quote` | для разработчиков | Описание команды Artisan для разработчиков |
| `vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php:16` | `&laquo; Previous` | фреймворк | HTML-сущность в JSON по путям `links[].label` и `meta.links[].label`. SPA не читало ссылки пагинатора, поэтому их предлагалось убрать из ответа |
| `vendor/laravel/framework/src/Illuminate/Translation/lang/en/pagination.php:17` | `Next &raquo;` | фреймворк | То же назначение |

### 5.3 Ложные срабатывания парсера

| Файл и строка | Исходный текст | Причина |
|---|---|---|
| `app/Support/BooleanSearch.php:98` | `LIKE ? ESCAPE '\\'` | Фрагмент SQL |
| `database/migrations/2026_02_16_103000_create_chat_tables.php:17` | `set null` | Действие SQL при `onDelete` |
| `resources/js/components/StatusBadge.vue:13` | `bg-yellow-100 text-yellow-800` | Список классов Tailwind |
| `resources/js/components/StatusBadge.vue:14` | `bg-blue-100 text-blue-800` | Список классов Tailwind |
| `resources/js/components/StatusBadge.vue:15` | `bg-red-100 text-red-800` | Список классов Tailwind |
| `resources/js/components/StatusBadge.vue:16` | `bg-green-100 text-green-800` | Список классов Tailwind |
| `resources/js/components/StatusBadge.vue:19` | `bg-gray-100 text-gray-800` | Список классов Tailwind |
| `resources/js/services/api.js:12` | `XMLHttpRequest` | Значение заголовка HTTP |

## 6. Повторное использование ключей

Ниже перечислены ключи с несколькими вхождениями. Аудит предлагал хранить один перевод общей строки на каждый из 11 языков.

| Ключ | Вхождения | Места использования |
|---|---|---|
| `validation.attributes.name` | 4 | app/Http/Controllers/Api/AuthController.php:21, app/Http/Controllers/Api/CompanyController.php:73, app/Http/Controllers/Api/ResumeAlertController.php:24, app/Http/Controllers/Api/SkillController.php:32 |
| `lookups.job_types.{slug}` | 4 | components/job/JobCard.vue:42, components/job/JobFilters.vue:89, views/Jobs/JobCreate.vue:117, views/Jobs/JobShow.vue:145 |
| `common.app.name` | 3 | App.vue:35, App.vue:79, resources/views/app.blade.php:7 |
| `nav.user.dashboard` | 3 | App.vue:67, App.vue:110, views/Seeker/Profile.vue:73 |
| `nav.user.post_job` | 3 | App.vue:68, App.vue:111, views/Seeker/Profile.vue:74 |
| `lookups.categories.{slug}` | 3 | components/job/JobFilters.vue:74, views/Jobs/JobCreate.vue:105, views/Jobs/JobShow.vue:146 |
| `common.states.loading` | 3 | views/ChatView.vue:99, views/Employer/CandidateSearch.vue:59, views/Employer/ResumeAlerts.vue:90 |
| `candidates.search.title` | 3 | views/Employer/CandidateSearch.vue:35, views/Employer/EmployerDashboard.vue:82, views/Seeker/Profile.vue:75 |
| `alerts.title` | 3 | views/Employer/EmployerDashboard.vue:83, views/Employer/ResumeAlerts.vue:59, views/Seeker/Profile.vue:76 |
| `companies.defaults.description` | 2 | app/Http/Controllers/Api/AuthController.php:39, app/Http/Controllers/Api/JobController.php:51 |
| `chat.errors.not_participant` | 2 | app/Http/Controllers/Api/ChatController.php:75, app/Http/Controllers/Api/ChatController.php:91 |
| `validation.attributes.description` | 2 | app/Http/Controllers/Api/CompanyController.php:74, app/Http/Requests/StoreJobRequest.php:30 |
| `validation.attributes.skills` | 2 | app/Http/Controllers/Api/ProfileController.php:18, app/Http/Requests/StoreJobRequest.php:35 |
| `nav.main.home` | 2 | App.vue:20, components/layout/Footer.vue:6 |
| `nav.main.find_jobs` | 2 | App.vue:21, components/layout/Footer.vue:9 |
| `nav.auth.login` | 2 | App.vue:56, App.vue:101 |
| `nav.auth.register` | 2 | App.vue:57, App.vue:102 |
| `nav.user.profile` | 2 | App.vue:65, App.vue:108 |
| `nav.user.messages` | 2 | App.vue:66, App.vue:109 |
| `nav.user.logout` | 2 | App.vue:69, App.vue:112 |
| `jobs.salary.not_specified` | 2 | components/job/JobCard.vue:45, views/Jobs/JobShow.vue:147 |
| `jobs.fields.category` | 2 | components/job/JobFilters.vue:66, views/Jobs/JobCreate.vue:101 |
| `jobs.fields.job_type` | 2 | components/job/JobFilters.vue:81, views/Jobs/JobCreate.vue:113 |
| `auth.fields.email` | 2 | views/Auth/LoginView.vue:54, views/Auth/RegisterView.vue:64 |
| `auth.fields.password` | 2 | views/Auth/LoginView.vue:62, views/Auth/RegisterView.vue:71 |
| `chat.composer.aria_label` | 2 | views/ChatView.vue:173, views/Employer/EmployerDashboard.vue:160 |
| `candidates.fields.matched_skills` | 2 | views/Employer/CandidateMatch.vue:53, views/Employer/CandidateSearch.vue:71 |
| `applications.list.loading` | 2 | views/Employer/EmployerDashboard.vue:87, views/Seeker/Profile.vue:99 |
| `common.actions.cancel` | 2 | views/Employer/EmployerDashboard.vue:169, views/Jobs/JobCreate.vue:158 |

### 6.1 Совпадающие английские строки с разными ключами

При объединении ключей следовало учитывать различия в контексте.

| Английская строка | Ключи |
|---|---|
| `You have already applied for this job.` | `applications.errors.already_applied`, `applications.apply.errors.already_applied` |
| `Application submitted successfully!` | `applications.messages.submitted`, `applications.apply.success` |
| `About Us` | `nav.main.about`, `about.title` |
| `Contact Us` | `nav.main.contact`, `contact.title` |
| `Register` | `nav.auth.register`, `auth.register.submit` |
| `Messages` | `nav.user.messages`, `chat.list.title` |
| `Skills` | `skills.picker.label`, `jobs.show.skills_heading` |
| `Message` | `chat.composer.aria_label`, `contact.fields.message` |
| `Send Message` | `contact.submit`, `chat.start.submit` |
| `Browse jobs` | `errors.not_found.browse_jobs`, `profile.applications.browse_jobs` |


## 7. Предложения аудита по миграции

1. **Машинные коды ошибок.** Интерфейс выводил полученный от сервера английский текст (см. `stores/auth.js:40-45`, `JobShow.vue:91,203` и строки `{{ error }}` с ключами `errors.codes.*` или `validation.*` в разделе 4.1). На этапе 1 предлагалось сохранить локализуемое поле `message`, добавить поле `code` и выбирать строку в SPA по этому коду. Тесты `assertExactJson` проверяли английский текст для 409, 403 и 401 дословно. Поэтому на том этапе значения в `lang/en` следовало сохранить побайтно. См. [контракт исторических тестов](test-contract.md).
2. **Клиентские и серверные дубли.** `applications.errors.already_applied` (`ApplicationController.php:65`) и `applications.apply.errors.already_applied` (`JobShow.vue:91`) содержали одну фразу. То же относилось к сообщению об успешном отклике, см. раздел 6.1. Предлагалось использовать по одному коду на событие (`application.already_applied`, `application.submitted`) и разделять ключи лишь при разном тексте.
3. **Формы числа.** Три места — `CandidateMatch.vue:53`, `CandidateSearch.vue:71` с подписью `Matched Skills` без единственного числа и `EmployerDashboard.vue:101` с добавляемой вручную буквой `s`. Для английского нужны две формы, для русского, украинского, польского, литовского и латышского учитываются категории CLDR `few` и `many`. В литовском для дробей используется также `other`. Предлагались формы через вертикальную черту в vue-i18n с правилом каждого языка и `trans_choice` на сервере. `Page {current} of {last}` (`JobIndex.vue:70`) — подстановка чисел. В исходном плане для немецкого, французского, испанского, итальянского и эстонского указаны две формы, причём во французском 0 и 1 относятся к единственному числу.
4. **Форматы даты и времени.** `toLocaleTimeString([])` (`ChatView.vue:26`) и `toLocaleDateString(undefined)` (`Profile.vue:57`) использовали настройки браузера. `JobResource.php:29` строил строку `2 hours ago` на сервере. Аудит предлагал форматировать `posted_at` и даты сообщений через `Intl.DateTimeFormat` и `Intl.RelativeTimeFormat` на активном языке, а поле `created_at` с `diffForHumans` убрать из ресурса после миграции потребителей. Связанные тесты указаны в [историческом контракте](test-contract.md).
5. **Зарплата.** `salary_range` принимало произвольный текст (`StoreJobRequest.php:32`). Подсказка `e.g. $100k - $120k` находилась в `JobCreate.vue:137`. Подсказка переводима, введённое значение — данные. Структурированная зарплата на дату аудита значилась будущей работой в [исходном плане](plan.md).
6. **Справочники.** Таблицы содержали уникальный `slug` (`database/migrations/2026_01_28_095237_create_job_board_tables.php:27` и `:34`). Сидер создавал пять типов занятости и восемь категорий (`DatabaseSeeder.php:22,29`). Предлагалось сохранить `name` как английское значение по умолчанию, переводить по `lookups.categories.{slug}` и `lookups.job_types.{slug}` в интерфейсе и ресурсе, а для новых идентификаторов без перевода показывать `name`. Названия навыков, компаний, вакансий и их описания считались пользовательскими данными.
7. **Сохраняемые значения по умолчанию.** При регистрации работодателя в базу записывались `"{owner}'s Company"` и `Default company profile.` (`AuthController.php:37-39`, `JobController.php:51`). Аудит предлагал хранить нейтральное название и пустое описание либо `NULL`, а локализованную подсказку формировать при показе. Обновление прежних записей зависело от решения владельца.
8. **Подписи перечислений.** `StatusBadge.vue:24` показывал исходные значения `pending` и `hired`, а `JobShow.vue:198` выводил `Status: {status}`. Предлагалось явное соответствие ключам `enums.application_status.{pending,reviewed,rejected,hired}`, `enums.job_status.{active,closed}` и `enums.role.{seeker,employer}`, чтобы проверка находила пропущенные и неиспользуемые ключи без разбора динамических шаблонов.
9. **Валидация.** На дату аудита `ls lang` завершалась ошибкой и Laravel использовал английские файлы фреймворка. На 11 языках предлагалось опубликовать `lang/<locale>/{validation,auth,passwords,pagination}.php` и подписи полей из раздела 4.2 (30 вхождений и 25 различных имён). Значения из `pagination.php` с HTML-сущностями, например `&laquo; Previous`, попадали в JSON по пути `links[].label`. Аудит предлагал исключить неиспользуемый блок `links` из ресурсов.
10. **Письма.** `JobAppliedMail.php:29` и `resources/views/emails/job-applied.blade.php` были на английском. Язык работодателя-получателя мог отличаться от языка соискателя, подавшего отклик. Предлагалось использовать `->locale($employer->locale)` и `HasLocalePreference` при постановке письма в очередь. Имя кандидата, должность и сопроводительное письмо подставлялись в Markdown на строках 4, 6, 10, 11, 15, поэтому подстановки требовали экранирования. См. раздел 11 [общей инвентаризации](inventory.md).
11. **Журналы.** Предлагалось сохранить английские сообщения из раздела 5.1 и передавать контекст отдельно. Формат `Log::error('...'.$e->getMessage())` из `ApplicationController.php:85` проверял тест из [исторического контракта](test-contract.md).
12. **Заголовок страницы.** `app.blade.php:7` подставлял только `config('app.name')`, что проверял `tests/Feature/WebRoutesTest.php:22`. Маршруты и представления не задавали отдельный `document.title`. Предлагалось добавить ключи и `meta.title` для каждого маршрута, уведомлять экранный диктор о переходах и сохранить результат Blade для `<title>` в этом тесте.
13. **Атрибуты `lang` и `dir`.** `app.blade.php:2` задавал `lang` по языку приложения. В перечне 11 языков владельца не было RTL-языков. Для инфраструктурной проверки `dir` и логических свойств CSS предлагалась тестовая псевдолокаль.
14. **Строки, которых ещё не было в исходном коде.** В подсчёт не входили заголовки маршрутов, сводки ошибок форм, ссылка перехода к содержимому, всплывающие уведомления, пустые состояния и ошибки новых представлений, правовые страницы и сведения о cookie, дополнительные страницы ошибок 404 и 500, а также самоназвания языков в переключателе.

## 8. Воспроизведение аудита

Парсеры и карта ключей, использованные при аудите, находились за пределами репозитория. Чтобы повторить проверку, разберите `resources/js/**/*.{vue,js}` через `@vue/compiler-sfc` и `@babel/parser`, а файлы PHP через `token_get_all`. Отберите строки, содержащие букву и пробел либо начинающиеся с заглавной буквы. Итоги раздела 1 рассчитаны генератором по строкам таблицы.
