# Формы и валидация

Библиотека экспортируется через [forms/index.js](../../resources/js/components/forms/index.js). [FormField](../../resources/js/components/forms/FormField.vue) объединяет подпись, описание и сообщение об ошибке. По `id` и `name` связывает доступные имена с вложенным вводом. Основной слот получает `id` и `controlProps`. Слоты `label`, `description` и `error` позволяют задать содержимое в рамках того же контракта.

```vue
<FormField id="vacancy-title" name="title" :label="titleLabel" :error="errors.title" required>
  <FormInput v-model.trim="form.title" type="text" maxlength="150" />
</FormField>
```

| Потребность | Компонент и интерфейс |
| --- | --- |
| Текст и типовые поля | `FormInput`, `FormTextarea`, `FormEmailInput`, `FormPasswordInput`, `FormPhoneInput`, `FormNumberInput` принимают `v-model` и типовые HTML-атрибуты. `FormInput` поддерживает слоты `prefix` и `suffix`. |
| Выбор из каталога | `FormSelect`, `FormMultiSelect`, `FormCombobox`, `FormSkillsSelect`, `LocationSelector`, `FormLanguageSelect`. Передавайте доступные варианты с устойчивыми значениями. Combobox публикует `search`, `select`, `clear` и имеет слоты `option`, `empty`. |
| Переключение, даты и суммы | `FormCheckbox`, `FormRadioGroup`, `FormSwitch`, `FormDatePicker`, `FormDateRangePicker`, `FormTimePicker`, `FormCurrencyInput`, `FormSalaryRange`. Задайте ожидаемый тип данных и допустимый диапазон. |
| Файлы и rich text | `FormFileUpload` и `FormImageUpload` показывают выбор и отказ. `FormFileUpload` предоставляет событие `reject` и слот `file`. `FormRichTextEditor` предоставляет `v-model`, `format`, `content-error` и слот `toolbar`. |
| Пошаговая форма и ошибки | `FormStepper` принимает `steps`, `v-model`, `beforeChange` и слоты шага и действий. `FormErrorSummary` собирает отклонённые поля, а `FormError` показывает локальную ошибку. |

Укажите формат, минимумы и максимумы рядом с полем. Помечайте обязательные поля, сохраняйте ввод при сетевой ошибке и блокируйте повторную отправку на время запроса. Для серверных `422` сопоставьте ключи ошибок с полями и направьте фокус к первой ошибке либо к сводке. Отображайте состояние сохранения отдельным сообщением.

Файл, дата, сумма, ограничение справочника и rich text повторно проверяются сервером. В редактируемых формах отличайте `null`, отсутствие значения и пустой массив, когда их смысл различается. Иконки и ошибки у поля остаются понятными при навигации клавиатурой и экранным диктором.

Для назначения встречи и переноса используйте поля даты и времени. Браузер преобразует введённые локальные значения в момент события перед отправкой. Это правило также применяется к примерам форм в Storybook.

[Добавление FormRequest](../backend.md) · [Справочники](../localization.md) · [Доступность](accessibility.md)

## Выбор местоположения

[LocationSelector](../../resources/js/components/forms/LocationSelector.vue) принимает `v-model` с полями `country` (код), `region` и `city` (числовые ID). Событие `selection-change` передаёт объекты выбранных записей с подписями. `maxLevel` ограничивает показываемую глубину, `requiredLevel` совместно с `required` определяет обязательность, `locale` задаёт язык подписей, `scope` выбирает доступный пользователю API. Компонент восстанавливает выбранные записи отдельно от первой страницы результатов и очищает потомков при смене родителя.

Ошибки Laravel сохраняют точные пути вложенных полей. Используйте `validationErrors` для ответа 422 и передавайте в `FormErrorSummary` соответствие путей ID полей. Если для отдельного элемента ID отсутствует, сводка использует заданный ID родительской группы. [Серверные правила и локализация](../validation.md)
