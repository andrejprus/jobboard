# Общие компоненты

В [экспортах библиотеки](../../resources/js/components/ui/index.js) перечислены доступные компоненты. Сначала ищите то, что уже реализовано. Предметные элементы, такие как карточка кандидата или шага найма, используют базовые компоненты и остаются в своём модуле.

| Задача | Компоненты |
| --- | --- |
| Действия и ссылки | `UiButton`, `UiIconButton`, `UiLink`, `UiDropdown`, `UiDropdownItem`, `UiCommandPalette` |
| Компоновка и текст | `UiContainer`, `UiStack`, `UiGrid`, `UiHeading`, `UiText`, `UiDivider`, `UiCard` |
| Изображения и метки | `UiIcon`, `UiImage`, `UiAvatar`, `UiBadge`, `UiStatusBadge` |
| Обратная связь | `UiAlert`, `UiToast`, `UiSkeleton`, `UiSpinner`, `UiEmptyState`, `UiErrorState`, `UiProgress` |
| Переключение разделов | `UiAccordion`, `UiTabs`, `UiBreadcrumbs`, `UiPagination` |
| Слои поверх страницы | `UiModal`, `UiConfirmDialog`, `UiDrawer`, `UiSheet`, `UiPopover`, `UiTooltip` |
| Данные и рабочие инструменты | `UiDataTable`, `UiStatCard`, `UiChart`, `UiTimeline`, `UiCalendar`, `UiKanbanBoard` |

## Контракты часто используемых компонентов

| Компонент | Props и модель | События и слоты |
| --- | --- | --- |
| [UiButton](../../resources/js/components/ui/UiButton.vue) | `variant`, `size`, `type`, `loading`, `disabled`, `to` или `href` | `click`, основной слот и `leading` / `trailing` |
| [UiModal](../../resources/js/components/ui/UiModal.vue) | `v-model:open`, `title`, `description`, `size`, `busy`, параметры закрытия | `update:open`, `close`, слоты `header`, основной, `footer`. Основной и `footer` получают `close`. |
| [UiTabs](../../resources/js/components/ui/UiTabs.vue) | `items`, `v-model`, `orientation`, `activation`, `disabled` | `update:modelValue`, `change`, `tab`, `panel`, слот с ID выбранной вкладки |
| [UiDataTable](../../resources/js/components/ui/UiDataTable.vue) | Свойства [DataTable](../../resources/js/components/tables/DataTable.vue), в том числе столбцы, строки, загрузка и пагинация | `sort`, `update:page`, `retry` и передаваемые в таблицу слоты |
| [UiCalendar](../../resources/js/components/ui/UiCalendar.vue) | `v-model`, `events`, `min`, `max`, `locale`, `weekStart`, `readonly` | `update:modelValue`, `change`, `month-change`, `event-click`, слоты `day` и `event` |
| [UiKanbanBoard](../../resources/js/components/ui/UiKanbanBoard.vue) | `columns`, `canMove`, `movable`, `draggable`, `readonly`, `loading` | `move`, слоты `column-title`, `empty` и `card` |
| [UiToast](../../resources/js/components/ui/UiToast.vue) | `v-model:open`, `duration`, `dismissible` | `dismiss`, `update:open`, передаваемые слоты сообщения |

Подробные свойства, значения по умолчанию и сигнатуры определяются `defineProps`, `defineModel`, `defineEmits` и слотами исходника. Используйте [отдельное руководство по формам](forms.md) для полей.

## Расширение библиотеки

1. Проверьте существующие stories и соответствующие реализации в модулях. Начните со стабильного общеупотребительного API, задайте размеры и состояния через props, меняйте содержимое через слоты.
2. Используйте семантические токены, выносите пользовательские строки в словарь. Компонент получает данные и отдаёт события, а HTTP, правила доступа и переходы статусов остаются у родительского модуля.
3. Экспортируйте компонент из `index.js`, добавьте story в `stories/ui/` либо `stories/forms/`. Продемонстрируйте применимые варианты, размеры, состояния загрузки, ошибки и пустые данные. Добавьте пример длинной переведённой строки и узкой ширины. Для события покажите способ использования, для слотов — самостоятельный пример.
4. Проверьте клавиатуру, видимость фокуса и доступное имя. Запустите адресные Vitest и проверку Storybook. [Тестирование](../testing.md)
