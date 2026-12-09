# Цвета и состояния

[Светлая тема](../../resources/css/themes/light.css) задаёт значения `--ui-color-*` для `:root` и `[data-theme='light']`. [Tailwind](../../resources/css/tailwind.css) связывает тему с семантическими классами, например `bg-canvas`, `bg-surface`, `text-strong`, `text-secondary`, `border-line` и `text-danger`.

| Роль | Токен | Значение |
| --- | --- | --- |
| Основное действие | `primary`, `primary-hover`, `primary-active` | `#2563EB`, `#1D4ED8`, `#1E40AF` |
| Текст на основном действии | `on-primary` | `#FFFFFF` |
| Холст, карточка, приглушённый фон | `canvas`, `surface`, `surface-muted` | `#F8FAFC`, `#FFFFFF`, `#F1F5F9` |
| Основной, дополнительный и приглушённый текст | `text`, `text-secondary`, `text-muted` | `#0F172A`, `#475569`, `#58697E` |
| Разделитель, граница поля, фокус | `border`, `input-border`, `focus` | `#E2E8F0`, `#728297`, `#2563EB` |
| Успех | `success`, `success-bg` | `#166534`, `#DCFCE7` |
| Предупреждение | `warning`, `warning-bg` | `#9A4107`, `#FEF3C7` |
| Ошибка | `danger`, `danger-bg` | `#B91C1C`, `#FEE2E2` |
| Информация | `info`, `info-bg` | `#1D4ED8`, `#DBEAFE` |

Повторно используйте семантическую пару переднего и заднего плана. Статус сопровождается текстом и при необходимости иконкой. Для фокуса используйте отдельный токен. Проверяйте контраст фактических пар, включая активную кнопку, текст ошибки и границы обязательного контрола. Для WCAG 2.2 AA ориентиры составляют 4,5:1 для обычного текста и 3:1 для крупного текста и проверяемых нетекстовых элементов. [Текстовый контраст](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html) · [Нетекстовый контраст](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html)
