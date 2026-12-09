<script setup>
import Profile from '@/views/Seeker/Profile.vue';
import CareerProfileEditor from '../components/CareerProfileEditor.vue';
</script>

<template>
    <Profile>
        <template #career="{ skills }"><CareerProfileEditor :skills="skills" /></template>
    </Profile>
</template>
