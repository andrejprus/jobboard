import JobDiscoveryBranches from '@/modules/jobs/components/JobDiscoveryBranches.vue';
import { narrowViewport } from '../ui/storyExamples';

const regions = [
    { id: 1, kind: 'regions', name: 'Vilnius County', description: null, jobs_count: 21 },
    { id: 2, kind: 'regions', name: 'Kaunas County', description: null, jobs_count: 8 },
    { id: 3, kind: 'regions', name: 'Klaipėda County', description: null, jobs_count: 4 },
];

export default {
    title: 'Вакансии/Ветви каталога',
    id: 'jobs-discovery-branches',
    component: JobDiscoveryBranches,
    args: { title: 'Regions', nodes: regions, heading: true },
};

export const Regions = {
    name: 'Регионы с вакансиями',
};

export const Mobile = {
    name: 'Длинные названия на телефоне',
    globals: narrowViewport,
    args: {
        title: 'Подкатегории',
        nodes: [
            { id: 4, kind: 'subcategories', name: 'Разработка распределённых систем и инфраструктуры', description: null, jobs_count: 35 },
            { id: 5, kind: 'subcategories', name: 'Международная информационная безопасность', description: null, jobs_count: 7 },
        ],
    },
};
