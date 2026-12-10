import { onMounted, onScopeDispose } from 'vue';

const editable = 'textarea:not([readonly]), input:not([readonly]):is(:not([type]), [type=text], [type=search], [type=email], [type=tel], [type=url], [type=password], [type=number]), [contenteditable=true]';
const minimumKeyboardHeight = 120;

export function useVisualViewport() {
    let dispose: (() => void) | undefined;
    onMounted(() => {
        const viewport = window.visualViewport;
        if (!viewport) return;

        const root = document.documentElement;
        const touch = window.matchMedia('(any-pointer: coarse)');
        let restingHeight = window.innerHeight;
        let layoutWidth = window.innerWidth;
        let frame = 0;

        function reset() {
            delete root.dataset.keyboardOpen;
            root.style.removeProperty('--ui-visible-block-size');
            root.style.removeProperty('--ui-visible-block-start');
        }

        function measure() {
            const typing = document.activeElement?.matches(editable);
            if (!typing || layoutWidth !== window.innerWidth) {
                layoutWidth = window.innerWidth;
                restingHeight = window.innerHeight;
            }
            if (!typing || !touch.matches || !viewport || viewport.scale !== 1
                || Math.max(restingHeight, window.innerHeight) - viewport.height < minimumKeyboardHeight) {
                reset();
                return;
            }

            root.dataset.keyboardOpen = 'true';
            root.style.setProperty('--ui-visible-block-size', `${Math.floor(viewport.height)}px`);
            root.style.setProperty('--ui-visible-block-start', `${Math.max(0, Math.floor(viewport.offsetTop))}px`);
        }

        function schedule() {
            window.cancelAnimationFrame(frame);
            frame = window.requestAnimationFrame(measure);
        }

        viewport.addEventListener('resize', schedule);
        viewport.addEventListener('scroll', schedule);
        window.addEventListener('resize', schedule);
        document.addEventListener('focusin', schedule);
        document.addEventListener('focusout', schedule);
        dispose = () => {
            viewport.removeEventListener('resize', schedule);
            viewport.removeEventListener('scroll', schedule);
            window.removeEventListener('resize', schedule);
            document.removeEventListener('focusin', schedule);
            document.removeEventListener('focusout', schedule);
            window.cancelAnimationFrame(frame);
            reset();
        };
    });
    onScopeDispose(() => dispose?.());
}
