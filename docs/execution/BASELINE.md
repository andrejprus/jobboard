# Исходное состояние 10 декабря 2026 года

Срез рабочего дерева `main` на `80bc98b`. На момент запуска расхождение с локальным `origin/main` отсутствовало. В индексе уже было 578 путей с изменениями, в рабочем diff — 151, включая пересечения. Эти числа описывают рабочее дерево и не служат счётчиком работы этапа. Существующие изменения сохранены. Окружение проверено через Git, PHP, Composer, npm, Vite, `artisan about`, `route:list`, `migrate:status` и фактические версии в lock-файлах.

| Слой | Измеренное состояние |
| --- | --- |
| ОС и инструменты | macOS 27.3, Darwin 27.3.0, arm64, PHP 8.6.0, Composer 2.11.3, Node 26.14.0, npm 12.2.3 |
| Laravel и хранение | Laravel 13.46.0, SQLite 3.45.2, среда `local`, локальные кеш, сеанс и очередь на БД, Sanctum 4.5.0 |
| Интерфейс | Vue 3.5.47, Vue Router 5.6.1, Vite 8.4.2, Pinia 4.1.0, Vue Query 5.108.7, Axios через `resources/js/services/api.js` |
| Дизайн | Tailwind CSS 4.3.5, Sass Embedded 1.109.0, компоненты проекта, Storybook 11.0.3, Lucide 1.0.0 |
| Локализация | Vue I18n 11.4.27, Spatie Translation Loader 2.8.3, Spatie Translatable 6.15.0, Translation Manager, 12 активных языков |
| Валидация и проверка | Laravel Fluent Validation 1.54.0, archtechx/enums 1.1.2, Larastan 3.16.0, PHPStan 2.4.0, Rector 2.9.4, Pint 1.32.3, Vitest 5.1.2, Playwright 1.65.2, axe 4.14.1 |
| Входы и ассеты | `vite.config.js` использует `resources/js/app.js`, `resources/css/app.css`, `resources/scss/app.scss`. В `resources/views` пять PHP-шаблонов. Рабочие и публичные страницы разрешаются через маршруты Vue и Laravel. Инвентарь `public/` зависит от собранной версии. |
| Инструкции | Внутренних `AGENTS.md` в исходных каталогах при обходе Git дерева не обнаружено. Корневые правила прочитаны до реализации. |

## Инвентарь среза

Приоритетны фактические классы приложения и текущие реестры. Значения ниже измеряют файлы соответствующих технических каталогов в рабочем срезе. Маршрутной записью считается и зарегистрированное перенаправление.

| Единица | Количество |
| --- | ---: |
| Model, Controller, Action, Form Request | 40, 81, 132, 183 |
| Rule, Resource, Policy, файл Enum | 38, 184, 4, 96 |
| Service, Query | 72, 68 |
| Миграция, Seeder, Factory | 68, 8, 31 |
| Маршруты Laravel, API, записи Vue Router | 389, 375, 103 |
| Общие Vue SFC, страницы модулей, Vue layouts | 132, 74, 8 |
| Composable верхнего уровня | 6 |
| PHP-шаблоны, CSS-файлы, SCSS-файлы | 5, 5, 12 |
| Файлы PHP Feature, PHP Unit, JS, E2E | 149, 8, 35, 50 |

Более точное описание текущих записей находится в [маршрутах](ROUTE_MATRIX.md), [компонентах](COMPONENT_REGISTRY.md) и [API](API_REGISTRY.md). Покрытие ключей и перечислений вынесено в [локализацию](TRANSLATION_COVERAGE.md). Проверка в режиме чтения показала 68 применённых миграций, без ожидающих миграций.

## Исходные проверки

- Штатные PHPUnit и Vitest, статический анализ Laravel, Rector в режиме dry-run, проверка платформы по lock и production-сборка прошли. `composer validate --strict` сообщает о предупреждениях из-за точных ограничений. Целевой контроль Pint прошёл для обновлённого инструмента. Полный `pint --test` выявил исходные отклонения.
- Локальный `npm ls --depth=0` сообщил о лишних файлах установленных пакетов. Проверка того же уровня только по lock-файлу не выявила расхождений. [Зависимости](DEPENDENCIES.md)
- Начальная сборка сделана в отдельный каталог артефактов. Измерение файлов manifest Node `gzipSync`, одинаковый алгоритм до и после. JS 298 868 Б и 105 135 Б gzip, Tailwind CSS 88 386 Б и 17 177 Б gzip, Sass CSS 46 451 Б и 7 740 Б gzip. Полная таблица сравнения приведена в [итогах](FINAL_REPORT.md).
- Исходные E2E-эталоны остаются в штатных каталогах проекта. Для текущего этапа сняты контрольные скриншоты после изменений. Сопоставимые новые снимки до правок, метрики реальных посещений, задержки всех маршрутов и сравнение SQL до и после не измерялись.

## Исходный срез команд §145–194

На 10 декабря 2026 года ветка `main` синхронизирована с `origin/main`, базовый коммит `a3194b8`. `git status --porcelain=v1 -z` показал 274 записи рабочего состояния, а `git diff --stat` и `git diff --cached --stat` подтвердили ранее существовавшие изменения приложения и документации. Оба `git diff --check` завершились успешно.

macOS 27.3 (26C60), PHP CLI 8.6.0, Composer 2.11.3, Node 26.14.0, npm 12.2.3 и Git 2.54.0 подтверждены установленными командами. `sqlite3` CLI сообщил 3.54.0, а PDO SQLite — 3.45.2. Laravel сообщил 13.46.0. В `node_modules` установлены Vue 3.5.47, Vite 8.4.2, Tailwind CSS 4.3.5, Sass Embedded 1.109.0, Playwright 1.65.2 и Lucide 1.0.0. Наличие `pdo_sqlite`, `sqlite3`, `intl`, `zip`, `mbstring`, `dom` и `fileinfo` проверено через `php -m`. Требования Composer по lock-файлу прошли. Строгий `composer validate` предупредил о точных версиях ArchTech Enums и двух пакетов Spatie. В рабочей SQLite три последние миграции имеют статус `Pending`.

На входе уже существовали `quality.mjs` с двенадцатью группами, манифест маршрутов, `composer validation:check`, `enums:discover/sync/check`, `translations:scan/coverage/import/export`, `translations:check` и `translations:sync` как псевдонимы, а также `geography:update` с dry-run. Playwright создавал отдельную SQLite на спецификацию. `jobboard:check` и `jobboard:execution:*` отсутствовали в `artisan list`. Исходные результаты полной регрессии относятся к предыдущей [приёмке](TEST_RESULTS.md#приёмка-ленты-работодателя).
