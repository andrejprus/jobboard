<script setup>
defineProps(['title', 'description', 'canonicalUrl', 'seoMetadata', 'knownImageSize', 'jobPosting', 'alternateLocales', 'robots']);
</script>

<template>
  <title>{{ title }}</title>
  <meta v-if="description" name="description" :content="description" />
  <template v-if="canonicalUrl">
    <link rel="canonical" :href="canonicalUrl" />
    <meta property="og:type" :content="seoMetadata.socialType" />
    <meta property="og:title" :content="seoMetadata.socialTitle" />
    <meta property="og:description" :content="seoMetadata.socialDescription" />
    <meta property="og:url" :content="canonicalUrl" />
    <meta property="og:site_name" :content="appName()" />
    <meta property="og:locale" :content="seoMetadata.socialLocale" />
    <meta property="og:image" :content="seoMetadata.socialImage" />
    <template v-if="knownImageSize">
      <meta property="og:image:width" content="1200" />
      <meta property="og:image:height" content="630" />
    </template>
    <meta v-if="seoMetadata.socialCard" property="og:image:alt" :content="seoMetadata.socialCard.alt" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" :content="seoMetadata.twitterTitle" />
    <meta name="twitter:description" :content="seoMetadata.twitterDescription" />
    <meta name="twitter:image" :content="seoMetadata.twitterImage" />
    <meta v-if="seoMetadata.socialCard && seoMetadata.twitterImage === seoMetadata.socialImage" name="twitter:image:alt" :content="seoMetadata.socialCard.alt" />
  </template>
  <component v-if="jobPosting && seoMetadata.structuredDataEnabled" is="script" type="application/ld+json">{{ json(jobPosting) }}</component>
  <component v-if="seoMetadata?.schema" is="script" type="application/ld+json">{{ json(seoMetadata.schema) }}</component>
  <link v-for="(url, locale) in alternateLocales" :key="locale" rel="alternate" :hreflang="locale" :href="url" />
  <meta v-if="robots" name="robots" :content="robots" />
  <meta id="site-identity" name="application-name" :content="appName()" />
</template>
