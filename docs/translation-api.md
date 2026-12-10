# API переводов

| Маршрут относительно `/api/v1` | Назначение |
| --- | --- |
| `GET /public/languages` | Активные языки, направление письма, код и название. Следующая страница указана в `Link`. |
| `GET /public/translations/{locale}` | С `groups[]` возвращает эффективный словарь и `group_revisions`. Запрос без групп сохраняет прежний контракт публикаций. |
| `GET /public/translations-manifest/{locale}` | Версии выбранных групп. `If-None-Match` возвращает `304` при неизменном представлении. |
| `GET /public/enums/{group}` | Стабильные публичные `value` и локализованные `label` из разрешённых групп. |
| `GET/PUT /admin/languages` с локалью при записи | Настройки языков, покрытие и цепочка fallback. |
| `PUT /admin/translation-grants/{user}` | Назначение локалей и областей переводчику или рецензенту. Требуется `translations.manage_settings`. |
| `GET /admin/translation-workspace` | Таблица редакций. Принимает `locale`, `q`, `group`, `domain`, `status`, `page`, `per_page`. |
| `GET /admin/translation-workspace/overview` | Покрытие по локалям, областям и статусам. |
| `GET /admin/translation-workspace/history` | История по `locale` и `key`. |
| `GET /admin/translation-workspace/enums[/{group}]` | Группы и разрешённые варианты с прямым покрытием. |
| `PUT /admin/translation-workspace/drafts` | Черновик с `expected_revision`. |
| `POST /admin/translation-workspace/{transition}` | `review`, `approve`, `reject`, `publish`, `restore` и `reset` по правам и состоянию. |
| `POST /admin/translation-workspace/bulk` | Атомарный переход для выбранных строк одного языка. |
| `POST /admin/translation-workspace/import` | JSON с объектом `entries`, языком и признаком `dry_run`. |
| `GET /admin/translation-workspace/export` | JSON выбранной локали по текущим публикациям и поставляемым значениям. |
| `POST /admin/translation-workspace/exchange/import` | `multipart/form-data` с полями `locale`, `format`, `file`, `dry_run`. |
| `GET /admin/translation-workspace/exchange/export` | Поток файла по `locale`, `format`, необязательной `group` и номеру `page`. |
| `GET /admin/translation-terminology/languages` | Языки для выбора с флагом `available_as_target`. |
| `GET/POST /admin/translation-terminology/glossary`, `PATCH/DELETE /admin/translation-terminology/glossary/{entry}` | Выдача и изменение терминов по языковым парам. |
| `POST /admin/translation-terminology/memory` | Поиск по `target_locale`, `source_text` и необязательной `domain`. Текст передаётся в теле запроса. |

Закрытые маршруты используют сессию, CSRF, ограничения частоты и предметные права. Ошибка конфликта редакции возвращает `409`, проверка формы возвращает `422`. `translations/{locale}` под `/admin` обслуживает прежний интерфейс снимков опубликованных строк и требует отдельного права владельца. [OpenAPI](api-contracts/openapi.json) · [Рабочий процесс](translation-workflow.md)
