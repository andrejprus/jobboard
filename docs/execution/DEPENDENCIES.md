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
