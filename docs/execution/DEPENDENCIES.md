# Зависимости и назначение

Установленные версии на момент начала указаны в [исходном срезе](BASELINE.md). В этой части модернизации проектные зависимости не добавлялись, не обновлялись и не удалялись. В `composer.json` и `package.json` добавлены точки запуска. Lock-файлы для этой работы менять не потребовалось.

| Инструмент | Решение |
| --- | --- |
| Tailwind CSS, Sass Embedded, Lucide, компоненты проекта | Использовать действующий стек для реестра, вкладок и примеров. Bootstrap, Vuetify и дополнительные наборы иконок не требуются. |
| Vue Query, Pinia, Axios и Vue I18n | Оставить существующие контракты данных, состояния, переводов и клиента. У новой проверки отсутствует новый сетевой клиент. |
| Playwright, axe, Vitest, Storybook | Повторно использовать установленные инструменты для E2E, адаптивности, статических и визуальных проверок. |
| Laravel Fluent Validation, ArchTech Enums, Spatie и Scramble | Использовать действующие контракты и команды генерации. Для инспекции прямых ссылок контроллера повторно использован установленный PHP Parser. |
| MapLibre, FullCalendar, Reka UI, новые редакторы и уведомления | На этом этапе отсутствует проверенная потребность в новой зависимости. Оценивать при появлении конкретного сценария с подтверждённым ограничением действующих компонентов. |
| GitHub Actions | Checkout v7.0.1, setup-node v7.1.0 и setup-php 2.40.0 закреплены полными SHA. Проверена ветка setup-php с исправлением advisory. [Checkout](https://github.com/actions/checkout/releases/tag/v7.0.1) · [setup-node](https://github.com/actions/setup-node/releases/tag/v7.1.0) · [setup-php](https://github.com/shivammathur/setup-php/releases/tag/2.40.0) · [Advisory](https://github.com/shivammathur/setup-php/security/advisories/GHSA-pqwm-q9pv-ph8r) |

Сведения `npm ls` о лишних локальных пакетах относятся к диску. Это `sass`, `chokidar`, `@parcel/watcher`, его Darwin ARM64-вариант и `node-addon-api`. Проверка списка по lock завершилась успешно. Проверки Composer/npm не сообщили об уязвимостях. Composer отдельно сообщил о прекращении поддержки транзитивного инструмента разработки `symplify/rule-doc-generator-contracts`. [Результаты](TEST_RESULTS.md)

В повторном срезе приёмки уведомлений Composer вернул ненулевой статус для `CVE-2026-114508` и `CVE-2025-27515`. По `composer show --locked` и `php artisan --version` используется Laravel 13.46.0. В JSON аудита границы затронутых версий объединены через `|`. Опубликованные Laravel диапазоны указывают исправление в ветке 13 с 13.27.0 для первого уведомления и затронутые версии до 12.1.1 для второго. Общий gate сохраняет фактический статус `failed`. Обе записи остаются в автоматической проверке. `npm audit` завершился без замечаний. [CVE-2026-114508](https://github.com/laravel/framework/security/advisories/GHSA-5wcm-3v2w-8362) · [CVE-2025-27515](https://github.com/laravel/framework/security/advisories/GHSA-78fx-h6xr-vch4)

## Командный протокол

Для runner используются стандартные процессы Node.js, Symfony Process из Laravel и прежние правила инструментов. Composer и npm lock-файлы не менялись при реализации протокола. Workflow добавляет `actions/upload-artifact` v7.0.2, закреплённый на SHA релиза. Действие сохраняет JSON-метаданные качества на семь дней. [Релиз действия](https://github.com/actions/upload-artifact/releases/tag/v7.0.2) · [Команды](COMMANDS.md)

## Диапазоны исправлений и текущий аудит Composer

Для `archtechx/enums`, `spatie/laravel-translatable` и `spatie/laravel-translation-loader` манифест допускает только исправления в пределах установленной младшей ветки. `composer update --lock --no-install --no-scripts --no-plugins` обновил хеш манифеста. Список версий, транзитивные зависимости и источники загрузки в lock-файле совпадают с прежним срезом. Повторный аудит зависимостей с действующей политикой вернул код 0, список исключений пуст. Отчёт отмечает существующий заброшенный пакет разработки `symplify/rule-doc-generator-contracts`. [Команда Composer](https://getcomposer.org/doc/03-cli.md#update-u-upgrade) · [ArchTech](https://packagist.org/packages/archtechx/enums) · [Spatie Translatable](https://packagist.org/packages/spatie/laravel-translatable) · [Spatie Translation Loader](https://packagist.org/packages/spatie/laravel-translation-loader)
