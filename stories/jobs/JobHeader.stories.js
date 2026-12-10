import { h } from 'vue';
import JobHeader from '@/components/jobs/JobHeader.vue';
import JobSalary from '@/components/jobs/JobSalary.vue';
import { SalaryPeriod, SalaryTaxType } from '@/generated/enums';
import { narrowViewport } from '../ui/storyExamples';

const company = { name: 'Baltic Systems Lab', verified: true };

export default {
    title: 'Вакансии/Заголовок',
    id: 'jobs-job-header',
    component: JobHeader,
    args: { title: 'Platform engineer', company, place: 'Vilnius, Lithuania', preview: true },
    render: (args) => ({
        setup() {
            return () => h(JobHeader, { ...args, labels: ['Hybrid'] }, {
                default: () => h(JobSalary, {
                    source: { min: '2500.01', max: '3200.00', currency: 'EUR', period: SalaryPeriod.Monthly, basis: SalaryTaxType.Gross },
                    compact: true,
                }),
            });
        },
    }),
};

export const Default = {
    name: 'Предпросмотр вакансии',
};

export const Mobile = {
    name: 'Длинное название на телефоне',
    globals: narrowViewport,
    args: { title: 'Инженер распределённых систем для международной платформы' },
};
