# API переводов

| Маршрут относительно `/api/v1` | Назначение |
| --- | --- |
| `GET /public/languages` | Активные языки, направление письма, код и название. Следующая страница указана в `Link`. |
| `GET /public/translations/{locale}` | С `groups[]` возвращает эффективный словарь и `group_revisions`. Необязательная карта `plural_locales` указывает грамматическую локаль унаследованных сообщений с формами. Запрос без групп сохраняет прежний контракт публикаций. |
| `GET /public/translations-manifest/{locale}` | Версии выбранных групп. `If-None-Match` возвращает `304` при неизменном представлении. |
| `GET /public/enums/{group}` | Стабильные публичные `value` и локализованные `label` из разрешённых групп. |
| `GET/PUT /admin/languages` с локалью при записи | Настройки языков, покрытие и цепочка fallback. |
| `PUT /admin/translation-grants/{user}` | Назначение локалей и областей переводчику или рецензенту. Требуется `translations.manage_settings`. |
| `GET /admin/translation-workspace` | Таблица редакций. Принимает `locale`, `q`, `group`, `domain`, `status`, `page`, `per_page`. |
| `GET /admin/translation-workspace/overview` | Покрытие по локалям, областям и статусам. |
| `GET /admin/translation-workspace/audit` | Прямое покрытие, устаревшие ключи, недавние публикации и кандидаты на ручную проверку для `locale` и необязательной `domain`. Подчиняется назначенной области переводчика. |
| `GET /admin/translation-workspace/history` | История по `locale` и `key`. |
| `GET /admin/translation-workspace/enums[/{group}]` | Группы и разрешённые варианты с прямым покрытием. |
| `GET /admin/translation-workspace/dictionaries` | Доступные локали и поддерживаемые справочники для области `dictionaries`. |
| `GET /admin/translation-workspace/dictionaries/{kind}` | Страница записей и их полей для `locale`, необязательного `q` и `page`. |
| `GET /admin/translation-workspace/dictionaries/{kind}/{entry}/{field}/history` | История поля по `locale` и `page`. |
| `PUT /admin/translation-workspace/dictionaries/{kind}/{entry}/{field}` | Черновик с `locale`, `text`, `expected_revision` и необязательным `comment`. |
| `POST /admin/translation-workspace/dictionaries/{kind}/{entry}/{field}/{transition}` | Ревью, одобрение, отклонение, публикация или восстановление версии. |
| `PUT /admin/translation-workspace/drafts` | Черновик с `expected_revision`. |
| `POST /admin/translation-workspace/{transition}` | `review`, `approve`, `reject`, `publish`, `restore` и `reset` по правам и состоянию. |
| `POST /admin/translation-workspace/bulk` | Атомарный переход для выбранных строк одного языка. |
| `POST /admin/translation-workspace/import` | JSON с объектом `entries`, языком и признаком `dry_run`. |
| `GET /admin/translation-workspace/export` | JSON выбранной локали по текущим публикациям и поставляемым значениям. |
| `POST /admin/translation-workspace/exchange/import` | `multipart/form-data` с полями `locale`, `format`, `file`, `dry_run`. Для CSV можно передать пару `key_column`, `text_column` с точными заголовками. |
| `GET /admin/translation-workspace/exchange/export` | Поток файла по `locale`, `format`, необязательной `group` и номеру `page`. |
| `GET /admin/translation-workspace/machine/providers` | Доступность провайдеров, размер порций и требование ревью. |
| `GET /admin/translation-workspace/machine/tasks[/{task}]` | Собственные задания и сохранённый прогресс. Для списка доступны `locale` и `page`. |
| `POST /admin/translation-workspace/machine/preview` | Предпросмотр по локали, провайдеру, типу выборки и области. Создаёт задание со статусом `preview` и возвращает `201`. |
| `POST /admin/translation-workspace/machine/tasks/{task}/{action}` | `confirm`, `process`, `pause`, `resume`, `retry`. Обработка выполняет одну порцию и записывает перевод для ревью. |
| `GET/PUT/DELETE /admin/translation-workspace/provider-settings/deepl` | Метаданные, замена или удаление настройки DeepL. `PUT` принимает `enabled` и необязательный `password` только на запись. |
| `POST /admin/translation-workspace/provider-settings/deepl/restore-environment` | Возвращает управление настройке окружения и удаляет хранимое переопределение. |
| `GET /admin/content/{slug}/{locale}/revisions` | Закрытая постраничная история управляемого контента и правовых страниц. |
| `PUT /admin/content/{slug}/{locale}/draft` | Сохраняет черновик с `expected_revision`. Возвращает новую редакцию и `201`. |
| `POST /admin/content/{slug}/{locale}/revisions/{transition}` | Применяет переход с ожиданием указанной редакции. Для возврата предыдущего текста используется `restore_revision`. |
| `GET /admin/translation-terminology/languages` | Языки для выбора с флагом `available_as_target`. |
| `GET/POST /admin/translation-terminology/glossary`, `PATCH/DELETE /admin/translation-terminology/glossary/{entry}` | Выдача и изменение терминов по языковым парам. |
| `POST /admin/translation-terminology/memory` | Поиск по `target_locale`, `source_text` и необязательной `domain`. При `include_similar: true` строки включают `match` и `score`. Текст передаётся в теле запроса. |

Закрытые маршруты используют сессию, CSRF, ограничения частоты и предметные права. Ошибка конфликта редакции возвращает `409`, проверка формы возвращает `422`. `translations/{locale}` под `/admin` обслуживает прежний интерфейс снимков опубликованных строк и требует отдельного права владельца. Строки рабочего пространства включают язык и хеш исходника, формат, пространство имён, относительные положения обнаруженных ссылок и признак достоверности ссылки. Оболочка и машинные значения сохраняются. [OpenAPI](api-contracts/openapi.json) · [Рабочий процесс](translation-workflow.md)
