<script setup>
import FormGroup from '@/components/forms/FormGroup.vue';
import { computed } from 'vue';
import { FormField, FormSelect, FormTextarea } from '@/components/forms';
import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import { ReportPriority, ReportReason, ReportStatus, ReportTarget } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { readableValue } from '../workbench';
import AdminCatalogLookup from './AdminCatalogLookup.vue';

defineProps({ errors: Object, record: Object });
const form = defineModel({ type: Object, required: true });
const language = useLanguageStore();
const { text: t } = language;
const choices = (group, values, icon) => Object.values(values).map(value => ({
    value, icon, label: readableValue(group, value, language, group),
}));
const targets = computed(() => choices('report_target', ReportTarget, 'document').filter(row => row.value !== ReportTarget.User));
const reasons = computed(() => choices('report_reason', ReportReason, 'security'));
const states = computed(() => choices('report_status', ReportStatus, 'verification'));
const priorities = computed(() => choices('report_priority', ReportPriority, 'lucide:flag'));
function setTarget(next) {
    if (form.value.target_type !== next) form.value.target_id = null;
    form.value.target_type = next;
}
</script>

<template>
    <FormGroup class="ui-editor-group grid gap-4 sm:grid-cols-2" icon="document" :legend="t('navigation.admin.moderation')">
        <FormField icon="document" name="target_type" :label="t('admin.record.fields.targetType')" required :error="errors.target_type">
            <FormSelect :model-value="form.target_type" :options="targets" @update:model-value="setTarget" />
        </FormField>
        <FormField icon="search" name="target_id" :label="t('admin.record.fields.target')" required :error="errors.target_id">
            <FormNumberInput v-if="form.target_type === ReportTarget.Message" v-model="form.target_id" :min="1" />
            <AdminCatalogLookup v-else :key="form.target_type" v-model="form.target_id"
                :source="form.target_type === ReportTarget.Job ? 'jobs' : form.target_type === ReportTarget.Candidate ? 'candidates' : 'companies'" />
        </FormField>
        <FormField icon="profile" name="reporter_id" :label="t('admin.record.fields.reporterID')" required :error="errors.reporter_id">
            <AdminCatalogLookup v-model="form.reporter_id" source="users" />
        </FormField>
        <FormField icon="security" name="reason" :label="t('common.ui.reason')" required :error="errors.reason">
            <FormSelect v-model="form.reason" :options="reasons" />
        </FormField>
        <FormField icon="document" class="sm:col-span-2" name="details" :label="t('common.ui.details')" :error="errors.details">
            <FormTextarea v-model="form.details" rows="4" maxlength="2000" />
        </FormField>
    </FormGroup>
    <FormGroup class="ui-editor-group grid gap-4 sm:grid-cols-2" icon="verification" :legend="t('admin.catalog.assignment')">
        <FormField icon="verification" name="status" :label="t('common.ui.status')" required :error="errors.status">
            <FormSelect v-model="form.status" :options="states" />
        </FormField>
        <FormField icon="lucide:flag" name="priority" :label="t('common.ui.priority')" required :error="errors.priority">
            <FormSelect v-model="form.priority" :options="priorities" />
        </FormField>
        <FormField icon="security" class="sm:col-span-2" name="assignee_id" :label="t('admin.ui.assignee-id')" :error="errors.assignee_id">
            <AdminCatalogLookup v-model="form.assignee_id" source="users" moderators />
        </FormField>
        <FormField v-if="form.status !== ReportStatus.Open" icon="verification" class="sm:col-span-2"
            name="resolution_note" :label="t('admin.record.fields.decision')" required :error="errors.resolution_note">
            <FormTextarea v-model="form.resolution_note" rows="3" maxlength="1000" />
        </FormField>
    </FormGroup>
</template>
