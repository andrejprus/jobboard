<script setup>
import FormSelect from '@/components/forms/FormSelect.vue';
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useLanguageStore } from '@/stores/language';

defineProps({ footer: Boolean });
const language = useLanguageStore();
const router = useRouter();
const failure = ref(false);
onMounted(() => language.initialize());

async function change(event) {
    failure.value = false;
    const locale = event.target.value;
    const route = router?.currentRoute.value;
    try {
        await language.change(locale);
        if (route?.meta.discovery && typeof route.query.lang === 'string'
            && router.currentRoute.value === route && language.current === locale) {
            await router.replace({ query: { ...route.query, lang: locale } });
        }
    } catch {
        failure.value = true;
        event.target.value = language.current;
    }
}
</script>

<template>
  <div v-if="language.enabled" class="relative min-w-0">
    <FormSelect :model-value="language.pending ?? language.current"
      :aria-label="footer ? language.text('navigation.footer.language') : language.text('navigation.language.label')"
      :aria-busy="language.pending !== null" class="form-control min-h-11 w-28 max-w-full text-xs sm:w-32"
      :data-test="footer ? 'footer-language' : 'interface-language'" @change="change">
      <template #options>
        <option v-for="item in language.languages" :key="item.code" :value="item.code" :lang="item.code" :dir="item.direction ?? 'auto'">{{ item.native_name ?? item.name }}</option>
      </template>
    </FormSelect>
    <p v-if="failure" role="alert" class="absolute end-0 layer-menu mt-1 w-40 rounded-md bg-surface p-2 text-xs text-danger shadow-ui-overlay">
      {{ language.text('navigation.language.error') }}
    </p>
  </div>
</template>
