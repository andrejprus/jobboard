# Команды модернизации JobBoard

Выполняйте команды из корня репозитория. Нужны PHP с расширениями из Composer, Node.js и npm из заявленных диапазонов, Git и установленные зависимости. Для географических проверок нужен Python 3, для браузерных — движки Playwright. Инструменты разработки работают локально и в CI. На виртуальном хостинге приложение использует PHP, SQLite и уже собранные ассеты.

## Начало и продолжение

```bash
git status --short
git diff --stat
php artisan jobboard:environment:check
php artisan jobboard:execution:status
php artisan jobboard:execution:resume
php artisan jobboard:execution:next
```

Сверьте [AGENTS.md](../../AGENTS.md), [реестр запросов](../cabinets/register.md), [задачи](TASKS.md), [прогресс](PROGRESS.md) и [открытые препятствия](BLOCKERS.md). На чистом окружении изучите скрипты установки и плагины в манифестах. Установите зависимости из lock-файлов через `composer install --no-interaction --prefer-dist` и `npm ci`. Проверьте платформу командой `composer check-platform-reqs`. Команды `composer outdated --direct` и `npm outdated` показывают доступные обновления. Проверки зависимостей входят в общий runner. [Laravel Artisan](https://laravel.com/docs/13.x/artisan) · [Composer CLI](https://getcomposer.org/doc/03-cli.md) · [npm CLI](https://docs.npmjs.com/cli/)

| Команда Artisan | Результат |
| --- | --- |
| `jobboard:execution:init` | Проверяет исходный Markdown и создаёт каталог для отчётов. Сохраняет существующие задачи и прогресс. |
| `jobboard:execution:status` | Читает статусы и указывает ближайшую доступную задачу. |
| `jobboard:execution:plan` | Выводит задачи, зависимости, критерии и утверждённые команды этапов. |
| `jobboard:execution:next` | Выбирает доступную задачу по приоритету и выполненным зависимостям. Выводит JSON или `null`. |
| `jobboard:execution:resume` | Возвращает текущую задачу с последними локальными результатами. |
| `jobboard:execution:run --stage=notifications --quick --ci` | Запускает быстрые проверки выбранного этапа. |
| `jobboard:execution:run --task=DB-002 --quick --ci` | Запускает проверки этапа задачи и прикладывает критерии к отчёту. |
| `jobboard:execution:verify` | Сверяет реестр, инвентари и журнал. С `--stage` или `--task` запускает выбранные проверки. |
| `jobboard:execution:report [--report=путь.json]` | Выводит задачи и последние отчёты, при указании нового пути дополнительно записывает JSON. |

`run` и `verify` принимают один из `--stage` и `--task`, один из `--quick` и `--full`, а также `--dry-run`, `--stop-on-failure`, `--continue-on-failure`, `--report=путь.json` и `--ci`. Без выбора профиля используется полный. Dry-run печатает команды и не создаёт отчёт. Команды зарегистрированы в коде. Аргументы передаются процессу без оболочки. Runner не принимает пользовательские shell-команды. Статус задачи меняется в [TASKS.md](TASKS.md) после проверки критериев. Успешный код выхода подтверждает только выполненные команды.

После выбора задачи найдите причину проблемы, напишите и выполните регрессионный тест, измените код и повторите тест. Затем запустите проверки этапа и его зависимостей, проверьте `git diff --check` и обновите реестр. Для ошибки команды сохраните её код, диагностируйте причину и повторите относящийся к ней этап после исправления.

`jobboard:execution:report` и `jobboard:execution:resume` связывают проверку с идентификатором задачи из `--task`. Контекст включает список зафиксированных попыток и дату первого запуска, если журнал доступен. Дату приёмки `completed_at` добавляет ответственный в столбец результата в `TASKS.md` с отметкой `<time datetime="2026-12-10">10 декабря</time>`. Для исторической задачи без отметки дата остаётся пустой. Статус хранится в реестре и сохраняется при повторных запусках.

## Изолированные данные

| Команда | Среда и побочные эффекты |
| --- | --- |
| `php artisan jobboard:testing:prepare [--json]` | Создаёт новую файловую SQLite и хранилище во временном каталоге ОС, проверяет фактические настройки Laravel, выполняет предварительный просмотр и применение миграций, затем проверяет схему и SQLite. Подготовленный каталог сохраняется по указанному пути. |
| `php artisan jobboard:testing:verify --fixture=путь [--json]` | Принимает только созданную фикстуру с маркером. Сверяет миграции, пути, целостность SQLite и внешние ключи. |
| `php artisan jobboard:database:integrity --fixture=путь [--json]` | Использует ту же проверку зарегистрированной фикстуры. |
| `php artisan jobboard:database:relationships --fixture=путь [--json]` | Показывает объявленные внешние ключи, порядок полей составных связей и действия при обновлении или удалении. |
| `php artisan jobboard:database:indexes --fixture=путь [--json]` | Показывает индексы и состав их ключей, уникальность и сортировку. Выполняет `EXPLAIN QUERY PLAN` для выборки откликов по вакансии. |
| `php artisan jobboard:database:duplicates --fixture=путь [--json]` | Считает группы дублей для ключей откликов, членства в компаниях, регионов, населённых пунктов и доступа к версиям резюме. |
| `php artisan jobboard:database:orphaned-records --fixture=путь [--json]` | Считает строки без родителя по объявленным внешним ключам и группирует нарушения по связи. |
| `php artisan jobboard:database:enum-values --fixture=путь [--json]` | Сверяет хранимые значения с зарегистрированными PHP Enum через существующий аудит casts. |
| `composer check:tests` / `node tools/testing/testing.mjs test --compact tests/Feature/MigrationTest.php` | PHPUnit работает с SQLite в памяти и новыми временными путями. Лимит памяти задаётся в `phpunit.xml` и применяется в тестовом процессе. |
| `npm run test:e2e -- --project=firefox tests/e2e/execution-smoke.spec.js` | Playwright поднимает локальный сервер, перед миграцией и посевом проверяет отдельную файловую SQLite, хранилище и активную конфигурацию. |

Загруженные кеши Laravel, сессии, почта, очередь и диски проверяются до записи. Для браузера повторная проверка выполняется и после подготовки кеша конфигурации сервера. Для проверки конкретного рабочего файла применяйте предусмотренные диагностические команды чтения без копирования. Фикстуры генерируются заново. Предварительный просмотр встроен в подготовку, а `verify` читает уже подготовленную базу. [Устройство тестового стенда](../testing.md#команды) · [Ограничения работы с данными](../backup-and-restore.md)

Диагностика принимает каталог, который вывела команда подготовки. Например, `php artisan jobboard:database:indexes --fixture="$JOBBOARD_TEST_FIXTURE" --json`. Открывается SQLite в режиме чтения. Флаг `--json` выводит компактную сводку. Код 1 указывает нарушение или ошибку проверки, код 2 — неверный аргумент. Отчёт показывает количество нарушений и метаданные схемы без содержимого строк и идентификаторов записей. [PRAGMA SQLite](https://www.sqlite.org/pragma.html)

## Порядок этапов

Для проверки плана выполните `php artisan jobboard:execution:run --stage=job-details --dry-run`. В таблице приведены зарегистрированные значения для `--stage`. Быстрый профиль запускает локальные проверки предметной области. Полный добавляет зависимые проверки по каталогу команд. Критерии в таблице применяются к проверяемому сценарию. Более широкий охват приёмки описан в [TASKS.md](TASKS.md).

| Этап запроса | Имя этапа или прямая команда | Что подтвердить перед приёмкой |
| --- | --- | --- |
| 0. Окружение | `environment` | Версии, расширения и исходный Git diff известны. |
| 1. Зависимости | `dependencies` | Lock-файлы согласованы, аудит и требования платформы проверены. |
| 2. Тестовое окружение | `isolation`, затем `jobboard:testing:prepare` | Рабочие пути отклоняются, новая схема проходит проверку. |
| 3. Исходный аудит | `audit`, `composer jobboard:verify` | Сохранены исходные команды и их результаты. |
| 4. Безопасность | `security`, `storage`, `permissions` | Авторизация, изоляция, документы и зависимости проверены. |
| 5. SQLite | `database` | Проверены новая схема, переход и справочники. |
| 6. География | `geography`, `php artisan geography:validate --country=LT` | Родители, идентификаторы и повторный импорт стабильны. |
| 7. Серверные слои | `backend` | Соблюдены границы контроллеров, Requests, Resources и Actions. |
| 8. Fluent Validation | `validation`, `validation-benchmark` | Ошибочный ввод сохраняет контракт, виртуальная выборка измерена. |
| 9. Enums | `enums`, `composer generate:types` при изменении | Реестр, переводы, форматы и значения согласованы. |
| 10. Локализация | `translations`, `php artisan translations:check --all` | Встроенные ключи, параметры и прямые переводы сверены. |
| 11. Translation Manager | `translation-manager` | Быстрый профиль проверяет права и публикацию. Полный сверяет указатель, прямое покрытие, историю, повторную публикацию и обновление действующей вкладки Vue. |
| 12. Дизайн-система | `design-system` | Границы, токены, иконки и общие компоненты используют текущую систему. |
| 13. Вакансия | `job-details` | PHPUnit проверяет HTTP-статусы, выдачу, метаданные и число запросов. Полный профиль добавляет Vitest и Chromium для зарплат, адаптивности, обычного и внешнего отклика, анкеты, избранного и жалобы. |
| 14. Редактор | `job-forms`, `job-form-validation` | PHPUnit проверяет сохранение и правила. Этап валидации отдельно подтверждает запросы вакансий и точность денежных полей. Полный этап редактора добавляет Vitest и Chromium, включая дополнительные места и правки копии. |
| 15. Публичный сайт | `public-pages`, `seo` | PHPUnit проверяет метаданные, `JobPosting`, сроки и XML карты сайта. Полный профиль открывает каталоги и вакансии в Chromium, читает JSON-LD на обычном маршруте и проверяет ссылку в `robots.txt`. |
| 16. Вход | `authentication` | Вход, регистрация, восстановление и права проверены. |
| 17. Соискатель | `candidate` | Быстрый профиль проверяет кабинет и настройки. Полный добавляет серверные и браузерные проверки приватности, версий резюме, откликов, собеседований и предложений. |
| 18. Резюме | `resumes` | Проверены версии, загрузка, доступ и приватность. |
| 19. Работодатель | `employer` | Компания, команда, контекст и кабинет проверены. |
| 20. Кандидаты | `candidate-search` | Фильтры и видимость проверены для предусмотренных аудиторий. |
| 21. ATS | `ats` | Этапы, переходы и права проверены на данных компании. |
| 22. Встречи | `interviews` | Календарь, действия со встречами и предложениями проверены. |
| 23. Сообщения | `messaging`, `notifications` | Проверены диалоги, вложения, ленты и чтение в обоих кабинетах. |
| 24. Администрирование | `admin` | Проверены маршрутные права, модерация и рабочие разделы администратора. |
| 25. Аналитика и отчёты | `analytics`, `reports` | Проверены источники метрик, экспорт и границы доступа. |
| 26. API | `api`, `jobboard:api:benchmark` | OpenAPI, TS, контракты и выборки проверены. |
| 27. Vue | `frontend`, `npm run check:bundle` | Сборка, типы, размер и граф загрузки подтверждены. |
| 28. Браузеры | `jobboard:check --gate=browser --gate=compatibility` | Chromium проходит основной набор, остальные движки и профили проходят smoke. |
| 29. Доступность | `accessibility` | Axe и клавиатура проверены в предусмотренных сценариях. |
| 30. Визуальный регресс | `visual` | Отличия эталонов просмотрены. Автоматического обновления эталонов нет. |
| 31. Фабрики и сидеры | `factories` | Новые тестовые записи, связи и повторяемость проверены. |
| 32. Анализ и финал | `final` | Полное качество, артефакты и отклонения отражены в реестре. |

### Дополнительные команды Artisan

Следующие короткие команды вызывают этапы того же каталога. Для каждой доступны `--quick`, `--full`, `--dry-run`, `--report=путь.json` и `--ci`. Например, `php artisan jobboard:security:check --quick --ci`. Условия запуска, побочные эффекты и отчёты совпадают с соответствующим этапом.

| Команды с общим префиксом `jobboard:` | Этап |
| --- | --- |
| `environment:check` | `environment` |
| `audit`, `audit:routes` | `audit` |
| `audit:architecture`, `architecture:check` | `backend` |
| `audit:database`, `database:check` | `database` |
| `audit:api`, `api:check` | `api` |
| `audit:security`, `security:check`, `storage:audit`, `permissions:check` | `security`, `storage`, `permissions` |
| `audit:translations`, `notifications:translations` | `translations` |
| `audit:enums`, `audit:dependencies` | `enums`, `dependencies` |
| `validation:check`, `validation:benchmark` | `validation`, `validation-benchmark` |
| `seo:check` | `seo` |
| `seo:sitemap` | `seo-sitemap`. Проверяет `robots.txt`, XML и ограничения выдачи. Полный профиль добавляет Chromium. |
| `seo:structured-data` | `seo-structured-data`. Проверяет JSON-LD вакансии, сроки и публичные поля. Полный профиль добавляет Chromium. |
| `seo:hreflang` | `seo-hreflang`. Проверяет адреса активных языков и `x-default` в HTML каталога. |
| `seo:canonical` | `seo-canonical`. Проверяет канонические URL вакансии и локализованного каталога. |
| `search:check`, `matching:check` | `candidate-search` |
| `recruitment:check` | `ats` |
| `messages:integrity`, `notifications:check` | `messaging`, `notifications` |
| `analytics:check`, `reports:check` | `analytics`, `reports` |
| `factories:check`, `seeders:check` | `factories` |
| `deploy:check`, `deploy:preflight`, `deploy:report` | `deployment`. Проверки исходников и локальной сборки. |
| `backup:check`, `backup:verify` | `backup`. Проверка политики и планировщика. |

`php artisan jobboard:api:benchmark --route=audience.public.jobs.show --iterations=100 --job-scale=2` принимает фактическое имя маршрута и от 1 до 200 повторов. Параметр `--job-scale` принимает `1` для 1 500 вакансий и 6 000 откликов и `2` для 3 000 вакансий и 12 000 откликов. По умолчанию используется `1`. Поддерживаются публичные `jobs.index`, `jobs.show`, `companies.index`, `companies.show` с префиксом `audience.public.`, и `audience.employer.notifications`, `audience.employer.notifications.read-all`. Новая SQLite и хранилище подготавливаются для каждого прогона. `--dry-run` показывает команду без записи, `--ci` включает неинтерактивный запуск. JSON в `test-results/execution/benchmark-*/measurement.json` содержит масштаб, размеры набора, HTTP, SQL, память, объём ответа и процентили. Неверный параметр даёт код `2`, отказ проверки даёт код `1`. [Методика](../performance.md) · [Стенд](../../tools/perf/README.md)

`php artisan translations:check --locale=lt` проверяет прямое покрытие выбранного языка. `--all` сверяет исходники и прямое покрытие всех активных локалей реестра. `--check-usage` дополнительно проверяет сгенерированный указатель. `translations:coverage --strict` возвращает ошибку для неполного покрытия. `translations:sync` и `translations:check --write-usage` обновляют только указатель исходников. Импорт и публикация выполняются существующими командами Translation Manager. [Работа с переводами](../translation-manager.md)

`php artisan geography:validate --country=LT --json` проверяет одну страну с откатом транзакции. `geography:import --country=LT --dry-run` вызывает то же действие и также откатывает транзакцию. Для выбора версии набора укажите `--path`. Без `--country` применяется существующий полный набор. Импорт без `--dry-run` пишет в базу, загруженную Laravel, поэтому его запускают только с проверенной конфигурацией. Отказ в проверке файлов, связей или выбора страны даёт ненулевой выход. [Справочник](../modules/geography.md#установка-и-обновление)

## Проверки качества и инструменты

```bash
composer jobboard:quick
composer jobboard:verify
php artisan jobboard:check --gate=api --gate=security --ci
php artisan jobboard:check --list
php artisan jobboard:execution:verify
php artisan jobboard:execution:report
git diff --check
```

`composer jobboard:verify` вызывает `jobboard:check --full --strict`. `composer jobboard:quick` вызывает `jobboard:check --quick`. Базовые `npm run quality` и `composer quality` используют тот же runner. Поддерживаются повторяемый `--gate`, `--list`, `--quick`, `--full`, `--strict`, `--ci`, `--dry-run`, `--report=путь.json`, `--stop-on-failure` и `--continue-on-failure`. По умолчанию независимые проверки продолжаются. Профиль полного прогона сначала собирает frontend и проверяет артефакты. Сборка, Storybook и браузерные проверки могут создать производные локальные файлы.

Код 0 означает успешное завершение выбранных проверок. Код 1 означает отказ проверки или проблему записи отчёта. Код 2 означает ошибку аргументов или выбора недоступного имени. Строгий и CI режимы возвращают ошибку для каждого обязательного результата, отличного от `passed`. JSON каждого завершённого этапа появляется атомарно. Отчёт каждой команды содержит её аргументы, время, длительность, код, статус, известное число ошибок и предупреждений и причину блокировки. В неизвестных полях сохраняется `null`. Вывод дочерних инструментов доступен в терминале, а сохранённые JSON-файлы содержат только диагностические метаданные. По умолчанию они размещаются в `test-results/execution/`. При прерывании `resume` и `report` показывают уже записанные результаты с пустым итоговым кодом прогона. [Правила проверок](../../GATES.md)

| Composer | Назначение |
| --- | --- |
| `check:environment`, `check:architecture`, `check:php`, `check:security`, `check:database`, `check:api` | Вызов соответствующей группы качества. |
| `check:validation`, `check:enums`, `check:translations`, `check:dependencies`, `check:performance` | Выбор одноимённой группы. |
| `check:tests`, `test` | Изолированный запуск PHPUnit. |
| `check` | Полный строгий запуск. |
| `fix:format`, `fix:refactor` | Явное изменение PHP через Pint или Rector. Перед применением просмотрите dry-run Rector. |
| `generate:types`, `generate:api` | Явное обновление сгенерированных Enum и HTTP-контрактов. Проверяйте diff и контрактные тесты. |

| npm | Назначение |
| --- | --- |
| `typecheck`, `lint`, `lint:styles`, `lint:i18n` | Типы Vue, ESLint, архитектура CSS и каталог переводов. |
| `check:components`, `check:tokens`, `check:icons`, `check:styles`, `check:design-system` | Наборы проверок существующей дизайн-системы и её архитектуры. |
| `check:bundle`, `analyze:bundle` | Проверка актуального манифеста Vite, графа загрузки и бюджетов. Анализ сначала собирает исходники. |
| `check:dependencies`, `check:performance`, `check` | Проверка зависимостей, производительности и полный строгий профиль. |
| `test:unit`, `test:component` | Выбор наборов Vitest. |
| `build`, `build-storybook` | Генерация ассетов Vite и статического Storybook. |
| `test:e2e`, `test:visual` | Браузерные проверки. Передавайте опции Playwright после `--`. |
| `test:a11y` | Отдельная фикстура для каждой спецификации аудита, клавиатуры и регрессий доступности. |

Для проверки импорта компонентов, границ Vue, деления на чанки и ленивой загрузки используются `check:components`, `check:architecture` и `check:bundle`. Поддерживаются проекты `chromium`, `firefox`, `webkit`, `desktop`, `tablet`, `mobile`, `android-chrome` и `ios-webkit`. При `JOBBOARD_BRANDED_BROWSERS=1` доступны `chrome` и `edge`. [Версии браузеров](../design-system/responsive-design.md#минимальные-версии-браузеров) По умолчанию `test:e2e` выбирает Chromium. Для отдельных файлов с отдельными фикстурами используйте `npm run test:e2e -- --isolate tests/e2e/geography.spec.js tests/e2e/public-job-discovery.spec.js`. Режим принимает пути и `--project`. Сценарий с меткой `@public-locale-sweep` получает свою базу, чтобы число запросов соседних тестов не влияло на квоты. Для отдельных запусков используйте уникальные `JOBBOARD_E2E_PORT` и `--output`. Локальный Firefox на macOS использует отдельное временное хранилище. CI устанавливает движки через `npm exec --no -- playwright install chromium firefox webkit`. Регрессионные эталоны обновляются вручную после просмотра разницы. GitHub Actions хранит JSON-отчёты качества и диагностические артефакты упавших проверок адаптивности в течение семи дней. SHA действий выбирается из проверенного релиза и обновляется вместе с проверкой его документации. [Playwright CLI](https://playwright.dev/docs/test-cli) · [Vitest](https://vitest.dev/) · [PHPStan](https://phpstan.org/) · [Rector](https://getrector.com/)

Узкие тематические имена из спецификации, которым соответствует зарегистрированный этап или существующий инструмент, приведены в таблице этапов. Покрытие каждого критерия подтверждается по журналу проверок. Проверка готовности к публикации работает локально. Операции публикации выполняются по отдельной процедуре, а копирование и восстановление из копий подчиняются политике проекта. [Развёртывание](../deployment.md) · [Политика работы с копиями](../backup-and-restore.md)

Отдельные проверки производительности поиска кандидатов, подбора и экспорта отчётов пока не имеют самостоятельного профиля измерений. Общий этап проверяет соответствующие функциональные сценарии, а API-бенчмарк принимает только перечисленные маршруты. Восстановление из резервной копии не входит в действующую политику.
