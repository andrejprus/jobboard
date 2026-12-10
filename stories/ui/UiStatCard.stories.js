import { UiGrid, UiStatCard } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Stat Card',
    component: UiStatCard,
    args: { label: 'Applications this month', value: 124, hint: 'Compared with the previous month' },
};

export const Default = {};
export const Loading = { args: { loading: true, value: null } };
export const NoRecordedData = { args: { label: 'Average offer acceptance rate', value: null, hint: 'Available after candidates respond to an offer.' } };
export const CustomValue = {
    args: { label: 'Average response time', value: 18, hint: '' },
    render: slotStory({ UiStatCard }, `
        <UiStatCard v-bind="args">
            <template #value="{ formatted }">{{ formatted }} hours</template>
        </UiStatCard>
    `),
};
export const RecruiterMetrics = {
    globals: narrowViewport,
    render: slotStory({ UiGrid, UiStatCard }, `
        <UiGrid :columns="3" min-width="13rem">
            <UiStatCard label="Neue Bewerbungen im ausgewählten Berichtszeitraum" :value="42" :trend="{ direction: 'up', value: '+12%' }" />
            <UiStatCard label="Durchschnittliche Zeit bis zur Einstellung" value="21 Tage" :trend="{ direction: 'down', value: '−3 Tage' }" />
            <UiStatCard label="Offene Bewerbungen" :value="0" hint="Alle Bewerbungen wurden bearbeitet." />
        </UiGrid>
    `),
};
