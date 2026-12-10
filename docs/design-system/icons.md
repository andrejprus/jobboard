# Иконки Lucide

[Типизированный реестр](../../resources/js/components/icons/registry.ts) связывает смысловое имя с поимённым экспортом установленного `lucide-vue-next` 0.577.0. Тип `IconName` образуется из ключей реестра. [UiIcon](../../resources/js/components/icons/UiIcon.vue) принимает `name`, `size`, `label` и `strokeWidth`. Размеры `inline`, `button`, `navigation`, `primary` соответствуют 16, 18, 20 и 24 px. Эти же четыре числа допустимы в `size`. Цвет наследуется от текста или действия.

Обычная пиктограмма рядом с текстом декоративна и скрыта от вспомогательных технологий. Для самостоятельной значимой иконки передайте локализованный `label`. Для кнопки с иконкой дайте доступное название кнопке, а вложенная иконка остаётся декоративной.

```vue
<UiButton :to="{ name: 'candidate.jobs' }">
  <template #leading><UiIcon name="search" size="button" /></template>
  {{ findJobsLabel }}
</UiButton>
```

Для нового значения сначала найдите подходящий смысловой ключ. Если его нет, добавьте статический поимённый импорт в реестр и проверьте пиктограмму в Storybook и реальном действии. Используйте `UiIcon` во всех представлениях. Импорты из пакета размещаются только в реестре. Полный каталог, динамические загрузчики, эмодзи и внешние URL для интерфейсных значков не используются. Стандартные списки, флажки и радиокнопки используют встроенные индикаторы браузера. Логотип платформы, изображения пользователей и векторные графики представляют собственные данные. [Официальное руководство Lucide для Vue](https://lucide.dev/guide/vue)

## Соответствия

| Назначение | Ключ `UiIcon` | Экспорт Lucide |
| --- | --- | --- |
| Главная | `home` | `House` |
| Кабинет | `dashboard` | `LayoutDashboard` |
| Вакансии | `jobs` | `BriefcaseBusiness` |
| Поиск | `search` | `Search` |
| Расширенный поиск | `advanced-search` | `SlidersHorizontal` |
| Фильтры | `filters` | `Filter` |
| Кандидаты | `candidates` | `UsersRound` |
| Кандидат | `candidate` | `UserRound` |
| Поиск кандидата | `candidate-search` | `UserRoundSearch` |
| Компании | `companies` | `Building2` |
| Резюме | `resume` | `FileUser` |
| Документы | `documents` | `FileText` |
| Загрузить | `upload` | `Upload` |
| Скачать | `download` | `Download` |
| Вложение | `attachment` | `Paperclip` |
| Просмотреть | `view` | `Eye` |
| Скрыть | `hide` | `EyeOff` |
| Редактировать | `edit` | `Pencil` |
| Удалить | `delete` | `Trash2` |
| Архивировать | `archive` | `Archive` |
| Добавить | `add` | `Plus` |
| Закрыть или снять выбор | `close` | `X` |
| Подтвердить | `confirm` | `Check` |
| Успех | `success` | `CircleCheck` |
| Ошибка | `error` | `CircleX` |
| Предупреждение | `warning` | `TriangleAlert` |
| Информация | `info` | `Info` |
| Помощь | `help` | `CircleHelp` |
| Настройки | `settings` | `Settings` |
| Безопасность | `security` | `ShieldCheck` |
| Пароль | `password` | `LockKeyhole` |
| Избранное | `favorites` | `Bookmark` |
| Уведомления | `notifications` | `Bell` |
| Сообщения | `messages` | `MessageCircle` |
| Отправить | `send` | `Send` |
| Телефон | `phone` | `Phone` |
| Электронная почта | `email` | `Mail` |
| Местоположение | `location` | `MapPin` |
| Удалённая работа | `remote` | `Laptop` |
| Зарплата | `salary` | `Wallet` |
| Календарь | `calendar` | `CalendarDays` |
| Время | `time` | `Clock` |
| Образование | `education` | `GraduationCap` |
| Навыки | `skills` | `Wrench` |
| Портфолио | `portfolio` | `FolderOpen` |
| Аналитика | `analytics` | `ChartNoAxesCombined` |
| Статистика | `statistics` | `ChartColumn` |
| Собеседование | `interview` | `CalendarCheck` |
| Языки | `languages` | `Languages` |
| Сайт | `website` | `Globe` |
| Внешняя ссылка | `external` | `ExternalLink` |
| Копировать | `copy` | `Copy` |
| Поделиться | `share` | `Share2` |
| Сортировать | `sort` | `ArrowUpDown` |
| Обновить | `refresh` | `RefreshCw` |
| Дополнительные действия | `more` | `Ellipsis` |
| Мобильное меню | `menu` | `Menu` |
| Назад | `back` | `ArrowLeft` |
| Вперёд | `forward` | `ArrowRight` |
| Раскрыть | `expand` | `ChevronDown` |
| Свернуть | `collapse` | `ChevronUp` |
| Выйти | `logout` | `LogOut` |
| Войти | `login` | `LogIn` |
| Регистрация | `register` | `UserRoundPlus` |
| Перетаскивание | `drag` | `GripVertical` |
| Этапы найма | `ats` | `Kanban` |
| Задачи | `tasks` | `ListChecks` |
| Верификация | `verification` | `BadgeCheck` |
| Администрирование | `admin` | `ShieldCheck` |
| Мониторинг | `monitoring` | `Activity` |
| История | `history` | `History` |
| Резервные копии | `backup` | `DatabaseBackup` |

Дополнительные ключи `map`, боковой панели и шевронов используются в навигации и географическом каталоге. `trend-up` и `trend-down` показывают направление изменения показателя вместе с локализованным текстом.

## Проверки

Vitest сопоставляет ключи с точными экспортами установленного пакета и проверяет декоративный и значимый режимы SVG. Проверка архитектуры контролирует место и форму импорта, отсутствие Heroicons в lock-файле и отсутствие эмодзи в исходном тексте шаблонов. Для проверки удаления неиспользуемых модулей выполните `npm run analyze:bundle`, затем `node tools/architecture/icon-bundle.mjs`. Скрипт считает только модули, которые внесли код в выходные файлы.

Значок и логотип GitHub запрещены в интерфейсе JobBoard и в примерах компонентов. [Правило проекта](../../AGENTS.md#интерфейс-и-локализация)

[Семантика и доступность](accessibility.md) · [Реестр Lucide](https://lucide.dev/icons/)
