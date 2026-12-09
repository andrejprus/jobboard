# Интерфейс HTTP API

[routes/api.php](../routes/api.php) связывает общие и совместимые URL с версиями аудиторий. Для новой возможности используйте адрес `/api/v1/` соответствующей аудитории. SPA работает на том же origin и обращается через общий клиент. Перед входом и другими гостевыми записями на аккаунт клиент получает cookie CSRF у `/sanctum/csrf-cookie`.

| Группа | Операции | Исходники |
| --- | --- | --- |
| `/api/v1` | `countries`, `countries/{country}/regions`, `countries/{country}/cities`, `regions/{region}/cities`, `cities/{city}`, `locations/search` | [География](modules/geography.md) |
| `/api/v1/public` | `jobs`, `companies`, доступные публичные профили, `references/{kind}`, `languages`, `translations/{locale}`, `content/{slug}` | [public.php](../routes/api/v1/audience/public.php) |
| `/api/v1/account` | `register/candidate`, `register/employer`, `login`, `forgot-password`, `reset-password`, `verification/send`, `sessions` | [account.php](../routes/api/v1/account.php) |
| `/api/v1/candidate` | `profile`, `preferences`, `resumes`, `applications`, `interviews`, `recommendations`, `favorites`, `saved-searches`, `privacy`, `notifications` | [candidate.php](../routes/api/v1/audience/candidate.php) · [редактор предпочтений](../routes/api/v1/audience/candidate-preferences.php) · [расширения резюме](../routes/api/v1/audience/candidate-resume-extensions.php) |
| `/api/v1/employer` | `company`, `companies`, `team`, `jobs`, `job-form`, `applications`, `pipeline`, `candidate-search`, `interviews`, `tasks`, `talent-pool`, `scorecards`, `analytics`, `reports` | [employer.php](../routes/api/v1/audience/employer.php) · [job-form.php](../routes/api/v1/audience/job-form.php) |
| Оба рабочих кабинета | Участники чата получают список, историю, действия и вложения по `messages`. Создание диалога доступно работодателю. | [chat.php](../routes/api/v1/audience/chat.php) · [основные маршруты](../routes/api.php) |
| `/api/v1/admin` | `dashboard`, каталоги, `geography`, `moderation`, `references`, `translations`, `monitoring`, `security`, `audit-log`, `backup` | [admin.php](../routes/api/v1/audience/admin.php) |

## Ответы, ошибки и вложения

- Одиночные ресурсы обычно возвращают `data`. В списках смотрите `meta` и, где они предусмотрены, `links`. История чата использует ограниченные страницы с курсором, а отдельные операции возвращают `204` без тела. Следуйте конкретному контракту маршрута.
- Валидация Laravel возвращает `422` и `errors`, где ключ соответствует полю, включая вложенные поля. `401` означает отсутствие действующей аутентификации. `403` означает отказ в разрешении. Маршрут может вернуть `404` для недоступного объекта. `409` используется в том числе при конфликте версий черновика. `419` означает недействительный CSRF-контекст, `429` — ограничение частоты.
- Используйте `multipart/form-data` для загрузки файла. Axios устанавливает границу multipart автоматически. Для приватного скачивания и форматов отчётов обрабатывайте бинарный ответ. Серверное имя файла и политика доступа приходят с авторизованного маршрута.
- Заголовок `Accept-Language` задаёт предпочтение из числа активных локалей, `Content-Language` сообщает выбранный язык. [Локализация](localization.md)
- Работодатель передаёт `company_id` при выборе конкретного контекста. Контекст вычисляется на сервере из владения и действующего членства. Ссылки на чужие сущности не расширяют область доступа. [Команды](modules/company-teams.md)
- При создании и переносе интервью передавайте `starts_at` и `ends_at` в ISO 8601. Сервер сохраняет момент события в UTC и отдаёт ISO 8601. Браузер отображает локальные дату и время. В действующих формах нет отдельного поля для часового пояса. [Правило проекта](../AGENTS.md)

## Изменить контракт

Получите текущую таблицу маршрутов в PHP 8.6. Добавьте FormRequest и Resource в соответствующие каталоги, зафиксируйте прежние обязательные поля, типы и коды состояния. Для новой версии задокументируйте отличие и способ миграции клиента. Проверьте позитивный запрос и доступ другим пользователем, неизвестный ID и ошибку ввода. Проверяйте отсутствие приватных полей отдельно.

```bash
php artisan route:list --path=api/v1
php vendor/bin/phpunit tests/Feature
```

[Разработка backend](backend.md) · [Договорённости миграции](migration/test-contract.md) · [Тестирование](testing.md)

[Валидация HTTP-входа и локализованные ответы 422](validation.md)
