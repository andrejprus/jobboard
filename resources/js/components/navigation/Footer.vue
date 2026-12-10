<script setup>
import { useLanguageStore } from '@/stores/language';
import { footerNav } from '@/modules/public/nav';
import LanguageSelect from './LanguageSelect.vue';

const { text: t } = useLanguageStore();
</script>

<template>
  <footer class="mt-auto border-t border-subtle bg-surface">
    <div class="mx-auto grid max-w-7xl gap-5 px-4 py-8 sm:px-6 lg:flex lg:flex-wrap lg:items-start lg:justify-between lg:px-8">
      <nav :aria-label="t('navigation.footer')">
        <ul role="list" class="grid grid-cols-2 gap-x-4 gap-y-1 sm:flex sm:flex-wrap sm:gap-x-6">
          <li v-for="item in footerNav" :key="item.to" class="min-w-0">
            <RouterLink :to="item.to" class="inline-flex min-h-11 items-center wrap-anywhere text-sm text-secondary hover:text-strong hover:underline">
              {{ t(item.labelKey) }}
            </RouterLink>
          </li>
        </ul>
      </nav>
      <LanguageSelect footer />
      <p class="text-meta text-muted lg:w-full">{{ t('navigation.footer.copyright') }}</p>
    </div>
  </footer>
</template>
