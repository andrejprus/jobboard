<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import { FormField, FormInput, FormMultiSelect, FormSelect, FormTextarea } from '@/components/forms';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import UiText from '@/components/ui/UiText.vue';
import { PublicEnumGroup } from '@/generated/enums';
import CompanyManagerFields from '@/modules/companies/components/manager/CompanyManagerFields.vue';
import { useLanguageStore } from '@/stores/language';
import AdminCatalogLookup from '../AdminCatalogLookup.vue';
import { contacts, identity, links, lists, narratives, registration } from './fields';

const CompanyProfileManager = defineAsyncComponent(() => import('@/modules/companies/components/manager/CompanyProfileManager.vue'));
const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));
const props = defineProps({ creating: Boolean, errors: { type: Object, required: true } });
const form = defineModel({ type: Object, required: true });
const language = useLanguageStore();
const { text: t } = language;
const locale = () => language.current;
const industries = useReferenceOptions('industries', { locale });
const languages = useReferenceOptions('languages', { locale, valueKey: 'code' });
const location = computed({
    get: () => ({ country: form.value.country_code, region: form.value.region_id, city: form.value.city_id }),
    set: value => Object.assign(form.value, { country_code: value.country, region_id: value.region, city_id: value.city }),
});
const groups = {
    contact: { label: 'company.public.contact', icon: 'phone', fields: contacts },
    media: { label: 'company.editor.media', icon: 'link', fields: links },
    descriptions: { label: 'company.editor.descriptions', icon: 'document', fields: narratives },
    manager: { label: 'company.manager.title', icon: 'settings', fields: {} },
};
const opened = ref({});
function groupError(section) {
    return Object.keys(props.errors).some(path => {
        const key = path.split('.')[0];
        if (section === 'manager') return key in form.value.management || key in form.value.management.profile;
        if (section === 'media' && key in lists) return true;
        if (section === 'descriptions' && key === 'products_services') return true;
        return key.replace(/_document$/, '') in groups[section].fields;
    });
}
</script>

<template>
    <div class="ui-editor-form">
        <FormGroup icon="companies" :legend="t('navigation.employer.section.company')" class="ui-editor-group ui-editor-grid">
            <FormField v-if="creating" class="ui-editor-wide" icon="profile" name="owner_id" :label="t('admin.record.fields.owner')" required :error="errors.owner_id">
                <AdminCatalogLookup v-model="form.owner_id" owners />
            </FormField>
            <FormField icon="companies" name="name" :label="t('auth.companyName')" required :error="errors.name">
                <FormInput v-model.trim="form.name" minlength="2" maxlength="200" />
            </FormField>
            <FormField icon="link" name="website" :label="t('company.editor.field.website')" :error="errors.website">
                <FormInput v-model.trim="form.website" type="url" maxlength="255" />
            </FormField>
            <FormField icon="category" name="industry_id" :label="t('company.editor.field.industry')" :error="errors.industry_id">
                <FormSelect v-model="form.industry_id" :options="industries.options.value" :empty-value="null" :placeholder="t('company.editor.selectIndustry')" />
            </FormField>
            <FormField icon="languages" name="company_languages" :label="t('company.editor.companyLanguages')" :error="errors.company_languages">
                <FormMultiSelect v-model="form.company_languages" :options="languages.options.value" />
            </FormField>
            <FormField icon="statistics" name="company_size" :label="t('company.editor.field.size')" :error="errors.company_size">
                <EnumSelect v-model="form.company_size" :group="PublicEnumGroup.CompanySize" :empty-value="null" :placeholder="t('company.editor.selectSize')" />
            </FormField>
        </FormGroup>
        <CompanyManagerFields v-model="form" :fields="identity" :errors="errors" />
        <FormLocationSelect v-model="location" :errors="errors" id="admin-company-location" :label="t('geography.registeredCountry')"
            :field-names="{ country: 'country_code', region: 'region_id', city: 'city_id' }" />
        <FormGroup icon="document" class="ui-editor-group" :legend="t('company.manager.section.legal')">
            <CompanyManagerFields v-model="form" :fields="registration" :errors="errors" />
        </FormGroup>
        <UiDisclosure v-for="({ label, icon, fields }, section) in groups" :key="section"
            :icon="icon" class="min-w-0 space-y-4" :summary="t(label)" :open="opened[section] || groupError(section)"
            @toggle="opened[section] = $event.target.open">
            <template v-if="opened[section]">
                <CompanyProfileManager v-if="section === 'manager'" v-model="form.management" :company="form.options"
                    :creating="creating" :errors="errors" />
                <template v-else-if="section === 'descriptions'">
                    <FormField icon="companies" name="products_services" :label="t('company.public.field.products_services')" :error="errors.products_services">
                        <FormTextarea v-model="form.products_services" :maxlength="5000" :rows="3" />
                    </FormField>
                    <FormField v-for="(title, key) in narratives" :key="key" icon="document" :name="key" :label="t(title)"
                        :error="errors[key] ?? errors[key + '_document']">
                        <FormRichTextEditor v-model="form[key]" format="json" />
                    </FormField>
                </template>
                <template v-else>
                    <UiText v-if="section === 'contact'" inherit class="text-sm text-secondary">{{ t('company.editor.publicContactHelp') }}</UiText>
                    <CompanyManagerFields v-model="form" :fields="fields" :errors="errors" />
                    <template v-if="section === 'media'">
                        <FormField v-for="(title, key) in lists" :key="key" icon="link" :name="key"
                            :label="t('company.editor.onePerLine', undefined, { label: t(title) })" :error="errors[key]">
                            <FormTextarea v-model="form[key]" :rows="3" />
                        </FormField>
                    </template>
                </template>
            </template>
        </UiDisclosure>
    </div>
</template>
