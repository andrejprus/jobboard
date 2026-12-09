<script setup>
import './components/ui/library/ui.css'
import { RouterView } from 'vue-router'
</script>

<template>
  <!-- Nothing but the host of the current layout: PublicLayout for the public pages, or the
       AdminLayout / EmployerLayout / CandidateLayout of the cabinet the user is in. -->
  <RouterView />
</template>
