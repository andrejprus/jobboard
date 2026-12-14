<script setup>
defineProps(['item', 'labels', 'language']);
</script>

<template>
  <article class="uzt-vacancy job-result-card">
    <header class="flex flex-wrap justify-between gap-3">
      <div :lang="language" class="min-w-0">
        <h3 class="font-semibold">{{ item.title }}</h3>
        <p class="external-job-details">{{ joinText(' · ', [item.employer, item.municipality ?? item.location, item.category]) }}</p>
      </div>
      <div v-if="language === 'lt'" class="external-job-rate">
        <template v-if="item.pay && item.currency">
          <strong class="job-result-pay">{{ item.pay }} {{ item.currency }}</strong>
          <span>{{ labels['jobs.uzt.' + (item.pay_basis ?? 'prelim')] }}</span>
        </template>
        <span v-else>{{ labels['jobs.uzt.unknown'] }}</span>
      </div>
      <strong v-else-if="item.pay_min !== null || item.pay_max !== null" class="job-result-pay">
        {{ payRange(item.pay_min, item.pay_max) }} EUR
      </strong>
    </header>
    <ul v-if="count(item.filter_labels ?? [])" class="external-job-details">
      <li v-for="label in item.filter_labels" :key="label" class="wrap-anywhere rounded-md bg-surface-muted px-2 py-1 text-sm">
        {{ label }}
      </li>
    </ul>
    <p v-if="item.summary" :lang="language" class="external-job-summary">{{ item.summary }}</p>
    <footer class="external-job-footer">
      <div class="external-job-details">
        <span>{{ labels['jobs.uzt.until'] }} <time :datetime="item.expires_on">{{ item.expires_on }}</time></span>
        <span>{{ item.number }}</span>
      </div>
      <UiAction icon="external-link" :href="item.url">{{ labels[language === 'lt' ? 'jobs.uzt.apply' : 'jobs.partners.open'] }}</UiAction>
    </footer>
    <p class="external-job-source">
      <UiContentLink purpose="reference" :href="item.source_url">
        {{ labels[language === 'lt' ? 'jobs.uzt.source' : item.country === 'LV' ? 'jobs.partners.sourceLv' : 'jobs.partners.sourceSe'] }}
      </UiContentLink>
      <UiContentLink purpose="reference" :href="item.license_url ?? 'https://creativecommons.org/publicdomain/zero/1.0/'">
        {{ language === 'lt' ? labels['jobs.uzt.license'] : 'CC0' }}
      </UiContentLink>
      <template v-if="language === 'lt'">{{ labels['jobs.uzt.edited'] }}</template>
    </p>
  </article>
</template>
