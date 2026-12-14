<script setup>
import { defineAsyncComponent } from 'vue';
import AdminAccountFields from './AdminAccountFields.vue';
import AdminReportFields from './AdminReportFields.vue';

const CompanyFields = defineAsyncComponent(() => import('./Companies/CompanyFields.vue'));
const JobFields = defineAsyncComponent(() => import('./Jobs/JobFields.vue'));
defineProps({ kind: { type: String, required: true }, record: Object, creating: Boolean, errors: Object, types: Array });
const form = defineModel({ type: Object, required: true });
</script>

<template>
    <CompanyFields v-if="kind === 'companies'" v-model="form" :creating="creating" :errors="errors" />
    <JobFields v-else-if="kind === 'jobs'" v-model="form" :creating="creating" :types="types" :errors="errors" />
    <AdminReportFields v-else-if="kind === 'moderation'" v-model="form" :errors="errors" :record="record" />
    <AdminAccountFields v-else v-model="form" :kind="kind" :creating="creating" :types="types" :errors="errors" :record="record" />
</template>
