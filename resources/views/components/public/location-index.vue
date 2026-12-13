<script setup>
defineProps(['letters', 'flag', 'labels', 'lang']);
</script>

<template>
  <h2 class="text-section-heading">{{ labels['geography.cities'] }}</h2>
  <nav id="location-letters" class="location-letters" :aria-label="labels['geography.alphabet']">
    <UiContentLink v-for="(items, letter) in letters" :key="letter" purpose="reference" :href="'#location-' + letter">
      {{ letter }}
    </UiContentLink>
  </nav>
  <section v-for="(items, letter) in letters" :key="letter" class="location-group">
    <h3 :id="'location-' + letter" tabindex="-1" class="location-letter">{{ letter }} <span>{{ count(items) }}</span></h3>
    <ul class="location-index grid sm:grid-cols-2 lg:grid-cols-3">
      <li v-for="node in items" :key="node.url">
        <UiContentLink purpose="record" :href="linkTo(node.url, lang)" class="discovery-branch">
          <img v-if="flag" :src="flag" alt="" width="20" height="15" class="ui-country-flag" />
          <span>{{ node.name }}</span>
          <span v-if="node.jobs_count" class="location-jobs">{{ interpolate(labels['jobs.search.total'], { '{count}': node.jobs_count }) }}</span>
        </UiContentLink>
        <p v-if="filled(node.description)">{{ plain(node.description) }}</p>
      </li>
    </ul>
  </section>
</template>
