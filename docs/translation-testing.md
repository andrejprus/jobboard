# Проверка переводов

`php artisan translations:check --json` запускает анализ каталогов и ссылок в PHP, Blade, Vue и TypeScript. `php artisan translations:coverage` сравнивает прямое покрытие файлов и опубликованного SQLite, а `php artisan translations:missing --locale=lt` перечисляет отсутствующие ключи. Кандидаты на ручную проверку включают динамические ключи, совпадение исходника и переводов и предположительно неиспользуемые строки.

Проверяйте перечисления командами `php artisan enums:check` и `composer enums:check`. Для Symfony и Vue проверяйте параметры, тип формата, текущую локаль и число. Unit и Feature тесты используют свежую SQLite. Браузерные проверки проходят через обычный кабинет администратора, с настоящими сессией, API и кешированием, а также проверяют узкий экран и axe. [Результаты](reports/translation-modernization.md)
