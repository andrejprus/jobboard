# Совместимость окружения и пакетов (P0-B)

Исторический отчёт исследования от 2026-12-09. Рекомендации и версии ниже относятся к эксперименту. Для действующей установки используйте [развёртывание](../deployment.md), [тестирование](../testing.md) и lock-файлы. Временные копии из описания опыта не следует воспроизводить. Действующие [правила проекта](../../AGENTS.md) требуют работать в текущем дереве, создавать новые фикстуры и проверять рабочую базу на месте.

Проверялись Laravel 13.46.0, PHP 8.6.0 (сборка EnvKit static-php-cli), SQLite, Vue 3.5.47, Vite 8.4.2, Vitest 5.1.2, Tailwind 4.3.5, Node 26.14.0, npm 12.2.3 и Composer 2.11.3. Зависимости JobBoard при исследовании не менялись. Временный эксперимент вне репозитория выполнялся в копиях `vendor/` и `node_modules`. Для backend проверили фактические запуски `composer require --no-scripts`, PHPStan, Rector, lang:add и PHPUnit. Для frontend — `npm install --ignore-scripts`, vue-tsc, Vite, Vitest, ESLint, Stylelint, Knip, Storybook и Playwright. Временные каталоги: `full/` для backend, `fe-full/` для frontend, `run-*/out.txt` и `ndry/*/out.txt` для журналов разрешения зависимостей.

- **Запуск** — выполнено на PHP 8.6.0 или Node 26.14.0, результат наблюдался.
- **Разрешение** — `composer require --dry-run`, `npm install --dry-run` или установка не обнаружили конфликта. Сам пакет не запускали.
- **Документация** — проверены README, метаданные реестра или страница релиза.

## 0. Основные наблюдения

1. Для GitHub runner PHP 8.6 был заявлен как Stable в `shivammathur/setup-php` v2.40.0. Задача #1161 от 2026-12-08 сообщала о стабильных сборках для всех поддерживаемых ОС. Рабочий процесс ещё не запускали.
2. `actions/setup-node` v7.2.0 и манифест `actions/node-versions` содержали Node 26.14.0 для linux-x64, darwin-arm64 и win32-x64.
3. Pest 5.x конфликтовал с PHPUnit 13.5.2, поскольку его верхний предел — 13.4.7. Для архитектурных тестов предлагались PHPUnit и уже установленный `nikic/php-parser`.
4. TypeScript 7.0.2 был отмечен как `latest`. `vue-tsc` 3.4.1 с ним завершался ошибкой, а `typescript-eslint` 8.75.0 требовал `typescript <6.1.0`. Проверенный вариант — `typescript ~6.0.3`.
5. `@vee-validate/zod` 4.15.1 требовал `zod ^3.24`, с Zod 4 установка завершилась ERESOLVE. Для vee-validate 4.15.1 отсутствовал Standard Schema. В отчёте предложили Zod 4 и собственную логику формы.
6. В npm `lucide-vue-next` был помечен устаревшим с предложением использовать @lucide/vue (пометка реестра «use @lucide/vue»). У `@lucide/vue` 1.89.0 проверили все 23 требовавшиеся иконки.
7. SQLite 3.45.2 поддерживал FTS5 и trigram. Для строк короче трёх символов (`C#`, `Go`, `AI`) требовался LIKE, а `remove_diacritics` не приводил `Ł`, `ß` и `Œ` к ожидаемым простым вариантам.
8. В `php -m` по умолчанию не было pcov и xdebug. `pcov.so` поставлялся со сборкой и работал при `-d extension=pcov.so`. См. раздел 4.1.

## 1. Решения по серверным пакетам Composer

Решения относятся к исследованию. «Отложить» означает установить только при указанной потребности. «Для разработки» соответствует `--dev`.

| Пакет | Версия или ограничение | Решение | Основание и результат |
|---|---|---|---|
| laravel/sanctum | ^4.5, в lock 4.5.0 | Оставить | Существующая аутентификация SPA, `composer.lock`: v4.5.0 на Laravel 13.46.0 |
| laravel/pint | ^1.32.3, в lock 1.32.3 | Оставить | `pint --test app` запускался на PHP 8.6. Обнаружены десять файлов со стилевыми отличиями |
| laravel/scout | 11.11.0 (`^11.11`) | Пропустить | `DatabaseEngine` для SQLite выполнял `LIKE '%q%'` с OR. Ветки полнотекстового поиска — `pgsql` tsvector или `whereFullText`, а trigram — только PostgreSQL `pg_trgm`. Нет ранжирования или FTS5 для SQLite. Собственный сервис FTS5 с виртуальной таблицей, триггерами и `bm25()` предпочтительнее для развития `BooleanSearch`. Источник `vendor/laravel/scout/src/Engines/DatabaseEngine.php`, строки 264–402, особенно 357–402. Разрешение прошло, пакет установлен без запуска |
| spatie/laravel-query-builder | 7.3.10 (`^7.3`) | Пропустить | Разрешение прошло с spatie/laravel-package-tools. `filter[x]`, `sort` и `include` заменили бы собственные параметры Boolean-поиска, курсора и доступа. Предложены Filter-классы и FormRequest |
| spatie/laravel-data | 4.23.1 (`^4.23`) | Пропустить | Разрешение прошло с девятью пакетами, включая отражение phpDocumentor и php-structure-discoverer. Для DTO достаточно readonly PHP 8.6, FormRequest и JsonResource. Типы TS предлагалось получать из OpenAPI |
| spatie/laravel-permission | 8.6.0 (`^8.6`) | Пропустить | Добавляет permissions, roles, model_has_permissions, model_has_roles, role_has_permissions и кеш. Имелись `users.role` и `EnsureUserHasRole`. Предлагались PHP enum и Policies. Прочитана миграция, пакет не запускали |
| spatie/laravel-translatable | 6.15.0 (`^6.15`) | Пропустить | JSON на каждый атрибут усложняет FTS5 и уникальность slug. Для одного языка вакансии предлагались данные без перевода и интерфейсные строки в `lang/` и vue-i18n. Пересмотреть при многоязычных вакансиях |
| dedoc/scramble | 0.13.55 (`^0.13.55`), для разработки | Установить по плану | OpenAPI из маршрутов, FormRequest и Resources, два пакета spatie/laravel-package-tools и phpstan/phpdoc-parser. `/docs/api` и `/docs/api.json` открыты при `APP_ENV=local`, иначе нужен `viewApiDocs` через `RestrictedDocsAccess` или HTTP 403. В `--no-dev` пакет отсутствует. `php artisan scramble:export` дал OpenAPI 3.1.2, 24 пути, 30 операций и 13 схем. Было 10 предупреждений из-за отсутствующих таблиц до `migrate` |
| larastan/larastan и phpstan/phpstan | 3.16.0 и 2.4.0 (`^3.16`), для разработки | Установить по плану | `phpstan analyse` уровня 5 по `app/` нашёл 22 проблемы, включая методы связей на `Model`, всегда истинный `instanceof` и типы замыканий. PHPStan получен через Larastan вместе с iamcal/sql-parser |
| rector/rector и driftingly/rector-laravel | 2.9.4 и 2.7.3 (`^2.9`, `^2.7`), для разработки | Отложить | Запуск `--dry-run` на PHP 8.6 предложил изменения в 19 из 29 файлов, включая правила валидации, `declare(strict_types=1)` и типы замыканий. Есть `laravel130.php`. Некоторые предложения меняли семантику, например доступность `scopeActive`. Инструмент разового рефакторинга. Composer предупредил о заброшенном `symplify/rule-doc-generator-contracts` |
| laravel/telescope | 5.29.0 | Пропустить | Записи SQLite на каждый запрос и отдельный интерфейс диагностики. Через `method_exists` проверены `Model::preventLazyLoading()`, `preventAccessingMissingAttributes()` и `shouldBeStrict()`. Для нужной проверки достаточно подсчёта SQL в тестах |
| laravel/pulse | 1.12.0 | Пропустить | Livewire 4.4.12, sql-formatter и таблицы `pulse_values/pulse_entries/pulse_aggregates`. Миграцию прочитали, для замеров выбран запуск внутри процесса |
| laravel-lang/lang и laravel-lang/publisher | 20.1.0 (`^20.1`), для разработки | Установить по плану | 11 языков для `validation`, `auth`, `pagination` и `passwords`. Laravel 12 и 13 (`illuminate/* ^12.0 \|\| ^13.0`). `php artisan lang:add en lt ru pl lv et uk de fr es it` записал файлы в `lang/`. См. раздел 5.1 |
| Архитектурные тесты | `nikic/php-parser ^5.10`, в lock через psysh, v5.10.0 | Использовать | Тест PHPUnit 13.5.2 проверил 29 файлов `app/` и ожидаемо отклонил импорт фасада `DB` в `AuthController`. Новых пакетов не требовалось, запуск через `artisan test` |
| pestphp/pest и pest-plugin-arch | 5.4.0 | Пропустить | Pest 4.x требует PHPUnit ^12.5, версии Pest 5.x конфликтовали выше PHPUnit 13.2.4–13.4.7, проект требовал `^13.5.2`. `composer require --dev pestphp/pest` завершился кодом 2. Отдельный `pest-plugin-arch` без Pest не решал задачу |
| phpat/phpat | 0.12.5 | Отложить | Одно расширение Larastan. Из двух пробных правил одно сработало на `AuthController`. Оправдан при росте выше примерно десяти правил вместо ручной проверки php-parser |
| deptrac/deptrac | 4.7.3 | Пропустить | Разрешение потребовало 15 пакетов, включая Symfony 8.2 DI/config/yaml и PHPStan |

Серверный эксперимент раздела 5.1 добавил 17 пакетов. Из них 11 относятся к laravel-lang, по три — к Larastan/PHPStan и Scramble.

## 2. Решения по клиентским пакетам npm

### 2.1 Основной инструментарий

| Пакет | Версия | Решение | Основание и проверка |
|---|---|---|---|
| typescript | `~6.0.3` (6.0.3), для разработки | Установить по плану | Закрепление минорной версии. На 7.0.2 `vue-tsc` 3.4.1 выдавал `ERR_PACKAGE_PATH_NOT_EXPORTED ./lib/tsc`, а на 6.0.3 сообщал ошибки типов штатно. `typescript-eslint@8.75.0` ограничен `>=4.8.4 <6.1.0` |
| vue-tsc | `^3.4.1`, для разработки | Установить по плану | Проверка SFC `.vue`. Заявленный peer `typescript >=5.0.0` шире проверенного. Три пробных файла с reka-ui, vue-i18n, vue-query, Zod 4 и Lucide прошли без ошибок |
| @vue/tsconfig | `^0.9.1`, для разработки | Установить по плану | База Vue и Vite `tsconfig.dom.json`, `typescript >=5.8` и `vue ^3.4`. В пробной конфигурации расширение работало |
| @types/node | `^26`, для разработки | Установить по плану | Нужно, когда `vite.config.ts` либо тесты импортируют `node:*`. Проверено запуском |
| vue-i18n | `^11.4.27` | Установить по плану | `vue ^3.0.0`, Node ≥ 22. В собранном компиляторе сообщений ноль вхождений `new Function` и `eval`, CSP `unsafe-eval` не понадобился. Монтирование с `createI18n` прошло |
| @intlify/unplugin-vue-i18n | 11.2.9 | Отложить | Компилятор занимает 36 kB до минификации. Плагин полезен для предварительной компиляции или `<i18n>`, поддерживает `vite ^8`. Для начала планировали ленивый `import()` JSON локали |
| @tanstack/vue-query | `^5.108.7` | Установить по плану | Кеш, повтор, объединение запросов и `useInfiniteQuery` для курсора. Peer `vue ^2.6 \|\| ^3.3`. Проверено Vitest. Pinia предполагалась для интерфейса и сессии |
| zod | `^4.6.7` | Установить по плану | Схемы форм и проверка ответов, Standard Schema. В пробной сборке около 130 kB, импортировать `zod` по потребности, при необходимости `zod/mini` |
| vee-validate и @vee-validate/zod | 4.15.1 | Пропустить | Последний релиз 4.x в 2025-06, нет `~standard`. `@vee-validate/zod@4.15.1` требует `zod ^3.24.0`. Версия 5 только `5.0.0-beta.0`. `npm install vee-validate @vee-validate/zod zod@4` возвратил ERESOLVE (`peer zod@"^3.24.0" from @vee-validate/zod@4.15.1`). Пробный план — `safeParse` и `useForm` с состоянием, отправкой и 422 |
| eslint | `^10.16.0`, для разработки | Установить по плану | Плоская конфигурация, Node `^20.19 \|\| ^22.13 \|\| >=24`, проверено |
| @eslint/js и globals | `^10.0.1` и `^17.15.0`, для разработки | Установить по плану | Базовые части плоской конфигурации, проверены |
| eslint-plugin-vue | `^10.13.0`, для разработки | Установить по плану | ESLint ^10 и автоматически установленный vue-eslint-parser ^10.4.2, проверено |
| typescript-eslint | `^8.75.0`, для разработки | Установить по плану | Подключён явно, `@vue/eslint-config-typescript` не требовался |
| @intlify/eslint-plugin-vue-i18n | `^4.5.1`, для разработки | Установить по плану | `no-raw-text` отметил текст интерфейса, `no-missing-keys` проверяет ключи. Для `resources/js` и `tests/js` код выхода 1, всего 284 замечания, 7 ошибок (имена `Profile`/`Footer` и неиспользуемые переменные) и 277 предупреждений. Проверены `HomeView.vue` и `App.vue`. Peer `eslint ^8 \|\| ^9 \|\| ^10`, транзитивный `glob@10.5.0` помечен устаревшим |
| eslint-config-prettier | `^10.2.0`, для разработки | Установить по плану | Последняя запись плоской конфигурации, проверено отключение конфликтующих правил форматирования |
| prettier | `^3.10.2`, для разработки | Установить по плану | `prettier --check` для JS/TS/Vue/CSS/SCSS. Версия `4.0.0-alpha` не использовалась. `prettier-plugin-tailwindcss` предлагался лишь для сортировки классов |
| stylelint | `^18.2.0`, для разработки | Установить по плану | Node `^22.22.2 \|\| ^24.15 \|\| >=26`, запуск прошёл |
| stylelint-config-standard-scss | `^18.0.0`, для разработки | Установить по плану | Поддержка `.scss` и `.css`, peer `stylelint ^18` |
| stylelint-config-standard-vue и postcss-html | `^2.0.0` и `^2.0.1`, для разработки | Установить по плану | Блоки `<style>` через экспорт `/scss`. npm установил `stylelint-config-html`, `-recommended-vue`, `-standard` и `-recommended-scss`. Для Tailwind `@theme @source @plugin @utility @variant @custom-variant @apply` использовался `scss/at-rule-no-unknown.ignoreAtRules`, `at-rule-no-unknown` был `null`. `stylelint "resources/**/*.{css,scss,vue}"` нашёл одно замечание в `tailwind.css` без ложных срабатываний |
| vitest, @vitest/coverage-v8, jsdom, @vue/test-utils | 5.1.2 / 5.1.2 / 31.0.1 / 2.6.0 | Оставить | Vitest поддерживал `vite ^6.4 \|\| ^7 \|\| ^8` и Node `^22.12 \|\| ^24 \|\| >=26`. Для `.ts` расширен `include` в `vitest.config.js` до `{js,ts}`. Прошли 17 файлов и 163 теста, включая один экспериментальный |
| @playwright/test | `^1.65.2`, для разработки | Установить по плану | Node ≥ 20, успешно стартовал Chromium 159 без окна, раздел 4.3 |
| @axe-core/playwright | `^4.14.1`, для разработки | Установить по плану | Проверка реальной раскладки, нашла `button-name` и `image-alt` на специально подготовленной странице. Использовали `browser.newContext()` и `context.newPage()`. `browser.newPage()` возвращал "Please use browser.newContext()". `axe-core` приходит зависимостью |
| vitest-axe | 0.1.0 | Пропустить | Разрешение прошло, последний выпуск 2025-01. jsdom не рассчитывает раскладку, для контраста нужен `@axe-core/playwright` |
| pinia | ^4.1.0 | Оставить | `vue ^3.5.11`, `typescript >=5.6`, `@vue/devtools-api ^8.2.1`. `npm ls` без конфликта |
| @vitejs/plugin-vue | ^6.1.1 | Оставить | `vue ^3.2.25 \|\| ^3.6.0-rc.15`, `vite ^5 .. ^8`, запуск с `<script setup lang="ts">` прошёл |
| laravel-vite-plugin | ^3.2.1 | Оставить | Peer `vite ^8`, поддержка `.ts` и `vite.config.ts`. `vite build -c vite.probe.config.ts` с `input: ['resources/js/probe/probe.ts', 'resources/css/tailwind.css']` собрал 3061 модуль за 260 мс и записал манифест |

### 2.2 Дополнительные библиотеки

| Пакет | Версия | Решение | Основание и проверка |
|---|---|---|---|
| reka-ui | `^2.12.0` (MIT) | Установить по плану | Общие Dialog, Popover, DropdownMenu, Select, Combobox, Tabs, Tooltip, Checkbox, Progress и Calendar. `vue >= 3.5.22` при 3.5.47, зависимости `@vueuse/core ^14.1`, `@internationalized/date`, `@tanstack/vue-virtual` и `@floating-ui/vue`. Диалоги дали около 75 kB до минификации, типизация, сборка и Vitest прошли |
| @lucide/vue | `^1.89.0` (ISC) | Установить по плану | Замена `@heroicons/vue`. `lucide-vue-next@1.0.0` помечен устаревшим с исходным текстом «Please use @lucide/vue instead». В `.d.ts` найдены все 23 имени, включая псевдонимы `Building2` → `BuildingComplex`, `TriangleAlert` → `TriangleExclamationPoint` и `CircleHelp` → `CircleQuestionMark` |
| class-variance-authority | `^0.7.1` | Установить по плану | Варианты кнопок и меток без новых зависимостей, стабильный выпуск с 2024-11 |
| clsx | `^2.1.1` | Установить по плану | Условная композиция классов через `cn()` |
| tailwind-merge | `^3.7.3` | Установить по плану | Для Tailwind 4 нужна ветка 3.x, около 59 kB. Vitest подтвердил `cn('p-4','p-2') === 'p-2'` |
| @vueuse/core | `^14.1.0`, разрешилось 14.4.0 | Установить по плану | `useDebounceFn`, `useIntersectionObserver`, `useMediaQuery`, `useStorage`. Та же ветка, что в `@vueuse/core ^14.1.0` у reka-ui. `npm ls` показал одну копию 14.4.0. 15.1.0 дублировал бы зависимость |
| vue-sonner | `^2.0.9` | Установить по плану | Очередь доступных уведомлений и сообщения обещаний, около 41 kB. Toast reka-ui потребовал бы своего стека показа. Опциональные peers Nuxt, релиз 2025-10, сборка и монтирование прошли |
| @fontsource-variable/inter | `^5.3.1` (SIL OFL-1.1) | Установить по плану | В `tailwind.css` указан `--font-sans: 'Inter'`, но шрифт не подгружался без `@font-face` или ссылки в `app.blade.php`. Локальная поставка без внешнего CDN. WOFF2 с `unicode-range`: latin 48 kB, latin-ext 85 kB, кириллица 19 kB, расширенная 26 kB, греческая и вьетнамская. Предложены `@fontsource-variable/inter/wght.css` и `--font-sans: 'Inter Variable', ...`. Vite выдал семь файлов с хешами |
| @tanstack/vue-table | 9.3.1 | Отложить | Нативной `<table>` с серверной сортировкой и страницами тогда хватало. Пакет уместен при совместной потребности в видимости столбцов, выборе строк и клиентской сортировке. `vue >=3.2`, три пакета |
| @tanstack/vue-virtual | 3.13.58 | Отложить | Виртуализация при сотнях DOM-строк. Ветка уже приходила через reka-ui, разрешение прошло |
| @internationalized/date | 3.12.4 | Отложить | Уже зависимость reka-ui. Подключать напрямую для собственных импортов |
| libphonenumber-js | 1.13.18 | Пропустить | Тогда в `resources/js`, `app/` и миграциях не нашлось телефонного поля. Разрешение прошло |
| @tiptap/vue-3, @tiptap/starter-kit и @tiptap/pm | 3.35.2 | Отложить | Тогда описание было `string` без `v-html`. Для редактора предлагались ленивая загрузка, серверная очистка и dompurify. Разрешение добавляло 45 пакетов |
| dompurify | 3.5.1 | Пропустить на тот момент | В `resources/js` не было `v-html`. Разрешение прошло, предложен при выводе сохранённого HTML |
| date-fns | 4.4.0 | Пропустить | Для вывода на 11 языках ожидалось достаточно `Intl.DateTimeFormat`, `Intl.RelativeTimeFormat` и `Intl.PluralRules` |
| embla-carousel-vue | 8.6.0 | Пропустить | Карусель не требовалась, для прокрутки достаточно CSS scroll-snap. Релиз 2025-04 |
| chart.js и vue-chartjs | 4.6.3 и 5.3.7 | Отложить | При создании аналитики работодателя, ленивый маршрут и только нужные контроллеры. Разрешены три пакета |
| cropperjs | 2.3.1 | Отложить | Кадрирование не входило в тогдашний сценарий. Сначала серверные обрезка и масштабирование. В v2 добавлялось 12 пакетов |
| pdfjs-dist | 6.5.438 | Отложить | Вкладка с нативным PDF не увеличивает основной пакет. При встроенном показе `await import('pdfjs-dist')` в Vite 8 дал 444 kB, 133.6 kB gzip. Worker через `?url` — отдельный файл 1.27 MB, стартовый пакет сохранил 342 kB. Для v6 `getDocument({ url })`, Node ≥ 22.13 |
| @uppy/core, dashboard, xhr-upload, vue | 6.3.2 / 6.0.3 / 6.0.1 / 4.0.1 | Пропустить | Для одного резюме до 2 MB (`max:2048` в `ApplicationController`) достаточно файлового поля и Axios `onUploadProgress`. Иначе 25 пакетов |
| nprogress | 0.2.0 | Пропустить | Без обновлений с 2015, добавляет глобальный CSS. В плане `RouteProgress` на `router.beforeEach/afterEach` или `Progress` reka-ui |
| vite-plugin-pwa | 2.0.0 | Пропустить | Peer `vite ^8`. Сборка generateSW прошла, 25 файлов precache на 2020 KiB, включая worker PDF. PWA тогда не просили, обновление кеша рисковало нарушить Laravel SPA |
| storybook, @storybook/vue3-vite, addon-docs, addon-a11y | 11.0.3 | Отложить по первоначальному плану | Vite 8.4.2, TS 6.0.3 и Node 26. `autodocs` собрался через `storybook build` с кодом 0. 62 пакета. Взаимодействия из `storybook/test`, без отдельного `addon-interactions`. `@storybook/addon-vitest` с vitest ^4 или ^5 нужен лишь для запуска stories через Vitest. Для доступности — Playwright и axe |
| knip | `^6.54.0`, для разработки | Установить по плану | Обнаружил неиспользуемые пакеты и экспорт. Node `^20.19 \|\| >=22.12` |
| web-vitals | 6.2.3 | Пропустить | Уместен при сборе метрик рабочего трафика. Для программы предложены Playwright/Lighthouse |
| rollup-plugin-visualizer | `^7.3.0`, для разработки | Установить по плану | В Vite 8 с Rolldown, `template: 'raw-data'` либо HTML, запуск через `ANALYZE=1`. Проверен `stats-probe.json` с разбивкой по пакетам |
| vite-bundle-visualizer | 1.2.1 | Пропустить | Обёртка 2024 года над тем же плагином. Разрешение прошло |
| Полифилы Intl | — | Пропустить | Для порога Tailwind 4 ожидали `Intl.PluralRules`, `RelativeTimeFormat`, `ListFormat`, `DisplayNames`, `Segmenter` и `NumberFormat`. `Intl.DurationFormat` новее. Это оценка по MDN/caniuse без проверки запуска |
| Filament | 5.12.5 (2026-12-06) | Пропустить | Разрешение на Laravel 13 и PHP 8.6 прошло (`php ^8.2`, `illuminate/contracts ^11.28 \|\| ^12 \|\| ^13`, Livewire ^4.4.9). Добавляет 35 пакетов и второй стек Livewire/Alpine/Blade. Владелец выбрал общую Vue-библиотеку и роли. Выполнен `composer require filament/filament --dry-run` |

## 3. Предложенный выбор библиотек на одну задачу

| Задача | Предложено | Альтернативы, от которых отказались |
|---|---|---|
| Диалоги, меню, выбор, вкладки, подсказки | reka-ui | Второй набор компонентов, Filament, Headless UI |
| Всплывающие уведомления | vue-sonner | `Toast` reka-ui, notyf |
| Иконки | @lucide/vue, после перехода убрать `@heroicons/vue` | lucide-vue-next, второй набор |
| Композиция классов | clsx, tailwind-merge (`cn`), class-variance-authority | tailwind-variants |
| Запросы, страницы, лента | @tanstack/vue-query | Серверные данные в Pinia |
| Клиентские данные и сессия | Имеющаяся pinia | Второе хранилище |
| Валидация форм | Zod 4, `useForm` и определяющий ответ Laravel 422 | vee-validate, @vee-validate/zod, vuelidate |
| Таблицы | `<table>`, при необходимости @tanstack/vue-table | ag-grid и аналоги |
| Даты, числа и относительное время | `Intl.*` | date-fns, dayjs, moment |
| Задержка, media query, пересечения и хранилище | @vueuse/core, затем убрать lodash при отсутствии вызовов | Новые вызовы lodash |
| Диаграммы | chart.js и vue-chartjs при необходимости | Вторая библиотека графиков |
| Загрузка | `<input type=file>` и Axios `onUploadProgress` | Uppy |
| Ход загрузки маршрута | Небольшой компонент либо `Progress` reka-ui | nprogress |
| PDF | Нативный просмотр или ленивый pdfjs-dist при встраивании | Обёртки pdf.js |
| Форматированный текст | Tiptap и dompurify при необходимости | Второй редактор |
| Шрифты | @fontsource-variable/inter | CDN Google Fonts |
| Локализация | vue-i18n 11 и плагин ESLint, unplugin по необходимости | Другие библиотеки локализации |
| Анализ сборки | rollup-plugin-visualizer | vite-bundle-visualizer |
| Неиспользуемый код | knip | ts-prune и аналоги |
| Unit и компоненты | vitest и @vue/test-utils | jest |
| E2E и доступность | @playwright/test и @axe-core/playwright | vitest-axe и cypress |
| Документация компонентов | Storybook 11, отложено в исходном плане | Histoire и аналоги |
| OpenAPI | Scramble, `openapi-typescript` обсуждался для типов из `docs/api.json` | Spatie Data для типов TS |

## 4. Наблюдавшиеся характеристики окружения

### 4.1 SQLite и FTS5 в PHP 8.6.0

- `SELECT sqlite_version()` вернул `3.45.2`. Для `pdo_sqlite` и `sqlite3` PHP сообщил «SQLite Library 3.45.2».
- Доступны `ENABLE_FTS3`, `ENABLE_FTS4`, `ENABLE_FTS5`, `ENABLE_MATH_FUNCTIONS`, но нет ICU (`icu_load_collation` отсутствует). Модули: `fts3, fts4, fts5, fts5vocab, json_each, json_tree, rtree, geopoly`.
- Выполнились `CREATE VIRTUAL TABLE t USING fts5(a, tokenize='trigram')`, `trigram` с `case_sensitive 0 remove_diacritics 1` (требуется SQLite ≥ 3.45.0), `unicode61 remove_diacritics 1` и `2`, `porter unicode61`, `detail=none`, внешний контент и таблицы без контента (`content='src', content_rowid='id'`), `prefix='2 3'`, `contentless_delete=1` и `fts5vocab`.
- Выборка `MATCH` с фразами в кавычках на `Laravel Developer`, `C# Developer`, `C++ Engineer`, `Save 100% on tools`, `Go`, `C` и `AI` дала результаты ниже.

| Запрос | Результат |
|---|---|
| `"aravel"` | Laravel Developer |
| `"laravel"`, без учёта регистра | Laravel Developer |
| `"Lar"`, три символа | Laravel Developer |
| `"C++"`, три символа | C++ Engineer |
| `"100%"` | Save 100% on tools |
| `"C#"`, два символа | Нет совпадений |
| `"Go"`, `"AI"`, `"C"`, один или два символа | Нет совпадений |

- Для `C#`, `Go`, `R` и `AI` триграммный поиск требует запасного `LIKE`. `WHERE a LIKE '%C#%'` находил `C# Developer` полным сканированием без индекса. `LIKE '%AI%'` также находил `Šiauliai Žalgiris`, поскольку это поиск подстроки.
- Обычный trigram не устраняет диакритику, поэтому `cafe` не находит `Café`, `Krakow` — `Kraków`. `trigram remove_diacritics 1` и `unicode61 remove_diacritics 2` сработали для `cafe`, `muller`, `Krakow` (ó), `zal`/`azuolynas`/`siauliai`, `kenins`, `oismae`, `nandu` (ñ) и `francais` (ç).
- Ни один проверенный токенизатор не привёл `Ł/ł` (`lodz` и `Łódź`), `ß` (`strasse` и `Straße`) и `Œ` (`oeuvre` и `Œuvre`) к совпадению. Транслитерации между письменностями нет: `Kyiv` не находил `Київ`, сама кириллица совпадала. Для pl/de/fr предлагалась нормализация и индексированного текста, и запроса в приложении.
- `unicode61` воспринимает `#` и `+` как разделители. `"C#"` превращается в `c` и возвращает `C# Developer`, `C++ Engineer` и `C`. С `tokenize="unicode61 remove_diacritics 2 tokenchars '#+.'"` значения `C#`, `C++`, `.NET` и `node.js` совпадают точно, но `net` больше не находит `.NET`/`ASP.NET`.
- `Schema::dropAllTables()` Laravel 13 для `migrate:fresh`/`db:wipe` удалил FTS5 с внешним содержимым, триггеры и пять служебных таблиц. Затем таблицу удалось создать заново на отдельном тестовом файле.
- FTS5 trigram требует SQLite ≥ 3.34, `trigram remove_diacritics` — ≥ 3.45, `contentless_delete` — ≥ 3.43. Версия 3.45.2 относится к проверенному PHP. Для CI и серверов предлагалась проверка `sqlite_version()`, FTS5 и токенизатора перед миграцией.
- `pcov` и `xdebug` не были загружены по умолчанию, но числились в каталоге расширений EnvKit 8.6.0. Команда `php -d extension=pcov.so -r 'var_dump(extension_loaded("pcov"));'` из проекта с настроенным `extension_dir` вернула `bool(true)`. В другом каталоге предлагалось указать `-d extension_dir=".../php-8.6.0-darwin-arm64/ext"`. Запуск `php -d extension_dir=... -d extension=pcov.so -d pcov.enabled=1 -d pcov.directory=app vendor/bin/phpunit --coverage-text=cov.txt` прошёл 133 теста. Покрытие составило 70.27% классов (26/37), 85.56% методов (83/97), 59.81% строк (463/774). `laravel/pao` заменяет вывод PHPUnit на JSON, поэтому для покрытия проверялись `--coverage-text=file` и `--coverage-clover=file`. Для CI рассматривался `coverage: pcov`.

### 4.2 Среды CI по документации и реестрам

В этом эксперименте ни один рабочий процесс GitHub Actions не запускали.

- `shivammathur/setup-php` 2.40.0 выпущен 2026-10-08. Строка исходной таблицы README — `8.6 | Stable | Active | GitHub-hosted, self-hosted`. Для `8.7` указывался Nightly. Закрытая 2026-12-08 задача #1161 «PHP 8.6.0 support rollout» сообщала о стабильных сборках 8.6.0 на всех поддерживаемых ОС и возможности добавить `'8.6'` в матрицу CI.
- Для Ubuntu релизы `shivammathur/php-ubuntu` содержали `php_8.6-nts+ubuntu22.04`, `24.04` и `26.04` для x64 и arm64 от 2026-12-03. `windows.php.net/downloads/releases/releases.json` содержал серию `8.6` с `nts-vs18-x64`, `ts-vs18-x64` и x86. В `shivammathur/homebrew-php` файл `php.rb` указывал 8.6.0, `php@8.6.rb` не было.
- Метки окружений в README: `ubuntu-latest`/`ubuntu-24.04`, `windows-latest`/`windows-2025`, `macos-latest`/`macos-26`. Сложности intl на ABI RC и `pdo_oci` были отмечены как исправленные 2026-11-20 и 2026-11-22. Наличие pdo_sqlite, sqlite3, intl и mbstring отдельно по ОС не проверяли. Предлагалось оставить `php: ^8.6` и `shivammathur/setup-php@v2`, реальная проверка ожидалась в CI.
- `actions/setup-node` v7.2.0 вышел 2026-12-02. `node-version: 26` разрешался по `actions/node-versions` из `versions-manifest.json`. Среди 22 записей 26.x последней была 26.14.0, отмеченная Stable и LTS «Lithium». Файлы были для linux-x64/arm64, darwin-x64/arm64, win32-x64/arm64. Значение `26` устанавливало 26.14.0, хотя на nodejs.org к 2026-12-07 уже был 26.15.0.
- По `engines` jsdom 31 и stylelint 18 требовали `^22.22.2 || ^24.15.0 || >=26`, Vitest 5 — `^22.12 || ^24 || >=26`, @vueuse/core и vue-i18n — `>=22`. Тестировали Node 26 и предлагали ограничение `engines.node: "^22.22.2 || ^24.15.0 || >=26"` в `package.json`.

### 4.3 Playwright

- npm, Packagist, GitHub и `cdn.playwright.dev` отвечали. `PLAYWRIGHT_BROWSERS_PATH=<scratch>/pw-dl npx playwright install chromium-headless-shell` загрузил `chromium_headless_shell-1255` и `ffmpeg-1013`, всего 209 MB. Для mac-arm64, linux64 и win64 частичные запросы выдавали HTTP 206 и 1024 байта после перехода к `storage.googleapis.com/chrome-for-testing-public/159.0.8154.6/...`.
- `npx playwright --version` выдал `Version 1.65.2`. На момент эксперимента пакет был только в тестовом окружении.
- В `~/Library/Caches/ms-playwright` были `chromium-1255` и `chromium_headless_shell-1255` (159.0.8154.6), `firefox-1572` (159.0), `webkit-2388` (27.2) и `ffmpeg-1013`. `playwright install --dry-run chromium` подтвердил те же версии и каталоги.
- Запуск Chromium 159.0.8154.6 без окна, `setContent` и проверка `@axe-core/playwright` прошли. Для runner были предложены `npx playwright install --with-deps chromium` на Linux или `npx playwright install chromium`.

### 4.4 Vite, Vitest и TypeScript

- В одном эксперименте `npm ls` вернул код 0 без ERESOLVE со связкой `vite 8.4.2`, `vitest 5.1.2`, coverage-v8 5.1.2, `@vitejs/plugin-vue 6.1.1`, `laravel-vite-plugin 3.2.1`, `@tailwindcss/vite 4.3.5`, `typescript 6.0.3`, `vue-tsc 3.4.1`, `typescript-eslint 8.75.0`, `eslint 10.16.0`, `eslint-plugin-vue 10.13.0`, `storybook 11.0.3` и `vite-plugin-pwa 2.0.0`.
- Совместимые версии: Vitest `vite ^6.4 || ^7 || ^8`, plugin-vue `vite ^5..^8`, laravel-vite-plugin `vite ^8`, @tailwindcss/vite `vite ^5.2..^8`, @storybook/vue3-vite `vite ^6.3..^8` и `typescript ^5.9 || ^6 || ^7`, vite-plugin-pwa `vite ^3..^8`, vue-tsc `typescript >=5.0.0`, typescript-eslint `typescript >=4.8.4 <6.1.0` и @vue/tsconfig `typescript >=5.8`.
- 6.0.3 удовлетворяла всем потребителям. `npm install typescript@7` на 7.0.2 предупреждал о несовместимом peer typescript-eslint, а `vue-tsc` затем падал. Пересмотр требовал заявленной поддержки TS 7 обоими пакетами.
- `@vitejs/plugin-vue` 6 и `laravel-vite-plugin` 3 работали с `<script setup lang="ts">`, `.ts`-входом и конфигурацией TS. Для тестов `.ts` использовали `include: ['tests/js/**/*.{test,spec}.{js,ts}']`.
- Tailwind 4 заявлял Chrome 111, Safari 16.4 и Firefox 128, те же версии заданы в `@tailwindcss/node` для lightningcss. У Vite 8.4.2 `build.target: 'baseline-widely-available'` задавал `chrome111, edge111, firefox114, safari16.4, ios16.4` по `vite/dist/node/chunks/node.js`. Занижать `build.target` не предлагалось. Общие минимумы — Chrome/Edge 111, Safari/iOS 16.4 и Firefox 128, поскольку последнее ограничение Tailwind строже.

### 4.5 Размер экспериментальной сборки

По rollup-plugin-visualizer до минификации: стартовый пакет 342 kB, после gzip 111.5 kB. В него входили Vue, vue-i18n, vue-query, Pinia, Dialog reka-ui, vue-sonner, Zod, две иконки Lucide и tailwind-merge. Крупные части: Zod 130 kB, `@vue/runtime-core` 110 kB, reka-ui 75 kB, `@tanstack/query-core` 60 kB, tailwind-merge 59 kB, vue-i18n 43 kB, vue-sonner 41 kB, ядро и компилятор intlify вместе около 91 kB. pdfjs-dist был отдельно. Это результат конкретного опыта, а не бюджет текущей сборки.

## 5. Команды исторического эксперимента

Ниже приведены команды из отчёта. Для установки текущей версии используйте [инструкцию развёртывания](../deployment.md). Исходный эксперимент запускался из каталога, где `envkit` в нижнем регистре выбирал PHP 8.6.

```bash
cd <project root>   # используйте путь с `envkit` в нижнем регистре
php -v   # ожидается PHP 8.6.x; при 8.5 проверьте регистр пути
node -v  # v26.x
```

### 5.1 Проверенный набор Composer

Разрешение и временная установка добавили 17 пакетов. В рабочей установке этот экспериментальный набор не требуется для использования текущих [контрактов API](../api-contracts/README.md).

```bash
composer require --dev \
  larastan/larastan:^3.16 \
  dedoc/scramble:^0.13.55 \
  laravel-lang/lang:^20.1 \
  nikic/php-parser:^5.10

# создаёт переводы в lang/<locale>/*.php и lang/<locale>.json для 11 языков
php artisan lang:add en lt ru pl lv et uk de fr es it

# настройки анализа с расширением Larastan 3.16
cat > phpstan.neon <<'NEON'
includes:
    - vendor/larastan/larastan/extension.neon
parameters:
    paths:
        - app
    level: 5
NEON
php vendor/bin/phpstan analyse --memory-limit=1G --no-progress

# сборка OpenAPI; без миграций Scramble предупреждал об отсутствии таблиц
php artisan scramble:export --path=docs/api.json
```

- В набор не входили Pest, Scout, Spatie, Telescope, Pulse, Rector, phpat и deptrac. Обоснования приведены в разделе 1.
- После экспериментальной установки Larastan, Scramble, php-parser и 11 языков Laravel Lang, включая `en`, PHPUnit прошёл 133 теста и 1 061 утверждение с кодом 0. `WebRoutesTest` и общий маршрут SPA не конфликтовали с `/docs/api*`. Из 148 английских строк `lang/en/*.php` отличался лишь заполнитель `custom.attribute-name.rule-name`.
- `lang:add` создал папки локалей и `.json`, без изменения `composer.json`. В `validation.php` по 2–3 английских строки сохранялись для `array_keys`, `base64`, а в `uk` также `encoding`.
- В каждой из 11 локалей проверены `auth.php` (3 ключа), `pagination.php` (2), `passwords.php` (5), `validation.php` (137). Все английские ключи Laravel 13.46 присутствовали, кроме заполнителя `custom.attribute-name.rule-name`.
- Опытный `tests/Unit/ArchitectureTest.php` использовал `PhpParser\ParserFactory`, `createForNewestSupportedVersion()` и `NodeFinder` и запускался через PHPUnit 13.5.2.
- Уровень 5 PHPStan сообщил около 22 ошибок. Предложены явная фиксация исходного списка или исправления при сохранении уровня проверки.

### 5.2 Проверенный набор npm

Совместная установка прошла с кодом `npm ls` 0 и без несовместимых peer. Vitest прошёл 17 файлов и 163 теста, включая эксперимент. Этот набор фиксирует опыт, состав текущего приложения определяется `package-lock.json`.

```bash
# зависимости приложения
npm install --ignore-scripts \
  vue-i18n@^11.4.27 \
  @tanstack/vue-query@^5.108.7 \
  zod@^4.6.7 \
  reka-ui@^2.12.0 \
  @lucide/vue@^1.89.0 \
  class-variance-authority@^0.7.1 \
  clsx@^2.1.1 \
  tailwind-merge@^3.7.3 \
  @vueuse/core@^14.1.0 \
  vue-sonner@^2.0.9 \
  @fontsource-variable/inter@^5.3.1

# зависимости разработки
npm install --ignore-scripts -D \
  typescript@~6.0.3 \
  vue-tsc@^3.4.1 \
  @vue/tsconfig@^0.9.1 \
  @types/node@^26 \
  eslint@^10.16.0 \
  @eslint/js@^10.0.1 \
  globals@^17.15.0 \
  typescript-eslint@^8.75.0 \
  eslint-plugin-vue@^10.13.0 \
  @intlify/eslint-plugin-vue-i18n@^4.5.1 \
  eslint-config-prettier@^10.2.0 \
  prettier@^3.10.2 \
  stylelint@^18.2.0 \
  stylelint-config-standard-scss@^18.0.0 \
  stylelint-config-standard-vue@^2.0.0 \
  postcss-html@^2.0.1 \
  @playwright/test@^1.65.2 \
  @axe-core/playwright@^4.14.1 \
  knip@^6.54.0 \
  rollup-plugin-visualizer@^7.3.0

# установка браузера, если он ещё не закеширован для Playwright 1.65.2
npx playwright install chromium
```

Опыт применял `--ignore-scripts`, как `composer setup`. Команды добавили 289 пакетов: 36 runtime и 253 для разработки. `node_modules` вырос с 221 MB до 442 MB.

### 5.3 Проверенные примеры конфигурации

```js
// eslint.config.js — проверен через `eslint -c` на resources/js и tests/js; код 1, 7 ошибок и 277 предупреждений в коде приложения.
import js from '@eslint/js'
import globals from 'globals'
import tseslint from 'typescript-eslint'
import pluginVue from 'eslint-plugin-vue'
import vueI18n from '@intlify/eslint-plugin-vue-i18n'
import prettier from 'eslint-config-prettier'

export default tseslint.config(
  { ignores: ['public/**', 'node_modules/**', 'vendor/**', 'storage/**'] },
  js.configs.recommended,
  ...tseslint.configs.recommended,
  ...pluginVue.configs['flat/recommended'],
  ...vueI18n.configs['flat/recommended'],
  { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: tseslint.parser } } },
  {
    files: ['resources/js/**/*.{ts,vue,js}'],
    languageOptions: { globals: { ...globals.browser } },
    settings: { 'vue-i18n': { localeDir: './resources/js/locales/*.json', messageSyntaxVersion: '^11.0.0' } },
  },
  prettier,
)
```

```js
// stylelint.config.js — проверен запуском.
export default {
  extends: ['stylelint-config-standard-scss', 'stylelint-config-standard-vue/scss'],
  rules: {
    'scss/at-rule-no-unknown': [true, { ignoreAtRules: ['theme', 'source', 'utility', 'variant', 'custom-variant', 'plugin', 'config', 'apply', 'reference', 'tailwind'] }],
    'at-rule-no-unknown': null,
    'import-notation': null,
  },
}
```

```jsonc
// tsconfig.json — `vue-tsc --noEmit -p` по всему resources/js, код 0 и ноль ошибок.
// В существующих .vue файлах блоки <script setup> на JS проверяются только с allowJs/checkJs.
// Охват проверки растёт при переходе компонентов на lang="ts".
{
  "extends": "@vue/tsconfig/tsconfig.dom.json",
  "include": ["resources/js/**/*.ts", "resources/js/**/*.vue", "tests/js/**/*.ts"],
  "compilerOptions": { "noEmit": true, "types": ["vite/client", "node"], "paths": { "@/*": ["./resources/js/*"] } }
}
```

Для тестов TypeScript проверили `test.include` в `vitest.config.js` со значением `['tests/js/**/*.{test,spec}.{js,ts}']`. `vite.config.ts` загружался стандартным загрузчиком конфигурации. Чтобы избежать ложных срабатываний `knip`, указывали `entry`, включая `resources/js/app.js` и тесты. Prettier отметил имеющиеся файлы SCSS, их форматирование предполагалось выполнять отдельно.

## 6. Ограничения эксперимента

1. Стабильные PHP 8.6 для Ubuntu, macOS и Windows были заявлены 2026-12-08. Ни одного рабочего процесса на runner не запустили. Ограничение `php: ^8.6` сохраняли, реальную проверку ожидали в CI.
2. Pest 5.4.0 конфликтовал с PHPUnit выше 13.4.7. Для архитектуры выбрали PHPUnit и php-parser 5.10. Последняя грамматика парсера — PHP 8.5 (`PhpVersion` 80500), синтаксис только PHP 8.6 мог не разбираться. Проверены 29 файлов `app/` без сбоев разбора. Анализ также выполнил PHPStan 2.4.0.
3. TypeScript 7.0.2 был отмечен `latest` и не работал с vue-tsc 3.4.1 и typescript-eslint 8.75.0. Установку ограничивали `~6.0.3`. `npm install typescript` мог подтянуть 7.x и сломать проверку типов.
4. `@vee-validate/zod` требовал Zod 3, vee-validate 4.15.1 не поддерживал Standard Schema, v5 был бета-версией. План предлагал написать и проверить логику формы на Zod 4.
5. `lucide-vue-next` был отмечен устаревшим. В опыте с `@lucide/vue` 1.89.0 проверили псевдонимы `Building2`, `TriangleAlert` и `CircleHelp`.
6. Версия SQLite на других площадках могла отличаться. На 3.45.2 проверены FTS5 и trigram. Строки короче трёх символов (`C#`, `Go`, `AI`, `R`) требовали LIKE. `Ł`, `ß` и `Œ` требовали нормализации приложения.
7. В `php -m` по умолчанию отсутствовали pcov и xdebug. `pcov.so` работал с `-d extension=pcov.so`. Глобальную настройку EnvKit не меняли. `laravel/pao` скрывал строковый отчёт `--coverage-text` в stdout, помогала запись в файл. JS-покрытие проверялось через `@vitest/coverage-v8`.
8. Для jsdom 31 и stylelint 18 порог Node — `^22.22.2 || ^24.15.0 || >=26`. В манифесте setup-node тогда был 26.14.0, на nodejs.org — 26.15.0.
9. Pint с `--test` обнаружил стилевые замечания в десяти существующих файлах. Обычный запуск с записью менял их.
10. В зависимостях для разработки отмечены `symplify/rule-doc-generator-contracts` от `rector-laravel`, устаревшие `glob@10.5.0` от `@intlify/eslint-plugin-vue-i18n` и `glob@11.1.0` от `vite-plugin-pwa`.
11. Только разрешение зависимостей проверено для spatie/laravel-query-builder, spatie/laravel-data и spatie/laravel-translatable. laravel/scout, spatie/laravel-permission, laravel/telescope и laravel/pulse устанавливались во временном окружении, исходники и миграции прочитаны, пакеты не запускались. pestphp/pest не разрешился. Разрешение без исполнения также проверили для deptrac, filament/filament, vue-i18n unplugin, vitest-axe, vite-bundle-visualizer, TypeScript 7 peers, @tiptap/*, chart.js/vue-chartjs, @tanstack/vue-table, @tanstack/vue-virtual, @uppy/*, cropperjs, date-fns, dompurify, libphonenumber-js, embla, nprogress и web-vitals. Результаты setup-php и setup-node опирались на документацию и реестры. Поддержку `Intl` оценили по документации.
12. Решения по Tiptap/dompurify, Chart.js, встроенному PDF, Filament или Vue для администрирования и PWA были условными. Соответствующие строки таблиц фиксируют, при каком требовании обсуждалась установка.
