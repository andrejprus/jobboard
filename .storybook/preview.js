import { setup } from '@storybook/vue3-vite';
import { createPinia } from 'pinia';
import './stories.css';
import '../resources/js/components/ui/library/ui.css';
import '../resources/js/components/forms/forms.css';

setup((app) => app.use(createPinia()));

const viewports = {
    mobile1: { name: 'Mobile · 390 × 844', styles: { width: '390px', height: '844px' } },
    mobile2: { name: 'Compact mobile · 320 × 700', styles: { width: '320px', height: '700px' } },
    tablet: { name: 'Tablet · 768 × 1024', styles: { width: '768px', height: '1024px' } },
    desktop: { name: 'Desktop · 1440 × 1000', styles: { width: '1440px', height: '1000px' } },
};

export default {
    tags: ['autodocs'],
    parameters: {
        controls: { expanded: true },
        viewport: { options: viewports },
        a11y: {
            test: 'error',
            options: {
                runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] },
            },
        },
    },
    decorators: [() => ({
        template: '<section class="min-w-0 bg-surface text-strong"><story /></section>',
    })],
};
