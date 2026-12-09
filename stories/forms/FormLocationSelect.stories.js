import { expect, userEvent, within } from 'storybook/test';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { fieldStates, geography, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormLocationSelect',
    component: FormLocationSelect,
    render: renderControl,
    args: {
        fieldLabel: 'Desired workplace location', ...geography, name: 'location', required: true,
        modelValue: { country: 1, region: 11, city: 101 },
    },
};

export const Default = {};
export const ChangingCountry = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const country = canvas.getByRole('combobox', { name: /Country$/ });
        const region = canvas.getByRole('combobox', { name: 'Region' });
        const city = canvas.getByRole('combobox', { name: 'City' });
        await userEvent.selectOptions(country, canvas.getByRole('option', { name: 'Latvija' }));
        await expect(region).toHaveDisplayValue('Select region');
        await expect(city).toHaveDisplayValue('Select city');
        await userEvent.selectOptions(region, canvas.getByRole('option', { name: 'Rīgas reģions' }));
        await userEvent.selectOptions(city, canvas.getByRole('option', { name: 'Rīga' }));
        await expect(city).toHaveDisplayValue('Rīga');
    },
};
export const States = { render: fieldStates({ error: 'Choose a city from the active region.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: { fieldLabel: 'Pageidaujama vieta, kurioje norėtumėte dirbti', countryLabel: 'Šalis', regionLabel: 'Apskritis', cityLabel: 'Miestas' },
};
