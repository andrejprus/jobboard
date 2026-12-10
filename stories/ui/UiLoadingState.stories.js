import UiLoadingState from '@/components/feedback/UiLoadingState.vue';

export default {
    title: 'UI/Loading state',
    component: UiLoadingState,
    args: { label: 'Loading vacancies' },
};

export const List = { args: { layout: 'list' } };
export const Cards = { args: { layout: 'cards' } };
export const Detail = { args: { layout: 'detail' } };
export const Form = { args: { layout: 'form' } };
export const Dashboard = { args: { layout: 'dashboard' } };
