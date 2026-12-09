# Архивная инвентаризация проблем интерфейса и пользовательских сценариев (P0-D)

Аудит Vue SPA проведён без изменений в приложении. Зафиксированное состояние — ветка `main`, коммит `c5c3f6b` от 2026-12-09.
Сопутствующие материалы — [матрица запланированных работ](feature-gap-matrix.md) и [карта маршрутов и API](frontend-routes-map.md).
Исходные подписи собраны в [инвентаризации строк](strings-inventory.md). Этот документ относится к состоянию до модернизации. За текущими правилами обращайтесь к [руководству по интерфейсу](../frontend.md) и [дизайн-системе](../design-system/README.md).

## Как читать инвентаризацию

- Идентификаторы `FE-001` и далее постоянны. Нумерация строк начинается с единицы и соответствует проверенным файлам на дату аудита.
- Критичность. **B** — препятствие для модернизации или дефект безопасности и приватности, **H** — существенное влияние на пользователя или причина переработки, **M** — средний, **L** — низкий или визуальный приоритет.
- В столбце «Исправление и уровень» указаны разделы запроса S9–S42, уровни T1–T3 и направления F1–F8 из [матрицы работ](feature-gap-matrix.md). Номера этапов `plan.md` в этом столбце не используются.
- Метка **(статический анализ)** означает вывод по коду и классам CSS. Наблюдения об адаптивности, переполнении и вёрстке получены без запуска браузера.
- Контраст рассчитан по палитре OKLCH Tailwind 4.3.5 из `node_modules/tailwindcss/theme.css` и цветам `--color-primary-*` из `resources/css/tailwind.css:19-29` по формуле относительной яркости WCAG 2.x.
- Результат компиляции Tailwind проверяли средствами самого проекта, `__unstable__loadDesignSystem` и `candidatesToCss`. Тот же API использовался в `tests/js/source-hygiene.test.js:56`.

## 0. Состояние на дату проверки

| Показатель | Значение | Источник |
|---|---|---|
| Исходники SPA | 15 представлений, 5 компонентов (`JobCard`, `JobFilters`, `Footer`, `SkillPicker`, `StatusBadge`), 2 хранилища Pinia (`auth`, `job`), 1 клиент axios и 1 маршрутизатор (`router/index.js` и `router/redirect.js`). Функций композиции, шаблонов страниц и TypeScript не было | `resources/js/**`, 28 файлов, в том числе один PNG |
| Недостижимые файлы | Скрипт проверки графа импортов подтвердил, что все файлы в `resources/js` достижимы из `app.js` или маршрутизатора |  |
| Зависимости | Использовались все 20 записей `package.json`: 6 основных, 13 для разработки и 1 необязательная. `concurrently` и `@laravel/multiplex` нужны для `php artisan dev` (`vendor/laravel/framework/src/Illuminate/Foundation/Console/DevCommand.php:65,137`), `jsdom` и `@vitest/coverage-v8` — для `vitest.config.js:15,24`, `sass-embedded` — для сборки `.scss` в Vite. У `lodash` использовался один `debounce`, у `@tailwindcss/typography` — один `prose`, у `@heroicons/vue` — три иконки | Скрипт и поиск через `grep` |
| Проверенные защитные механизмы | Отсутствовали `v-html`, встроенные `style=`, `localStorage`, `sessionStorage` и bearer-токены в SPA. `safeRedirect()` проверял перенаправления (`router/redirect.js:3-8`). Аутентификация использовала cookie, вызовы axios шли через `services/api.js` | Поиск через `grep` |
| Сборка `public/build` от 11:04 | `app-893kPXAu.js` — 181 050 Б (66 340 Б gzip), `tailwind-D5LwdM2O.css` — 76 874 Б (13 087 Б gzip), `app-D3EoEp39.css` — 90 Б, весь результат SCSS. `hero_background-CjBKTPul.png` — 489 047 Б, 14 чанков маршрутов по 0,5–10 КБ | `public/build/assets` |
| Тесты JavaScript | В `tests/js` было 16 файлов тестов и два вспомогательных файла (`helpers.js`, `setup.js`), около 166 строк с `it(` или `test(` и около 2 558 строк всего. В шаблонах было 39 атрибутов `data-test`. `tests/js/source-hygiene.test.js` запрещал axios вне `api.js`, `localStorage` и `alert()`. Перестройка компонентов затрагивала большинство тестов представлений | `tests/js/**` |
2=Стандартные `index.php` и `.htaccess` Laravel. `favicon.ico` имел 0 байт, значком служил `vite.svg`. В `robots.txt` были только `User-agent: *` и `Disallow:`. `storage` ссылался на `storage/app/public`, `hot` указывал на сервер Vite (`http://[::1]:5174`), `build/` содержал сборку от 11:04 и игнорировался Git
| Отсутствовавшие инструменты | В `package.json` и корне репозитория не было настроек или пакетов ESLint, Prettier, `jsconfig.json`/`tsconfig.json`, Playwright, axe, Storybook, TanStack, reka-ui, vee-validate, zod, Tiptap, vue-sonner и библиотеки локализации | `package.json`, `ls -a` |
| Данные в `database/database.sqlite` | 32 пользователя (21 `employer`, 11 `seeker`), 21 компания без логотипов, 89 вакансий со статусом `active`, местоположением вида `East Angelitachester, WV`, зарплатой вида `$59k - $191k` и текстовыми описаниями длиной 289–613 символов. 3 отклика со статусом `pending`, 15 навыков, 8 категорий, 5 типов занятости, включая `Remote`, 1 диалог, 2 сообщения, 0 уведомлений о резюме, 36 строк `skill_user` и 219 строк `job_skill` | Проверка на месте командой `sqlite3 -readonly` |

## 1. Каркас приложения, шаблоны и навигация

| Идентификатор | Критичность | Место | Проблема | Исправление и уровень |
|---|---|---|---|---|
| FE-001 | H | `App.vue:27-123`, `router/index.js:8-93` | Один шаблон для всех аудиторий. Отдельных шаблонов общедоступного сайта, входа, соискателя, работодателя, администратора и страниц ошибок не было. Маршруты были плоским списком с флагами `meta`, а окружение страницы создавалось в каждом представлении | S9, T1 — отдельные шаблоны и дерево маршрутов. См. `frontend-routes-map.md` |
| FE-002 | H | `App.vue:19-24`, `55-70`, `100-112` | Навигация задана в трёх местах: массив из четырёх пунктов (19–24), ссылки для аккаунта на компьютере (55–70) и телефоне (100–112). Условие `v-if="authStore.user?.role === 'employer'"` повторялось (67–68 и 110–111) | S9, T1 — общая настройка пунктов по ролям для верхней панели, мобильного меню, меню аккаунта и подвала |
| FE-003 | H | `App.vue:39-41`, `73-76`, `81` | Мобильное меню было `div` с `v-show` и `role="dialog" aria-modal="true"`, без удержания и восстановления фокуса, обработки Esc и блокировки прокрутки. У кнопки отсутствовали `aria-expanded` и `aria-controls`. Подложка (75) — прозрачный пустой `div` с `fixed inset-0 z-10`, без обработки нажатия. `aria-modal` неверно описывал поведение экранному диктору | S9/S33, T1 — боковое меню через Dialog из reka-ui с управлением фокусом |
| FE-004 | M | `App.vue:32`, `44-70` (статический анализ) | `whitespace-nowrap` задан для всего `<nav>`. Между `lg` (1024 px) и `xl` (1280 px) у работодателя четыре ссылки навигации, иконка пользователя и пять ссылок `Profile`, `Messages`, `Dashboard`, `Post a Job`, `Log out`. Имя появлялось с `xl` (63). Переполнение на 1024–1280 px предполагалось по коду | S9/S32, T1 — меню пользователя reka-ui и конфигурация навигации по ролям |
| FE-005 | M | `HomeView.vue:23`, `App.vue:119` | `HomeView` добавлял собственный `<main>` внутрь `<main class="grow">` шаблона, из-за чего дублировалась основная область и нарушалась структура HTML | S9/S33, T1 — один `<main id="main">` внутри шаблона |
| FE-006 | M | Всё приложение. Поиск не нашёл `skip`, `aria-live` и `document.title` | Не было ссылки перехода к содержимому, объявления нового маршрута и управления фокусом при переходе. Заголовок вкладки постоянный (`resources/views/app.blade.php:7`), `scrollBehavior` только восстанавливал прокрутку (`router/index.js:114-116`) | S33/S37, T1 — заголовок маршрута в метаданных, объявление перехода и ссылка перехода к содержимому |
| FE-007 | M | `router/index.js:96-112`, `App.vue:55-59` (статический анализ) | Защита маршрута ждала `GET /api/user` до завершения первого перехода (100). Шапка сразу отрисовывалась с `isAuthenticated=false`, поэтому авторизованный пользователь мог видеть `Log in / Register`. Не было состояния загрузки и ожидания готовности аутентификации | S9/S30, T1 — учитывать `authStore.loaded` или показывать заглушку шапки |
| FE-008 | M | `router/index.js:105-107`, `router/redirect.js:3`, `Auth/LoginView.vue:25`, `Auth/RegisterView.vue:28` | Неподходящую роль без пояснения перенаправляли на `/jobs`, страницы 403 не было. После входа и регистрации `/jobs` служил адресом по умолчанию в `safeRedirect` даже для работодателя, чей кабинет находился по адресу `/employer/dashboard` | S38/S9, T1 — страница 403 и стартовая страница по роли |
| FE-009 | H | `routes/web.php:8`, `router/index.js:88-92`, `Jobs/JobShow.vue:117-121` | Laravel отдавал каркас SPA с HTTP 200 по любому пути, кроме `api`, `sanctum`, `storage` и `up`. Неизвестные адреса и идентификаторы вакансий показывали страницу отсутствующей записи с кодом 200, который не отличали поисковые роботы и проверка ссылок. Маршруты Blade для SEO, правовых страниц и ошибок следовало зарегистрировать перед общим маршрутом | S37/S38, T2 — маршруты Blade перед общим маршрутом и корректный HTTP 404 |
| FE-010 | M | `services/api.js:8-16` | Клиент axios не задавал перехватчики и `timeout`. После 401 или 419 при истечении сеанса пользователь считался вошедшим. Ответы 429 и 5xx и отсутствие сети обрабатывались разными экранами. Зависший запрос оставлял индикатор загрузки | S30/S15, T1 — перехватчик для 401 с `?redirect`, обновление CSRF для 419, обработка `retry-after` для 429, сообщение о сети и ограничение времени запроса |
| FE-011 | L | `components/layout/Footer.vue:3-4`, `18-27` | В подвале четыре ссылки без правовых страниц. GitHub ведёт на `href="#"` (20), год задан вручную (27), вёрстка зависит от `columns-2 sm:flex sm:space-x-12` (4), иконка — встроенный SVG (22–24) | S9/S38, T1 — ссылки о проекте, поддержке, приватности, условиях, cookie, доступности и выборе языка |
| FE-012 | M | `resources/views/app.blade.php:4-9` | В единственном HTML-документе значок — `/vite.svg` (5), а `public/favicon.ico` пуст. Отсутствовали метаописание, Open Graph, canonical, theme-color, ссылка на манифест, `<noscript>` и предварительная загрузка шрифтов. Через `@vite` подключались два файла CSS (8) | S36/S37, T2 — общий блок метаданных, манифест и комплект значков |

## 2. Заглушки и незавершённые сценарии

| Идентификатор | Критичность | Место | Проблема | Исправление и уровень |
|---|---|---|---|---|
| FE-020 | H | `views/AboutView.vue:9` | На странице стоял буквальный текст `This is a placeholder for the About Us page content.` | S38, T1 — информационные страницы |
| FE-021 | H | `views/ContactView.vue:12-16`, `22-26` | `submitForm` выводил данные в `console.log` и менял `submitted`. Сообщение `We'll get back to you` обещало ответ, хотя маршрута, таблицы и отправки письма не было | S38, T2 — серверная форма, `contact_messages`, ограничение частоты и письмо |
| FE-022 | H | `views/HomeView.vue:13-19`, `55-65` | Блок `Trusted by the world's most innovative teams` показывал пять вымышленных компаний с логотипами с `ui-avatars.com`. При каждом открытии главной страницы сторонний сервис получал IP посетителя | S10, T1 — показывать реальные компании. На дату аудита 21 компания, ни у одной нет логотипа |
| FE-023 | M | `views/HomeView.vue:5`, `25-37` | Главный блок с `py-32 sm:py-48 lg:py-56` и `pt-14` занимал много места. Декоративный фон — JPEG 1024×1024 под расширением `.png`, 489 047 Б. Он растягивался на всю ширину с `opacity-20` и `alt="Office background"` (26). Формы поиска не было | S10, T1 — поиск по `q`, местоположению, категории, типу и формату работы, оптимизированное изображение или CSS |
4=В подборке вакансий отсутствовали состояния загрузки, ошибки и пустого списка. `loading` и `error` игнорировались. При загрузке могли показываться старые `jobStore.jobs` из предыдущего визита на `/jobs` с фильтрами, поскольку используется то же хранилище, что в `JobIndex`. Текст обещал `hand-picked`, но выдавались восемь последних вакансий. `gap-y-20` (46) задавал 80 px между карточками
| FE-025 | M | `views/Auth/LoginView.vue:64`, `80` | `Forgot password?` указывала на `href="#"`. Ссылка регистрации имела текст `Start a 14 day free trial`, хотя пробного периода не было. Таблица `password_reset_tokens` существовала (`database/migrations/0001_01_01_000000_create_users_table.php:25-29`), но не было маршрута и контроллера восстановления | S15, T1 — `ForgotPassword`/`ResetPassword` |
| FE-026 | H | `views/Auth/RegisterView.vue:17`, `59`, `80`, `86-90` | `role` по умолчанию принимала `employer` с комментарием `for demo purposes`. Роль выбиралась через `<select>` в общей форме с одним полем `name`. Не было индикатора надёжности и переключателя видимости пароля. Сервер требовал 8 символов (`app/Http/Controllers/Api/AuthController.php:23`) при целевых 12. Согласие с условиями и политикой приватности не запрашивалось, для имени и подтверждения пароля отсутствовал `autocomplete` (есть только на строках 66, 73). Поле `users.email_verified_at` существовало (`User.php:48`), подтверждения не было | S15 — отдельные формы регистрации, индикатор надёжности и минимум 12 символов, восстановление в T1 и подтверждение почты в T2 |
4=`My Profile` объединял данные аккаунта, редактор навыков и отклики. Там же были четыре ссылки работодателя (69–77). Аватар, профессиональный заголовок, опыт, образование, резюме и настройки отсутствовали
4=Без интерфейса оставались `GET /companies`, `GET /companies/{slug}`, `POST /companies`, `PUT /companies/{id}`, `PUT /jobs/{id}`, `DELETE /jobs/{id}`, `POST /skills`. Название и логотип компании не были ссылками (`components/job/JobCard.vue:27-34`, `Jobs/JobShow.vue:135-140`). Нельзя было открыть и изменить профиль компании, отредактировать, закрыть или удалить вакансию, создать навык из поля выбора
| FE-029 | H | `components/StatusBadge.vue:12-17`. Поиск по `app/`, `routes/`, фабрикам и сидерам | Интерфейс показывал `reviewed`, `rejected` и `hired`, но ни маршрут, ни фабрика, ни сидер не выставляли статус, отличный от `pending`. Работодатель не мог перевести отклик на другой этап | S25, T2 — API переходов и история статусов |
| FE-030 | M | `views/Employer/ResumeAlerts.vue:26-41`. Поиск `ResumeAlert` в `app/` | Уведомления о резюме можно было создавать, просматривать и удалять. Обработка условий отсутствовала, на `ResumeAlert` ссылались только модель и контроллер. Результаты не приходили ни в виде уведомления, ни по почте | S28/S24, T2 — задача обработки и уведомление либо удаление функции |
| FE-031 | M | `views/Employer/CandidateSearch.vue:65-88`, `views/Employer/CandidateMatch.vue:47-70` | В строках кандидатов не было ссылки на профиль и действий для сообщения, приглашения и сохранения. Начать чат можно только из отклика (`EmployerDashboard.vue:127`). Разметку продублировали в двух представлениях. Электронная почта отображалась на строках 78 и 60, так как `CandidateController::index` возвращал целые модели `User` (`app/Http/Controllers/Api/CandidateController.php:25,43`) без учёта приватности | S24 — `CandidateCard` в T1. Ресурс с учётом приватности, сохранение и приглашение в T2 |
| FE-032 | M | `views/Employer/CandidateSearch.vue:21`, `app/Http/Controllers/Api/CandidateController.php:43`, `views/Employer/CandidateMatch.vue:45` | API выдавал 15 записей на страницу, SPA читало только `response.data.data` первой страницы. Переключателя страниц не было. `CandidateMatch` показывал `Showing the top 15 of N`, остальные результаты нельзя было открыть | S24/S34, T1 — серверная пагинация |
| FE-033 | M | `views/Employer/EmployerDashboard.vue:96-145`, `app/Http/Controllers/Api/ApplicationController.php:29-35` | `Dashboard` показывал вложенный список всех вакансий и их откликов без пагинации (`->get()`). Не было счётчиков, фильтра и смены статуса, действий с вакансиями (создание, правка, копирование, пауза, закрытие, архивирование), собеседований и диаграмм | S23/S34 — таблица вакансий в T1, диаграммы в T3 |
| FE-034 | B | `app/Http/Controllers/Api/ApplicationController.php:75`, `views/Employer/EmployerDashboard.vue:130`, символическая ссылка `public/storage` | Резюме сохранялись на диске `public` через `store('resumes','public')` и открывались по `'/storage/' + application.resume_path`. Символическая ссылка позволяла скачать файлы по URL без аутентификации. В `storage/app/public/resumes/` находились три PDF | S19/S20, T1 — закрытый диск и авторизованное скачивание |
| FE-035 | M | `views/Jobs/JobCreate.vue:13-21`, `91-96`, `103`, `115`, `73` | Семь полей, включая свободный текст `salary_range`, `location` и обычный `textarea`. При отправке `company_name` меняло название компании работодателя (`app/Http/Controllers/Api/JobController.php:53-58`). Два списка с `sm:max-w-xs` были уже других полей в сетке. Заголовок `h2` без `h1` (73). Представление использовало свой `submitError` при наличии `jobStore.error`. Не было редактирования, копирования и черновиков | S14 — редактирование и закрытие с прежними полями в T1, расширенная форма, Tiptap и автосохранение в T2 |
4=Страница не охватывала большинство требований S13. Навигационная цепочка состояла из `Back to jobs` (110). Отсутствовали отправка и копирование ссылки, избранное, жалоба и похожие вакансии. На телефоне колонка отклика оказывалась под всем описанием (128–231), закреплённой кнопки не было. В `<time datetime>` (152) выводилось непереводимое серверное `2 days ago` (`app/Http/Resources/JobResource.php:29`)
| FE-037 | H | `views/Jobs/JobIndex.vue:8-23`, `27`, `38-45`, `61-79`; `components/job/JobFilters.vue:9`, `50-93` | Три фильтра — поиск, категория и тип — вместо примерно 27. Фильтры и страница хранились только локально, поэтому не восстанавливались по URL. Не было сортировки, количества результатов, сброса, отметок активных фильтров и мобильного меню. Пагинация ограничивалась `Previous`/`Next` без номеров, `nav` и `aria-current`. Индикатор загрузки вытеснял список и сдвигал вёрстку. Ошибка без повтора и `role="alert"` (43). После `h1` карточка сразу использовала `h3` | S11 — фильтры в URL и TanStack Query, основа в T1, 27 фильтров в T2 |
| FE-038 | M | `views/Jobs/JobIndex.vue:27`, `views/Jobs/JobShow.vue:108`, `App.vue:28` | `min-h-screen` находился в `<main>` внутри колонки уже с шапкой и подвалом. Страница статически получалась выше окна. На каркасе использовался `bg-slate-50`, на этих страницах — `bg-gray-50` | Дизайн-система/F1, T1 — правила контейнера |
| FE-039 | M | `stores/job.js:20-41`, `21`, `44`, `62` | `fetchJobs` не отменял запросы и не отбрасывал старые ответы. При быстром вводе могли появиться результаты прежнего запроса. Пара `loading`/`error` обслуживала список, детали и создание. `jobs` использовался одновременно `HomeView` и `JobIndex` | F4, T1 — TanStack Query с независимыми состояниями и отменой запросов |
| FE-040 | H | `views/ChatView.vue:91`, `94`, `105-108`, `175-178`, `35-50`, `158`, `161`, `26` (статический анализ) | Список имел фиксированную ширину `w-1/3`, около 106 px при 320 px, и высоту `h-[calc(100vh-120px)]`. Отдельного мобильного экрана не было. Строки `<li @click>` недоступны с клавиатуры. Таймеров и Echo не было, новые сообщения появлялись после обновления или отправки. Кнопка отправки не блокировалась. `selectConversation` записывал `messages.value` без проверки активного диалога. Пузырь `max-w-xs` (320 px) не учитывал ширину колонки. Время `text-[10px]` выводилось без группировки по датам. При наличии `messages.read_at` (`database/migrations/2026_02_16_103000_create_chat_tables.php:26`) непрочитанные не подсчитывались. Для новых сообщений не было `role="log"` и `aria-live` | S27 — адаптивность, доступность и опрос в T1, непрочитанные и вложения в T2 |
| FE-041 | M | `views/Employer/EmployerDashboard.vue:77-175`, `150-152`, `27-28` | Единственное модальное окно написано вручную. Esc обрабатывался контейнером, начальный фокус назначался через `nextTick`. Удержания и возврата фокуса, блокировки прокрутки не было. В шаблоне два корневых узла, страница и окно | F2, T1 — Dialog из reka-ui |
| FE-042 | M | `components/SkillPicker.vue:90-102`, `109` | В `role="listbox"` кнопки `<button>` вложены в `<li>` вместо `option`. Не было роли `combobox`, `aria-expanded`, `aria-activedescendant` и навигации стрелками. Результаты и `No skills match` не объявлялись. Наведение использовало индиго вместо основной палитры. Кнопка удаления `x` без отступов заметно меньше 24×24 CSS px, WCAG 2.5.8. Загрузка поиска не обозначалась | F2, T1 — Combobox и TagsInput из reka-ui |
4=При сбое `/categories` или `/job-types` использовался только `console.error`. Пользователь видел пустые списки без сообщения
| FE-044 | L | `views/Employer/ResumeAlerts.vue:44` | Один блокирующий вызов `window.confirm('Delete this alert?')`. После создания или удаления не показывалось сообщение об успехе | F2/S30, T1 — AlertDialog и всплывающее уведомление |
| FE-045 | M | `views/Seeker/Profile.vue:33`, `48` | `Profile` повторно вызывал `authStore.fetchUser()` после защиты маршрута (`router/index.js:100`) и записывал `authStore.user = {...}` из компонента. Навыки одновременно хранились в `selectedSkills` и `authStore.user.skills` | F4, T1 — один источник данных |
| FE-046 | M | `views/Jobs/JobShow.vue:46-54`, `views/Seeker/Profile.vue:18-29` | `GET /seeker/applications` загружал весь список в `JobShow` для поиска одного отклика и снова в `Profile`. Общего кэша не было, сбой в `JobShow` попадал только в `console.error` (52) | F4, T1 — поле `applied` в серверном ресурсе вакансии |
4=Работодатели видели `Employer accounts cannot apply to jobs.` без объяснения дальнейших действий. На странице входа была ссылка `Start a 14 day free trial`. Строки учтены в `strings-inventory.md`

## 3. Дублирование компонентов и параметры оформления

Скрипт извлёк из шаблонов тег, атрибут `class` и номер строки. Полученные варианты сгруппированы вручную.

### 3.1 Текстовые поля, списки и области ввода
Четыре семейства оформления, отдельное поле загрузки, 12 списков классов и 28 элементов управления.
| Семейство | Классы | Место |
|---|---|---|
1=A — рамка Tailwind UI
| A | Те же классы с `px-3` | `components/SkillPicker.vue:90`, `Jobs/JobCreate.vue:84`, `93`, `128`, `137`, `146` (многострочное поле) |
1=A — список без цвета подсказки, с `sm:max-w-xs`
1=A — список с `pr-10`, без тени и с внешней рамкой фокуса
1=B — граница из плагина форм, фокус основного цвета
2=Те же классы и `border p-2`
2=Те же классы без утилит отступа и границы
1=C — фокус цвета индиго
1=D — цвет фокуса из плагина форм
| E — загрузка файла | Утилиты `file:` | `Jobs/JobShow.vue:211` |

Для одного типа поля использовались три сочетания отступов и высот. Рамки на основе `box-shadow` исчезали в режиме принудительных цветов Windows High Contrast. Семейство A переопределяло рамку `@tailwindcss/forms` классом `border-0` (`resources/css/tailwind.css:8`). Правило совместимости v3 `*{border-color: gray-200}` (`tailwind.css:38-45`) меняло цвет границы плагина. См. FE-060, FE-061, FE-070. Аудит предлагал единое семейство `Input`/`Select`/`Textarea`/`FormField` (S29, F2, T1).

### 3.2 Кнопки
Основные кнопки использовались 14 раз с 11 наборами классов, которые образовывали шесть визуальных групп. Отмечены четыре варианта вторичных и четыре варианта текстовых кнопок.
| Вариант | Отличия | Место |
|---|---|---|
1=P1 — основная, полужирная, контур `focus-visible`
| P2 — основная, полужирная, `px-3.5 py-2.5` | С `focus-visible` либо без оформления фокуса | `HomeView.vue:32` / `NotFoundView.vue:7` |
| P3 — основная, полужирная, без классов фокуса | `px-3 py-2` | `App.vue:57`, `68` (ссылки), `Jobs/JobShow.vue:223-224` |
1=P4 — основная, `font-medium`, `border-transparent`, `hover:bg-primary-700`, рамка фокуса
1=P5 — индиго, `font-medium`, `py-2 px-4`, `hover:bg-indigo-700`, рамка фокуса с отступом
| P6 — действие модального окна цвета индиго | `text-base` (16 px) на телефоне, `sm:text-sm`, `disabled:opacity-50` | `Employer/EmployerDashboard.vue:165` |
| Вторичная S1 — `ring-1 ring-inset ring-gray-300` |  | `Jobs/JobCreate.vue:158` (ссылка), `Jobs/JobShow.vue:125` |
| Вторичная S2 — `border border-gray-300 shadow-sm` | Действие `Cancel` в модальном окне | `Employer/EmployerDashboard.vue:168` |
| Вторичная S3 — `border rounded-md hover:bg-gray-50` без оформления фокуса и тени | Пагинация | `Jobs/JobIndex.vue:62`, `72` |
| Текстовые кнопки | Под ссылку индиго, под красную ссылку, зелёная с подчёркиванием, выход | `Employer/EmployerDashboard.vue:127`; `Employer/ResumeAlerts.vue:100`; `ContactView.vue:25`; `App.vue:69`, `112` |
1=Кнопки только с иконкой

Для недоступных кнопок использовался только `disabled:opacity-50`. При выполнении действия индикатор или изменение подписи был только в `JobShow` (225). Белый текст на `hover:bg-primary-500` не проходил по контрасту (FE-071). Предлагался один `Button` с вариантами, размерами, состоянием загрузки и слотами иконок (S29/F2, T1).

### 3.3 Карточки и панели, шесть вариантов

| Оформление | Место |
|---|---|
2=`components/job/JobCard.vue:19`, `Jobs/JobShow.vue:131`, `156`, `173`, `233` (`p-8` на строке 117)
| `bg-white p-6 shadow-sm rounded-lg border border-gray-100` | `Jobs/JobCreate.vue:77`; `ContactView.vue:28` (`p-8`) |
| `bg-white p-4 rounded-lg shadow-sm border border-gray-200` | `components/job/JobFilters.vue:50` |
1=`bg-white shadow overflow-hidden sm:rounded-lg`, без рамки, скругление с 640 px
1=Тот же вариант со `sm:rounded-md`
1=`shadow-xl` у модального окна, `shadow-lg ring-black/5` у всплывающей панели

### 3.4 Метки, теги и аватары, шесть вариантов

| Оформление | Место |
|---|---|
1=`px-2 text-xs leading-5 font-semibold rounded-full` и цвета статусов: жёлтый, синий, красный и зелёный уровней 100/800
1=Та же форма с вручную продублированным `bg-green-100 text-green-800`
1=`px-2.5 py-0.5 text-xs font-medium rounded-full` и цвета `slate`, `blue`, `green`, `purple`, `red` уровней 50/700–800
| Тег навыка `bg-indigo-100 text-indigo-800` с удалением | `components/SkillPicker.vue:106`, `Jobs/JobShow.vue:163` (без удаления) |
1=Тег навыка с `rounded` вместо `rounded-full` и `bg-gray-100 text-gray-800`
1=Круглые аватары. Изображение `h-12 w-12` или инициал на `primary-100`, `h-16 w-16`, инициал `indigo-500` с `h-10`/`h-8`

### 3.5 Обратная связь, ошибки, загрузка и пустые состояния

- Шесть вариантов оформления ошибок. `bg-red-50 text-red-500 p-3 rounded` (`Auth/LoginView.vue:43`, `47`, `Auth/RegisterView.vue:46`, `50`), `rounded-md bg-red-50 p-3 text-red-700` (`Jobs/JobCreate.vue:78`, `Jobs/JobShow.vue:207`), `bg-red-50 border border-red-200 rounded-md p-6` (`Jobs/JobShow.vue:123`), абзацы только с `text-red-600` (`ChatView.vue:100`, `153`, `171`, `Employer/*`, `Seeker/Profile.vue:85`, `100`), только `text-red-500` (`Jobs/JobIndex.vue:43`) и ошибки полей `mt-1`/`mt-2 text-sm text-red-600` (`Jobs/JobCreate.vue:85-154`, `Employer/ResumeAlerts.vue:71`, `78`).
- Три варианта загрузки. Повторяющийся индикатор CSS (`Jobs/JobIndex.vue:39`, `Jobs/JobShow.vue:113`, без `role="status"`), текст `Loading...` (`Employer/EmployerDashboard.vue:87`, `Employer/CandidateSearch.vue:59`, `Employer/CandidateMatch.vue:40`, `Employer/ResumeAlerts.vue:90`, `Seeker/Profile.vue:99`, `ChatView.vue:99`, `152`) и отсутствие индикации (`HomeView.vue`).
- Семь самостоятельных пустых состояний. `Jobs/JobIndex.vue:56`, `Employer/EmployerDashboard.vue:91`, `141`, `Employer/CandidateSearch.vue:90`, `Employer/CandidateMatch.vue:72`, `Employer/ResumeAlerts.vue:91`, `Seeker/Profile.vue:101`, `ChatView.vue:101`, `182`.
- Успешный результат отмечался только в `Seeker/Profile.vue:84` (постоянное `role="status"`), `ContactView.vue:22-26` (без отправки) и блоке отклика `Jobs/JobShow.vue:196`. Всплывающих уведомлений не было.

Предлагались `Alert`, `Spinner`/`Skeleton`, `EmptyState`, `ErrorState` и `Toaster` из vue-sonner (S30, F2, T1).

### 3.6 Контейнеры страниц и заголовки

- Семь схем ширины и отступов. `max-w-7xl mx-auto py-6 sm:px-6 lg:px-8` без базового `px` на шести страницах (`ChatView.vue:91`, `Employer/EmployerDashboard.vue:78`, `Employer/CandidateSearch.vue:34`, `Employer/CandidateMatch.vue:33`, `Employer/ResumeAlerts.vue:58`, `Seeker/Profile.vue:63`). При ширине меньше 640 px `h1` и обычный текст вплотную подходят к краю по результатам статического анализа. Другие схемы — `max-w-7xl px-4 sm:px-6 lg:px-8` (`Jobs/JobIndex.vue:28`), `max-w-5xl` (`Jobs/JobShow.vue:109`), `max-w-2xl py-12 px-4` (`Jobs/JobCreate.vue:70`), `max-w-xl` (`ContactView.vue:20`), `max-w-3xl` (`AboutView.vue:2`, `NotFoundView.vue:2`), `px-6 py-12 lg:px-8` (`Auth/LoginView.vue:35`).
- Заголовки страниц: `text-3xl font-bold` (работодатель, Profile, JobIndex, Contact, About, JobShow), `text-4xl sm:text-6xl tracking-tight` (`HomeView.vue:29`), `text-3xl sm:text-5xl` (`NotFoundView.vue:4`), `text-2xl font-bold leading-9 tracking-tight` на `h2` (`Auth/LoginView.vue:37`, `Auth/RegisterView.vue:40`), `text-2xl sm:text-3xl` на `h2` с `sm:truncate` (`Jobs/JobCreate.vue:73`). Заголовки разделов: `text-lg font-semibold` в JobShow, `text-lg font-medium` в Profile и ResumeAlerts, `text-3xl sm:text-4xl` на главной.
- `Auth/LoginView.vue:37`, `Auth/RegisterView.vue:40`, `Jobs/JobCreate.vue:73` не содержали `h1`. В `Jobs/JobIndex.vue:32` → `components/job/JobCard.vue:22` и `Employer/EmployerDashboard.vue:80` → `99` после `h1` следовал `h3`.

## 4. Разнородные токены оформления

| Параметр | Значения и число вхождений в `resources/js` |
|---|---|
| Основная палитра | `primary-*` с синим базовым `#2563eb` (`resources/css/tailwind.css:19-29`) — 58 строк в 12 файлах. `indigo-*` с базовым `#4f39f6` — 35 строк в 8 файлах (`ChatView.vue` — 7, `Seeker/Profile.vue` — 7, `Employer/EmployerDashboard.vue` — 11, `components/SkillPicker.vue` — 3, `Employer/CandidateSearch.vue` — 3, `Employer/CandidateMatch.vue` — 2, `Employer/ResumeAlerts.vue` — 1, `Jobs/JobShow.vue` — 1). Метки `JobCard` и `StatusBadge` дополнительно использовали `blue-*`. Кабинеты и чат визуально отличались от публичных страниц |
| Нейтральные цвета | Смешивались основной `gray` и `slate` (`App.vue:28`, `Jobs/JobShow.vue:131`, `components/job/JobCard.vue:19`, SCSS `resources/scss/_variables.scss:2-3`) |
| Размер текста | `text-sm` ×160, `text-xs` ×20, `text-lg` ×18, `text-base` ×14, `text-3xl` ×12, `text-2xl` ×7, `text-4xl` ×2, `text-xl`, `text-5xl`, `text-6xl` по одному разу, произвольный `text-[10px]` (`ChatView.vue:161`). Текст элементов управления почти везде 14 px |
| Скругления | `rounded-md` ×59 (поля и кнопки), `rounded-lg` ×29 (карточки), `rounded-full` ×21, `rounded` ×7 (блоки ошибок и теги навыков). Учтены варианты `sm:`, в том числе `sm:rounded-lg` и `sm:rounded-md` у контейнеров списков без скругления на телефоне |
| Тени | `shadow-sm` ×53, `shadow` ×13, `shadow-md` ×1 (наведение на JobCard), `shadow-lg` ×1 (панель SkillPicker), `shadow-xl` ×1 (модальное окно). Tailwind 4.3.5 компилирует `.shadow` и `.shadow-sm` в одинаковое `0 1px 3px 0 rgb(0 0 0/0.1), 0 1px 2px -1px rgb(0 0 0/0.1)`. Получилось 66 применений одной тени под двумя именами. Она тяжелее `shadow-sm` из v3, под который создавались шаблоны. Лёгкая тень v4 — `shadow-xs`, `0 1px 2px 0 rgb(0 0 0/0.05)` |
| Границы | На карточках `slate-100` ×6, `gray-100` ×2, `gray-200` ×9. Разделители `divide-gray-200` ×6. Глобальное значение по умолчанию принудительно `gray-200` (`tailwind.css:38-45`) |
| Отступы | Шаг Tailwind 4 px, включая половины (`py-1.5`, `px-2.5`, `py-2.5`, `px-3.5`, `py-0.5`) и отрицательные `-m-1.5`/`-m-2.5`. Отступы разделов — `py-24 sm:py-32` на главной, `py-12` у форм и страниц, `py-8` у Index/Show, `py-6` у Employer. Промежутки — `gap-x-8 gap-y-20` (`HomeView.vue:46`), `gap-6`, `gap-4`, `space-y-6`. `@theme` задавал только `primary-*` и шрифт (`tailwind.css:18-31`) |
| Ширина | `max-w-7xl` ×12, `max-w-2xl` ×6, `max-w-sm` ×5, `max-w-xs` ×3 (включая пузырь сообщения `ChatView.vue:158`), `max-w-xl`, `max-w-lg`, `max-w-3xl`, `max-w-5xl`, `max-w-40`. Фиксированный `w-1/3` (`ChatView.vue:94`) и `h-[calc(100vh-120px)]` (`ChatView.vue:91`) |
| Точки перелома | `sm:` ×145, `lg:` ×40, `md:` ×5, `xl:` ×2, `2xl:` ×0. Вариантов под 1536–2560 px не было, контейнеры ограничивались 1280 px по статическому анализу |
| Порядок наложения | `z-10` (`App.vue:75-76`, `components/SkillPicker.vue:94`), `z-50` (`Employer/EmployerDashboard.vue:150`), `-z-10` (`HomeView.vue:26`). Общей шкалы не было |
| Шрифты | Задан `--font-sans: 'Inter', sans-serif` (`tailwind.css:30`), но поиск не нашёл `@font-face`, `<link>`, файла шрифта и пакета. Использовался резервный `sans-serif` |
| Движение | `animate-spin` ×2, `transition*` ×4. В стилях нет `motion-reduce:` и `@media`. Тёмной темы нет (`dark:` ×0) |
| Иконки | Три Heroicons (раздел 8), встроенный SVG GitHub и текстовые символы |

| Идентификатор | Критичность | Проблема | Исправление и уровень |
|---|---|---|---|
| FE-050 | H | Две фирменные палитры, `primary` и `indigo`, в одном приложении | F1, T1 — одна основная шкала и цвета семантических состояний успеха, предупреждения, ошибки и информации |
| FE-051 | M | Смешение `gray` и `slate`, три цвета границы одного типа карточки | F1, T1 — одна нейтральная шкала и токены `border` и `surface` |
| FE-052 | M | Нет типографической шкалы, произвольный `text-[10px]`, заголовки различаются по страницам | F1, T1 — локальный Inter WOFF2 и шкала 12/14/16/18/20/24/30/36/48 |
| FE-053 | M | Отступы заданы непосредственно классами Tailwind с половинными шагами, для страниц несколько схем | F1, T1 — базовый шаг 4 px, токены контейнера и раздела |
| FE-054 | M | Тени и скругления без общей системы, `shadow` совпадает с `shadow-sm` в v4 | F1, T1 — токены теней `xs`/`sm`/`md`/`lg`/`xl` и радиусов |
| FE-055 | M | Задан `--font-sans: Inter`, но шрифт не загружается (`tailwind.css:30`) | F1, T1 — локальная загрузка Inter WOFF2 с `font-display: swap` и предварительной загрузкой |
| FE-056 | L | Нет шкалы `z-index`, используются отдельные значения, например `max-w-40` (`App.vue:63`) | F1, T1 — токены |
| FE-057 | M | Нет `motion-reduce`, тёмной темы и стилей печати | F1/S33, T1 — `prefers-reduced-motion`, необязательная тёмная тема в T3 |

## 5. Пересечение Tailwind, SCSS и сборки

| Идентификатор | Критичность | Место | Проблема | Исправление и уровень |
|---|---|---|---|---|
| FE-060 | M | `Employer/EmployerDashboard.vue:165`, `168`; `Employer/ResumeAlerts.vue:81`; `Employer/CandidateSearch.vue:53`; `Seeker/Profile.vue:90`; `ChatView.vue:176`; `ContactView.vue:51`; `components/SkillPicker.vue:94` | `focus:outline-none` встречается в восьми местах. Tailwind 4.3.5 компилирует его только в `outline-style: none`. `outline-hidden` в v4 добавляет прозрачный контур при `forced-colors: active`. Заменяющая рамка `box-shadow` (`focus:ring-2`) исчезает в этом режиме, поэтому в Windows High Contrast не видно фокуса | F1/S33, T1 — общий `outline` с отступом вместо `outline-none` |
4=Поля семейства A рисуют единственную рамку с помощью `ring-1` (`box-shadow`). Она исчезает при принудительных цветах, как в FE-060. Контраст `gray-300` с белым — 1.47:1 (FE-077)
| FE-062 | M | `resources/css/tailwind.css:38-56` | Вид поля задавали три слоя: правила совместимости v3 (`*{border-color:gray-200}`, `button{cursor:pointer}`, подсказка `gray-400`), `@tailwindcss/forms` и утилиты на полях. Правило подсказки на строках 52–55 даёт контраст 2.60:1 (FE-070) | F1, T1 — убрать слой совместимости после обновления компонентов |
| FE-063 | L | `resources/css/tailwind.css:11-16` | `@source` сканировал `vendor/laravel/framework/.../Pagination/resources/views/*.blade.php` и `storage/framework/views/*.php` из стандартного шаблона Laravel, хотя его представления пагинации не применялись. Также сканировались `**/*.scss` и `**/*.js`. Это замедляет поиск и может добавить лишние классы в сборку | F1, T1 — сократить `@source` |
| FE-064 | L | `resources/scss/_variables.scss:4-5`, `resources/scss/_base.scss:3-6`, `vite.config.js:10`, `resources/views/app.blade.php:8`, `App.vue:28` | В SCSS две используемые переменные (`$body-bg`, `$body-color`), две неиспользуемые (`$primary`, `$primary-hover`) и правило `body{}`. Отдельная таблица на 90 байт задерживала отрисовку, хотя `App.vue:28` повторял фон через `bg-slate-50`. При компиляции SCSS не видит токены `@theme` и использует `var(--color-*)` | F1, T1 — перенести в `tailwind.css` с `@theme` и `@layer base`, оставить SCSS при обоснованной необходимости |
| FE-065 | L | `AboutView.vue:4` | `@tailwindcss/typography` использовался одним элементом (`prose prose-blue`). `prose-blue` компилировался в две переменные цвета ссылок. Плагин может пригодиться правовым страницам и выводу Tiptap (S14, S38) | Сохранить для T2 |
| FE-066 | L | `components/job/JobFilters.vue:4`, `37-43` | `lodash` импортировался для одного вызова `debounce` | F4, T1 — VueUse `useDebounceFn` или TanStack |
| FE-067 | L | `README.md:5`, `13` | В README была картинка с `via.placeholder.com` и утверждение `headless UI components`, хотя соответствующих пакетов не было | Документация, T1 |
| FE-068 | M | `resources/js/assets/hero_background.png` | JPEG 1024×1024 с расширением `.png` (`file` определяет JFIF), 489 047 Б. Загружался при импорте `HomeView.vue:5`. HomeView импортируется статически в `router/index.js:2,12`. Картинка показывалась с `opacity-20` | S10/S35, T1 — удалить или заменить на AVIF, WebP или CSS |
4=Значком сайта служил `vite.svg` с логотипом Vite, `favicon.ico` был пуст. `public/robots.txt` разрешал всё и не перечислял карту сайта

## 6. Доступность WCAG 2.2 AA и контраст

Поиск по `resources/js` не нашёл `aria-describedby`, `aria-invalid`, `aria-live`, `aria-expanded`, `aria-controls`, `aria-current` и `aria-busy`. Для 28 полей было 26 тегов `<label>`, а у оставшихся двух — `aria-label` (`ChatView.vue:173`, `Employer/EmployerDashboard.vue:160`). Сообщения об ошибках не были связаны с полями.

Контрастные пары, не прошедшие проверку по палитре v4. Для обычного текста требуется 4.5:1, для границ элементов и иконок — 3:1.

| Идентификатор | Критичность | Пара и контраст | Место | Исправление и уровень |
|---|---|---|---|---|
| FE-070 | H | gray-400 on white / gray-50 (2.60 / 2.49) | placeholders everywhere (`tailwind.css:52-55` plus `placeholder:text-gray-400` on `Auth/LoginView.vue:56`, `68`; `Auth/RegisterView.vue:59`, `66`, `73`, `80`; `Jobs/JobCreate.vue:84`, `93`, `128`, `137`, `146`; `components/SkillPicker.vue:91`); post date `components/job/JobCard.vue:54` (text-xs); chat last-message preview `ChatView.vue:122` and timestamp `ChatView.vue:161` (on white bubble); footer icon `components/layout/Footer.vue:20` (needs 3:1) | F1: neutral-500 or darker for placeholder/meta text, T1 |
| FE-071 | H | white on primary-500 (3.68), the hover state of every primary button (14px semibold is not "large text") | `App.vue:57`, `68`; `HomeView.vue:32`; `NotFoundView.vue:7`; `Auth/LoginView.vue:73`; `Auth/RegisterView.vue:95`; `Jobs/JobCreate.vue:159`; `Jobs/JobShow.vue:224` | F1: hover goes darker (primary-700 = 6.70) not lighter, T1 |
| FE-072 | H | red-500 on red-50 (3.50) | login/register error boxes `Auth/LoginView.vue:43`, `47`; `Auth/RegisterView.vue:46`, `50`; list error `Jobs/JobIndex.vue:43` (bare `text-red-500` on gray-50 is 3.66) | F1/S30: danger text = red-700 on red-50 (5.88), T1 |
| FE-073 | H | green-600 on white (3.22), on green-50 (3.07) | profile saved message `Seeker/Profile.vue:84` (16px); contact success `ContactView.vue:25` | F1: success text = green-700/800, T1 |
| FE-074 | M | indigo-400 on indigo-100 (2.53) | remove "x" in skill chip `components/SkillPicker.vue:109` | F2, T1 |
| FE-075 | M | indigo-200 on indigo-600 (4.32) at 10px | own-message timestamp `ChatView.vue:161` | S27, T1 |
| FE-076 | L | primary-600 on primary-100 (4.24) | initial avatar `components/job/JobCard.vue:32` (18px bold is below the 18.66px bold large-text threshold); `Jobs/JobShow.vue:138` is 24px so it passes as large text | F1, T1 |
| FE-077 | H | input boundary gray-300 (1.47:1) and card/default border gray-200 (1.24:1) against white; WCAG 1.4.11 needs 3:1 for the visual boundary of a control | all family A/B/C/D inputs (section 3.1) | F1/S29: control border at least neutral-500 (4.84 on white), T1 |
| FE-078 | M | Focus indicators: `focus:outline-none` + ring (FE-060); no consistent `focus-visible`; custom ring colours primary-500/indigo-500 on white are about 3.7:1 (passes 3:1) but vanish in forced colours | section 3.1/3.2 | F1/S33, T1 |

Other accessibility defects:

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-080 | H | `ChatView.vue:105-108` | Conversation rows are `<li @click>`: not focusable, no role, no keyboard activation. | S27: real list of buttons/links, T1 |
| FE-081 | M | `Auth/LoginView.vue:41-58`, `Auth/RegisterView.vue:44-54`, `Jobs/JobCreate.vue:85-154`, `Jobs/JobShow.vue:213`, `220`, `Employer/ResumeAlerts.vue:71`, `78` | Field errors are plain `<p>` with no `id`/`aria-describedby`/`aria-invalid`; the login/register summaries list only `errors[0]` per field with no links and focus is not moved to the summary on submit. | S29: `FormField` + error summary, T1 |
| FE-082 | M | `Jobs/JobIndex.vue:38-45`, `Jobs/JobShow.vue:112-115` | Loading spinners and the results change have no live region (`role="status"`/`aria-busy`); the search results count is not announced. | S30/S33, T1 |
| FE-083 | M | `components/job/JobCard.vue:23-25`, `55-57` | Two links to the same URL per card (title and "View Details"), the second with a non-descriptive name; card is not one click target. | S12: single stretched link, T1 |
| FE-084 | L | `HomeView.vue:26` | Decorative background image has a meaningful-sounding `alt`. | `alt=""`, T1 |
| FE-085 | M | `Jobs/JobIndex.vue:60-79` | Pagination: no `<nav aria-label>`, no `aria-current`, buttons have no labels beyond text, no page numbers. | S34: Pagination component, T1 |
| FE-086 | M | `views/Auth/*`, `Jobs/JobCreate.vue` | Forms have `required=""` attributes (6) but no visible required marker, no `inputmode`/`autocomplete` on most fields (`Auth/RegisterView.vue:59`, `80`), native validation bubbles unstyled. | S29, T1 |
| FE-087 | M | `Jobs/JobShow.vue:211` | File input has no drag-and-drop, no progress, no cancel, no client-side type/size check (limit is 2 MB on the server, `ApplicationController.php:69`). | S19/S20, T2 |
| FE-088 | L | `components/StatusBadge.vue:23` | Status is conveyed by colour plus the raw lower-case enum word (`pending`), not a localized label or icon. | F2/S31, T1 |

## 7. Mobile, overflow and truncation (all static analysis, not rendered)

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-090 | H | `ChatView.vue:91-94` | Two panes always side by side, list `w-1/3` (about 106px at 320px) and chat 2/3: unusable on phones. | S27: 3-pane desktop, stacked navigation on mobile, T1 |
| FE-091 | M | `ChatView.vue:91` | Height `calc(100vh-120px)` assumes a fixed 120px of chrome (header 80px-ish plus padding); on mobile browsers `100vh` ignores the dynamic toolbar. | `dvh` + layout-owned height, T1 |
| FE-092 | M | the six pages in section 3.6 | No base horizontal padding below 640px (`py-6 sm:px-6`), so headings and non-card text touch the viewport edge. | S32: layout container tokens, T1 |
| FE-093 | M | `Employer/EmployerDashboard.vue:122-124`, `Employer/CandidateSearch.vue:77-79`, `Employer/CandidateMatch.vue:59-61` | Email address in a `flex` paragraph with no `break-all`/`truncate`/`min-w-0`: a long address can overflow its row at 320px. | S32, T1 |
| FE-094 | M | `Employer/EmployerDashboard.vue:113`, `Employer/CandidateSearch.vue:68`, `Employer/CandidateMatch.vue:50`, `ChatView.vue:116-122` | `truncate` hides important identifying data (applicant and candidate name, partner name, job title, last message) with no `title`/tooltip or expand. | S32/S34: allow wrap or tooltip, T1 |
| FE-095 | L | `components/job/JobCard.vue:12-15`, `49` | Double truncation: JS cuts the description at 150 characters and adds "..." and CSS also clamps to 2 lines. The excerpt is derived from the full description by regex on every card. | S12: server-provided `summary`, T1 |
| FE-096 | L | `components/job/JobCard.vue:20-35` | Title/company block has no `min-w-0`; a single very long word can push the logo (`ml-4 shrink-0`) out. | S12, T1 |
| FE-097 | M | `Jobs/JobShow.vue:128-231` | On mobile the apply card sits after the full description; no sticky apply bar. | S13, T1 |
| FE-098 | M | `HomeView.vue:25-28`, `46` | Hero is roughly 224px padding top and bottom plus content at `lg` and 80px row gaps in the job grid; the grid class set `mx-auto max-w-2xl lg:mx-0 lg:max-w-none` is a template leftover. | S10, T1 |
| FE-099 | M | whole app | No design for 1536-2560px: containers stop at `max-w-7xl`, `2xl:` unused, hero image `object-cover` stretched; tables do not exist yet (lists), but S34 needs a mobile card mode. | S32, T1 |
| FE-100 | L | `components/layout/Footer.vue:3-4` | `overflow-hidden` + `-mb-6` + `columns-2` for spacing; fragile. | S9, T1 |

## 8. Icons: Heroicons usage and stand-ins to replace with Lucide

| Item | Where |
|---|---|
| Heroicons import (only 3 icons, `@heroicons/vue/24/outline`) | `App.vue:4`: `Bars3Icon` (`App.vue:41`), `XMarkIcon` (`App.vue:83`), `UserCircleIcon` (`App.vue:62`) |
| Inline SVG (GitHub mark) | `components/layout/Footer.vue:22-24` |
| Text glyphs acting as icons | `×` remove: `components/SkillPicker.vue:109`; `→` / `&rarr;`: `HomeView.vue:33`, `50`; `Jobs/JobShow.vue:178`, `179`; `NotFoundView.vue:8`; `components/job/JobCard.vue:56`; `←` `Jobs/JobShow.vue:110`; `&middot;` separators `Seeker/Profile.vue:68`, `113` |
| CSS-drawn spinner (not an icon component) | `Jobs/JobIndex.vue:39`, `Jobs/JobShow.vue:113` |

FE-101 (L): replace with a single `Icon` wrapper over `lucide-vue-next`, decorative by default (`aria-hidden`), `aria-label` when meaningful (F3, T1).

## 9. State, data and API handling

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-110 | H | `components/SkillPicker.vue:49`, `components/job/JobFilters.vue:22-23`, `ChatView.vue:41`, `54`, `75`, `Employer/CandidateSearch.vue:20`, `Employer/ResumeAlerts.vue:17`, `31`, `47`, `Employer/CandidateMatch.vue:18`, `Jobs/JobShow.vue:48`, `84`, `Employer/EmployerDashboard.vue:46`, `65`, `Seeker/Profile.vue:22`, `43`, `Jobs/JobCreate.vue:32-33` | 10 components/views call the API client directly (19 call sites); only 2 Pinia stores exist (auth, job) holding 9 call sites (auth 6 incl. the CSRF cookie, job 3). No query layer, no cache, no cancellation, no retry, no request dedup. | F4: TanStack Query + typed API modules, T1 |
| FE-111 | M | `components/job/JobFilters.vue:19-31`, `Jobs/JobCreate.vue:29-40` | Categories and job types are fetched on every mount in two places and unwrapped with `catRes.data.data \|\| catRes.data` (26-27, 35-36) because endpoints return bare arrays while `/jobs` returns a resource envelope. Response shapes differ per endpoint: `/jobs` resource `{data,meta}`, `/candidates` raw paginator, `/employer/applications` and `/seeker/applications` raw model arrays, `/user` raw model. | backend API Resources; F4, T1 |
| FE-112 | M | `stores/auth.js:12-15`, `stores/job.js:5-11` | UI error/loading state lives inside Pinia stores (`errors`, `generalError`, `loading`, `error`, `errorStatus`) and is shared across unrelated operations (`jobStore.loading` serves list, detail and create). | F4: server state in TanStack Query, Pinia only for session/UI, T1 |
| FE-113 | M | `views/Jobs/JobShow.vue:35-43`, `views/Employer/EmployerDashboard.vue:12-18`, `ChatView.vue:9-18` | Large blocks of per-component state with manual reset functions; ChatView mutates API objects (`ChatView.vue:79`). | composables, T1 |
| FE-114 | L | `stores/job.js:37`, `stores/auth.js:77`, `90`, `components/job/JobFilters.vue:29`, `ContactView.vue:14`, `Jobs/JobShow.vue:52` | 6 `console.*` calls are the only error reporting for several failures. | F4/S30: central error reporter + toast, T1 |
| FE-115 | L | `app/Http/Controllers/Api/AuthController.php:50`, `73` | Login/register also return a Sanctum bearer `token` that the SPA ignores (cookie auth only); an unused credential is minted per login. | backend cleanup, T1 |

### 9.1 Feedback per API call (loading / error / success)

| Call | Where | Loading | Error | Success |
|---|---|---|---|---|
| GET `/sanctum/csrf-cookie`, POST `/login`, `/register` | `stores/auth.js:52-53`, `64-65` | button disabled only (label unchanged) | summary box (422) or general text | silent redirect |
| POST `/logout` | `stores/auth.js:75` | none | `console.error` only | silent redirect to `/` |
| GET `/user` | `stores/auth.js:86` (guard) | none (blank page / guest header, FE-007) | swallowed (401 = guest), others `console.error` | none |
| GET `/jobs` | `stores/job.js:29` | spinner (JobIndex), none (Home) | red text, no retry (JobIndex), none (Home) | n/a |
| GET `/jobs/{slug}` | `stores/job.js:50` | spinner | 404 panel / error + retry | n/a |
| POST `/jobs` | `stores/job.js:66` | button disabled, label unchanged | field errors + top error | silent redirect |
| GET `/categories`, `/job-types` | `JobFilters.vue:22-23` / `JobCreate.vue:32-33` | none | `console.error` / top error | n/a |
| GET `/skills` | `SkillPicker.vue:49` | none | inline text | n/a |
| POST `/profile/skills` | `Seeker/Profile.vue:43` | button disabled | red text | green text (low contrast), never dismissed |
| GET `/seeker/applications` | `Profile.vue:22` / `JobShow.vue:48` | text | red text / `console.error` only | n/a |
| POST `/jobs/{id}/apply` | `Jobs/JobShow.vue:84` | label "Submitting...", no upload progress or cancel | field + top errors, 409 and 422 handled | green panel |
| GET `/employer/applications` | `EmployerDashboard.vue:65` | text | red text | n/a |
| POST `/conversations` | `EmployerDashboard.vue:46` | button disabled | inline in modal | redirect to chat |
| GET `/candidates` | `CandidateSearch.vue:20` | text | red text | n/a (page 1 only, FE-032) |
| GET `/jobs/{id}/matches` | `CandidateMatch.vue:18` | text | red text | n/a |
| GET/POST/DELETE `/alerts` | `ResumeAlerts.vue:17`, `31`, `47` | text / button disabled / none | red text | silent list refresh |
| GET `/conversations`, `/conversations/{id}` | `ChatView.vue:54`, `41` | text | red text | n/a |
| POST `/conversations/{id}/messages` | `ChatView.vue:75` | none, send button never disabled | red text, text restored | message appended |
| Contact form | `ContactView.vue:12-16` | none | none | fake success |

## 10. Cross-cutting: security, privacy and data defects that surface in the UI

| ID | Sev | Where | Problem | Fix / stage |
|---|---|---|---|---|
| FE-120 | B | see FE-034 | Public resume files. | S19, T1 |
| FE-121 | H | `app/Http/Controllers/Api/CandidateController.php:25`, `43` | Any employer can list every seeker account (11 in the dev DB) with name and email, no consent or visibility setting. | S16-18/S24: candidate visibility + `CandidateResource`, T2 |
| FE-122 | M | `app/Http/Controllers/Api/ApplicationController.php:19-36`, `41-50` | Employer and seeker application endpoints return raw Eloquent models (every column, including `resume_path`). | API Resources, T1 |
| FE-123 | M | `database/migrations/2026_01_28_095237_create_job_board_tables.php:52-60` | `applications` has no unique `(job_id, user_id)`; duplicate protection is a PHP `exists()` check (`ApplicationController.php:64`) that races under double submit. | backend, T1 |
| FE-124 | M | `app/Http/Controllers/Api/AuthController.php:23` | Password policy min 8; no `throttle` middleware on `/login` or `/register` (`routes/api.php:16-17`, `bootstrap/app.php:16-26`), no lockout, no verification. | S15, T1 |

## 11. Things to preserve (do not regress in the rebuild)

- Cookie-based Sanctum auth with a single axios client and `errorMessage()` (`services/api.js:22-27`); the `FormData` note at `services/api.js:6-7`.
- `safeRedirect()` open-redirect protection and its tests.
- Job descriptions are rendered as escaped text (`Jobs/JobShow.vue:158-159`); when Tiptap arrives output must be sanitized server-side and rendered through a sanitizer, never raw `v-html`.
- `companyWebsite` scheme check (`Jobs/JobShow.vue:18-23`); `rel="noopener noreferrer"` on external links.
- `role="alert"` on most error messages and a labelled control for 26 of 28 fields; the focus move into the modal (`EmployerDashboard.vue:27-28`).
- SkillPicker's latest-wins guard (`components/SkillPicker.vue:37`, `50`) and the literal-LIKE skill search (`app/Support/BooleanSearch.php:94-98`).
