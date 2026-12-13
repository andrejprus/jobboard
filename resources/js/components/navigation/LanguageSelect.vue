<script setup>
import { computed, onMounted, ref, useId } from 'vue';
import { useRouter } from 'vue-router';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiDropdown from '@/components/overlays/UiDropdown.vue';
import UiDropdownItem from '@/components/overlays/UiDropdownItem.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ footer: Boolean, compact: Boolean });
const language = useLanguageStore();
const router = useRouter();
const failure = ref(false);
const labelId = useId();
const nameId = useId();
const choices = computed(() => language.languages.map(describe));
const selected = computed(() => choices.value.find(({ code }) => code === (language.pending ?? language.current)));

onMounted(() => language.initialize());

function describe(item) {
    let label = item.native_name || item.name;
    try {
        const locale = new Intl.Locale(item.code);
        if (!item.native_name && Intl.DisplayNames.supportedLocalesOf(locale.baseName).length) {
            const name = new Intl.DisplayNames(locale.baseName, { type: 'language', fallback: 'none' }).of(locale.baseName);
            if (name) label = name[0].toLocaleUpperCase(locale.baseName) + name.slice(1);
        }
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
    }

    return { ...item, label };
}

async function change(locale, close) {
    close();
    if (locale === selected.value?.code) return;
    failure.value = false;
    const route = router?.currentRoute.value;
    try {
        await language.change(locale);
        if (route?.meta.localized && typeof route.query.lang === 'string'
            && router.currentRoute.value === route && language.current === locale) {
            await router.replace({ query: { ...route.query, lang: locale } });
        }
    } catch {
        failure.value = true;
    }
}
</script>

<template>
  <div v-if="language.enabled && selected" class="relative min-w-0">
    <UiDropdown :placement="footer ? 'top-start' : 'bottom-end'" :focus-checked="!footer" fit-viewport>
      <template #trigger="{ attrs }">
        <UiButton v-bind="attrs" variant="secondary" :size="footer ? 'sm' : 'md'"
          :aria-labelledby="`${labelId} ${nameId}`" :aria-busy="language.pending !== null"
          :data-test="footer ? 'footer-language' : 'interface-language'" :data-locale="selected.code"
          :class="footer ? 'max-w-36 gap-2 px-2 text-xs' : 'min-h-11 min-w-11 max-w-44 gap-1 px-2 text-sm sm:gap-2'">
          <span :id="labelId" class="sr-only">{{ footer ? language.text('navigation.footer.language') : language.text('navigation.language.label') }}</span>
          <UiCountryFlag :locale="selected.code"><UiIcon name="languages" size="navigation" /></UiCountryFlag>
          <span :id="nameId" :lang="selected.code" :dir="selected.direction ?? 'auto'" :class="footer ? 'min-w-0 truncate' : compact ? 'sr-only' : 'sr-only sm:not-sr-only sm:truncate'">{{ selected.label }}</span>
          <span v-if="!footer" aria-hidden="true" class="text-xs font-semibold uppercase" :class="{ 'sm:hidden': !compact }">{{ selected.code.split('-')[0] }}</span>
          <UiIcon name="expand" size="inline" />
        </UiButton>
      </template>
      <template #default="{ close }">
        <UiDropdownItem v-for="item in choices" :key="item.code" :checked="item.code === selected.code"
          :data-locale="item.code" @select="change(item.code, close)">
          <UiCountryFlag :locale="item.code"><UiIcon name="languages" size="navigation" /></UiCountryFlag>
          <span :lang="item.code" :dir="item.direction ?? 'auto'" class="min-w-0 wrap-anywhere">{{ item.label }}</span>
          <UiIcon v-if="item.code === selected.code" name="confirm" class="ms-auto" />
        </UiDropdownItem>
      </template>
    </UiDropdown>
    <p v-if="failure" role="alert" class="absolute end-0 layer-menu mt-1 w-40 rounded-md bg-surface p-2 text-xs text-danger shadow-ui-overlay">
      {{ language.text('navigation.language.error') }}
    </p>
  </div>
</template>
