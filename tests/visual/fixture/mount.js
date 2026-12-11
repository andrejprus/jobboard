import '../../../resources/scss/app.scss';
import { createApp } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { createPinia } from 'pinia';
import { seedInterfaceMessages } from '@/localization/messages';
import english from '@/localization/locales/en.json';
import * as forms from '@/components/forms';
import * as ui from '@/components/ui';
import JobHeader from '@/components/jobs/JobHeader.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import JobDiscoveryBranches from '@/modules/jobs/components/JobDiscoveryBranches.vue';
import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes';

seedInterfaceMessages(english);
const destination = { render: () => null };
const routes = [
    { path: '/', component: destination },
    { path: '/jobs', name: 'jobs', component: destination },
    { path: '/jobs/:slug', name: 'job-details', component: destination },
    ...Object.values(discoveryRoots).map(({ path, name }) => ({
        path: path + '/:kind/:entry', name: name + '-detail', component: destination,
    })),
];

let application;
window.mountComponent = async ({ template, values = {} }) => {
    application?.unmount();
    const router = createRouter({ history: createMemoryHistory(), routes });
    application = createApp({
        components: { ...ui, ...forms, JobHeader, JobSalary, JobDiscoveryBranches },
        data: () => ({ open: false, value: null, sort: { key: null, dir: 'asc' }, ...values }),
        template: '<section class="min-w-0 bg-surface text-strong">' + template + '</section>',
    });
    application.use(createPinia()).use(router);
    await router.isReady();
    application.mount('#fixture');
};
