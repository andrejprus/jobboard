<script setup>
import { ref, watch } from 'vue';
import { saveOwnCompanyTeamProfile } from '@/modules/companies/api/teamProfile';
import { useOperation } from '@/composables/employerWorkspace';
import { useLanguageStore } from '@/stores/language';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import CompanyManagerFields from './CompanyManagerFields.vue';

const props = defineProps({ companyId: { type: Number, required: true }, profile: { type: Object, required: true } });
const { text: t } = useLanguageStore();
const { saving, notice, problem, errors, submit } = useOperation();
const fields = {
    work_email: ['email', 255],
    work_phone: ['tel', 100],
    professional_description: ['textarea', 3000],
    is_public_contact: ['checkbox'],
};
const model = ref({});
watch(() => props.profile, (profile) => { model.value = { ...profile }; }, { immediate: true });

function save() {
    return submit(() => saveOwnCompanyTeamProfile(model.value, { params: { company_id: props.companyId } }), t('company.editor.saved'));
}
</script>

<template>
    <section class="ui-surface ui-section-flow p-4" aria-labelledby="own-company-team-profile">
        <UiHeading as="h2" id="own-company-team-profile">{{ t('company.manager.ownTeamProfile') }}</UiHeading>
        <p class="text-sm text-secondary">{{ t('company.manager.publicContactConsent') }}</p>
        <form class="grid gap-3" @submit.prevent="save">
            <fieldset :disabled="saving">
                <CompanyManagerFields v-model="model" :fields="fields" :errors="errors" />
            </fieldset>
            <OperationNotice :notice="notice" :problem="problem" />
            <UiButton type="submit" class="justify-self-start" :loading="saving">{{ t('company.manager.saveTeamProfile') }}</UiButton>
        </form>
    </section>
</template>
