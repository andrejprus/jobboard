import { expect, userEvent, waitFor, within } from 'storybook/test';
import api from '@/api/client';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { fieldStates, mobile, renderControl } from './examples';

const lithuania = { id: 1, code: 'LT', name: 'Lietuva' };
const latvia = { id: 2, code: 'LV', name: 'Latvija' };
const vilniusCounty = { id: 11, code: 'LT-VL', name: 'Vilniaus apskritis', country_id: 1 };
const rigaCity = { id: 21, code: 'LV-0001000', name: 'Rīga', country_id: 2 };
const vilnius = { id: 101, name: 'Vilnius', country_id: 1, region_id: 11 };
const riga = { id: 201, name: 'Rīga', country_id: 2, region_id: 21 };
const routes = {
    '/v1/countries': [lithuania, latvia],
    '/v1/countries/LT': lithuania,
    '/v1/countries/LV': latvia,
    '/v1/countries/LT/regions': [vilniusCounty],
    '/v1/countries/LV/regions': [rigaCity],
    '/v1/regions/11/cities': [vilnius],
    '/v1/regions/21/cities': [riga],
};

export default {
    title: 'Forms/FormLocationSelect',
    component: FormLocationSelect,
    render: renderControl,
    args: {
        fieldLabel: 'Desired workplace location', name: 'location', required: true,
        modelValue: { country: 'LT', region: 11, city: 101 },
    },
    beforeEach() {
        const interceptor = api.interceptors.request.use((config) => {
            if (config.url in routes) {
                config.adapter = async () => ({ config, status: 200, data: { data: routes[config.url] } });
            }
            return config;
        });
        return () => api.interceptors.request.eject(interceptor);
    },
};

export const Default = {};

export const ChangingCountry = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const country = canvas.getByRole('combobox', { name: 'Country' });
        const region = canvas.getByRole('combobox', { name: 'Region' });
        const city = canvas.getByRole('combobox', { name: 'City' });
        await canvas.findByDisplayValue('Vilnius');
        await userEvent.click(country);
        const option = await canvas.findByRole('option', { name: /Latvija/ });
        await expect(option.querySelector('img')).toHaveAttribute('alt', '');
        await userEvent.click(option);
        await expect(country.parentElement.querySelector('img')).toHaveAttribute('alt', '');
        await waitFor(async () => {
            await expect(region).toHaveValue('');
            await expect(city).toBeDisabled();
        });
        await userEvent.click(region);
        await userEvent.click(await canvas.findByRole('option', { name: /^Rīga/ }));
        await userEvent.click(city);
        await userEvent.click(await canvas.findByRole('option', { name: 'Rīga' }));
        await canvas.findByDisplayValue('Rīga');
    },
};

export const States = { render: fieldStates({ error: 'Choose a city from the active region.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: { fieldLabel: 'Pageidaujama vieta, kurioje norėtumėte dirbti', countryLabel: 'Šalis', regionLabel: 'Apskritis', cityLabel: 'Miestas' },
};
