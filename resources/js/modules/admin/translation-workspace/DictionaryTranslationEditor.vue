<script setup lang="ts">
import type { TranslationRow } from './api';
import type { DictionaryTarget, TranslationEditorAdapter } from './dictionaries';
import { dictionaryTranslationApi } from './dictionaries';
import TranslationEditor from './TranslationEditor.vue';

const props = defineProps<{ target: DictionaryTarget; row: TranslationRow }>();
const emit = defineEmits<{ close: []; updated: [] }>();

const adapter: TranslationEditorAdapter = {
    history: (locale, _key, page, signal) => dictionaryTranslationApi.history(props.target, locale, page, signal),
    save: ({ key: _key, ...input }, options) => dictionaryTranslationApi.save(props.target, input, options),
    transition: (action, { key: _key, ...input }, options) => dictionaryTranslationApi.transition(props.target, action, input, options),
};
</script>

<template>
  <TranslationEditor :row="row" :adapter="adapter" @close="emit('close')" @updated="emit('updated')" />
</template>
