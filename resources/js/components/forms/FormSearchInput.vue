<script>
import { h } from 'vue';
import FormInput from './FormInput.vue';

export default {
    name: 'FormSearchInput',
    inheritAttrs: false,
    setup(_, { attrs, slots }) {
        return () => h(FormInput, { ...attrs, type: 'search' }, slots);
    },
};
</script>
