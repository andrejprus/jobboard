<script setup>
import { useLanguageStore } from '@/stores/language';
import PageHeader from '@/components/layouts/PageHeader.vue';
import CareerProfileEditor from '../components/CareerProfileEditor.vue';

const { text: uiText } = useLanguageStore();
</script>

<template>
    <PageHeader :title="uiText('candidate.ui.my-professional-profile')" :description="uiText('candidate.profile.intro')" />
    <CareerProfileEditor />
</template>
