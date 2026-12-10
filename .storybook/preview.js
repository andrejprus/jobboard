import { setup } from '@storybook/vue3-vite';
import { createPinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import { seedInterfaceMessages } from '../resources/js/localization/messages';
import english from '../resources/js/localization/locales/en.json';
import { discoveryRoots } from '../resources/js/modules/jobs/utils/discoveryRoutes';
import './stories.css';
import '../resources/scss/app.scss';
import '../resources/scss/layouts/_workspaces.scss';
import '../resources/scss/layouts/_chat.scss';

seedInterfaceMessages(english);
const Destination = { render: () => null };
setup((app) => app.use(createPinia()).use(createRouter({
    history: createMemoryHistory(),
    routes: [
        { path: '/', component: Destination },
        { path: '/jobs', name: 'jobs', component: Destination },
        { path: '/jobs/:slug', name: 'job-details', component: Destination },
        ...Object.values(discoveryRoots).map(({ path, name }) => ({
            path: path + '/:kind/:entry', name: name + '-detail', component: Destination,
        })),
    ],
})));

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
