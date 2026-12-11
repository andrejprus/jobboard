<script>
import { h } from 'vue';
import InputActionButton from './lazyInputActionButton';

function FormClearButton({ label }, { attrs }) {
    return h(InputActionButton, { ...attrs, class: ['form-clear-button', attrs.class], action: 'clear', label, keepFocus: true });
}

FormClearButton.props = { label: String };
FormClearButton.inheritAttrs = false;
export default FormClearButton;
</script>
