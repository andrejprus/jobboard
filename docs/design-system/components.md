# Общие компоненты

Общие компоненты сгруппированы по назначению в `components/ui`, `forms`, `navigation`, `feedback`, `data-display`, `overlays`, `icons`, `charts` и `tables`. Действующая точка входа `components/ui/index.js` экспортирует базовую библиотеку из этих каталогов. [Клиентская структура](../frontend.md)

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

`UiTimeline` выводит упорядоченный список. В основной слот передаются `item` и `index`, чтобы карточка могла использовать данные и действия навигации по списку. Слот `marker` задаёт маркер, который исключён из дерева доступности. [История работы соискателя](../modules/candidate.md#история-работы)

## Контракты часто используемых компонентов

| Компонент | Props и модель | События и слоты |
| --- | --- | --- |
| [UiButton](../../resources/js/components/ui/UiButton.vue) | `variant`, `size`, `type`, `loading`, `disabled`, `to` или `href` | `click`, основной слот и `leading` / `trailing` |
| [UiModal](../../resources/js/components/overlays/UiModal.vue) | `v-model:open`, `title`, `description`, `size`, `busy`, параметры закрытия | `update:open`, `close`, слоты `header`, основной, `footer`. Основной и `footer` получают `close`. |
| [UiTabs](../../resources/js/components/navigation/UiTabs.vue) | `items`, `v-model`, `orientation`, `activation`, `disabled` | `update:modelValue`, `change`, `tab`, `panel`, слот с ID выбранной вкладки |
| [UiDataTable](../../resources/js/components/tables/UiDataTable.vue) | `columns`, `rows`, `caption`, `rowKey`, `sort`, `page`, `lastPage`, `total`, `loading`, `disabled`, `error` | `sort`, `update:page`, `retry`. Слоты `cell-<ключ>` получают `row` и `value`, `error` получает `message`, `retry` и `disabled`. Доступны `loading` и `empty`. |
| [UiStatCard](../../resources/js/components/charts/UiStatCard.vue) | `label`, `value`, `icon`, `trend`, `hint`, `loading` | Слоты `label`, `value` с исходным и отформатированным значениями, `trend`, `hint` и `loading`. Иконка из общего реестра дополняет подпись карточки. |
| [UiChart](../../resources/js/components/charts/UiChart.vue) | `title`, `description`, `data`, `valueLabel`, `labelLabel`, `format`, `showTable`, `loading` | Слоты `description`, `loading` и `empty`. Числовые данные графика также доступны в таблице. |
| [UiTooltip](../../resources/js/components/overlays/UiTooltip.vue) | `text`, `label`, `placement`, `disabled` | Основной слот получает `attrs` для связи инициатора с подсказкой. Слот `content` задаёт содержимое. |
| [UiDropdown](../../resources/js/components/overlays/UiDropdown.vue) | `v-model:open`, `items`, `placement`, `disabled`, `readonly` | `update:open` и `select`. Слот `trigger` получает атрибуты, основной слот получает `select`, `close` и `disabled`. |
| [UiProgress](../../resources/js/components/feedback/UiProgress.vue) | `value`, `max`, `label`, `showValue`, `size`, `variant` | Слот `label`. Без конечного числа значение не определено. Нулевое значение отображается как 0 %. |
| [UiCalendar](../../resources/js/components/data-display/UiCalendar.vue) | `v-model`, `events`, `min`, `max`, `locale`, `weekStart`, `readonly` | `update:modelValue`, `change`, `month-change`, `event-click`, слоты `day` и `event` |
| [UiKanbanBoard](../../resources/js/components/data-display/UiKanbanBoard.vue) | `columns`, `canMove`, `movable`, `draggable`, `readonly`, `loading` | `move`, слоты `column-title`, `empty` и `card` |
| [UiToast](../../resources/js/components/feedback/UiToast.vue) | `v-model:open`, `duration`, `dismissible` | `dismiss`, `update:open`, передаваемые слоты сообщения |

Подробные свойства, значения по умолчанию и сигнатуры определяются `defineProps`, `defineModel`, `defineEmits` и слотами исходника. Используйте [отдельное руководство по формам](forms.md) для полей.

Настраивайте только состояния, которые имеют смысл для конкретного элемента. У кнопки `disabled` и `loading` ограничивают действие, у таблицы они блокируют сортировку и смену страницы. В контролируемом меню `readonly` и `disabled` блокируют выбор, в том числе через функцию выбора пользовательского слота. Статические текстовые и компоновочные элементы используют параметры семантики и внешнего вида.

Подготовку строк, вычисление показателей и обработку сортировки выполняет модуль страницы. Используйте канонические экспорты для таблиц, статистики и графиков. Для статуса передавайте устойчивый код в `status` и локализованную подпись в `label`. Это сохраняет единые визуальные и текстовые обозначения. [Истории компонентов](../../stories/ui)

## Расширение библиотеки

1. Проверьте существующие stories и соответствующие реализации в модулях. Начните со стабильного общеупотребительного API, задайте размеры и состояния через props, меняйте содержимое через слоты.
2. Используйте семантические токены, выносите пользовательские строки в словарь. Компонент получает данные и отдаёт события, а HTTP, правила доступа и переходы статусов остаются у родительского модуля.
3. Экспортируйте компонент из `index.js`, добавьте story в `stories/ui/` либо `stories/forms/`. Продемонстрируйте применимые варианты, размеры, состояния загрузки, ошибки и пустые данные. Добавьте пример длинной переведённой строки и узкой ширины. Для события покажите способ использования, для слотов — самостоятельный пример.
4. Проверьте клавиатуру, видимость фокуса и доступное имя. Запустите адресные Vitest и проверку Storybook. [Тестирование](../testing.md)

## Поверхности и действия

Используйте `UiButton` для действий и `UiIconButton` для действий с одной пиктограммой. Задайте подходящий `variant` и `size`, а для отправки формы передайте `type="submit"`. Для конкретного маршрута используйте свойство `to`. Для действия с доступным состоянием нажатия передайте `aria-pressed` и выберите вариант по состоянию. Раскладка вокруг кнопки может задавать её положение в строке или сетке.

Используйте `UiCard` для карточки с телом, заголовком и нижними действиями. Класс `ui-surface` применяет те же фон, рамку и скругление к элементу со своей семантикой и раскладкой. Например, форма фильтров остаётся `form`, а сводка показателей — `dl`. Назначайте отступ содержимому по общей шкале. Рабочие панели наследуют оформление той же поверхности. [Стили примитивов](../../resources/scss/components/_primitives.scss) · [Шкала отступов](spacing.md)

Передавайте в `UiAlert` видимый текст и семантический вариант. Свойство `announce` объявляет ошибку как `alert`, остальные сообщения как `status`. Для закрытия внутри области уведомлений `FlashNotice` использует слот `dismiss` с именованной кнопкой и пиктограммой. `OperationNotice` использует те же текст, пиктограммы и визуальные состояния. В узком контейнере кнопка может перейти на следующую строку, оставляя место для длинного перевода. [Цвета и состояния](colors.md)

## Карточка вакансии

Для подбора и просмотра вакансий используйте `JobCard.vue` через `JobList.vue`. Список получает состояние избранного и откликов для видимых карточек и обрабатывает подтверждённые изменения. Карточка отвечает за параметры вакансии и доступные действия. Она использует `UiAvatar`, `UiBadge`, `UiStatusBadge`, `UiHeading` и общие кнопки. Дополнительный слот используется для быстрого просмотра из поисковой выдачи. [Поля и сценарии](../modules/job-search.md#карточка-вакансии)

В Storybook раздел «Вакансии / Карточка» содержит открытую вакансию, отправленный отклик, узкий мобильный вариант и запись без указанной оплаты. Клавиатурный пример проверяет изменение состояния закладки и ссылку на форму отклика.

## Компактные кабинеты и длинные списки

Для списка используйте `UiPagination`. Параметр `compact` показывает предыдущую и следующую страницы и текущее положение. Компонент сам локализует подписи. `CandidatePagination` и `WorkspacePagination` сохраняют интерфейсы существующих экранов.

`UiDataTable` переносит заголовки столбцов и подписи кнопок действий по границам слов. Когда содержимое превосходит ширину таблицы, область горизонтальной прокрутки получает фокус. Длинные значения в ячейках могут переноситься внутри слова. `UiKanbanBoard` объявляет название прокручиваемой области и позволяет прокручивать её стрелками. Проверяйте видимость фокуса и отсутствие горизонтальной прокрутки страницы при ширине 320 пикселей. Для авторских подписей сохраняйте локализованные свойства компонентов. [Покрытие браузером](../testing.md#сквозной-аудит-интерфейса)
