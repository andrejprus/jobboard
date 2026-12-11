import { defineAsyncComponent, defineComponent, h, type PropType } from 'vue';
import { iconSizeRole, type IconSize } from './sizes';

// The connection banner and its controls stay usable before the routed page has loaded its icons.
const placeholder = defineComponent({
    inheritAttrs: false,
    props: { size: { type: [String, Number] as PropType<IconSize>, default: 'inline' } },
    setup: (props) => () => h('span', {
        class: 'ui-icon inline-block shrink-0 align-middle', 'data-size': iconSizeRole(props.size), 'aria-hidden': 'true',
    }),
});

export default defineAsyncComponent({
    loader: () => import('./UiIcon.vue'),
    loadingComponent: placeholder,
    errorComponent: placeholder,
    delay: 0,
});
