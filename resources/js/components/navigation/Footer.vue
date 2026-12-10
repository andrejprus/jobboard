<script setup>
import { useLanguageStore } from '@/stores/language';
import { publicNav } from '@/modules/public/nav';

const { text: t } = useLanguageStore();
</script>

<template>
  <footer class="bg-surface border-t border-subtle mt-auto">
    <div class="mx-auto max-w-7xl px-6 py-8 sm:py-12 lg:px-8">
      <nav :aria-label="t('navigation.footer')">
        <ul role="list" class="grid grid-cols-2 gap-x-4 gap-y-1 sm:flex sm:flex-wrap sm:justify-center sm:gap-x-6">
          <li v-for="item in publicNav" :key="item.id" class="min-w-0">
            <RouterLink :to="item.to" class="inline-flex min-h-11 items-center wrap-anywhere text-sm text-secondary hover:text-strong hover:underline">
              {{ t(item.labelKey) }}
            </RouterLink>
          </li>
        </ul>
      </nav>
      <p class="mt-6 text-center text-xs leading-5 text-muted">{{ t('navigation.footer.copyright') }}</p>
    </div>
  </footer>
</template>
