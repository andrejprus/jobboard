<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { changeTwoFactor, readTwoFactor } from '../api';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
const enabled = ref(null);
const secret = ref('');
const recoveryCodes = ref([]);
const form = reactive({ password: '', two_factor_code: '' });
const loading = ref(false);
const busy = ref(false);
const feedback = ref('');
const problem = ref('');
const errors = ref({});
const codeNeeded = computed(() => enabled.value || Boolean(secret.value));

async function load() {
    loading.value = true;
    problem.value = '';
    try {
        enabled.value = (await readTwoFactor()).data.data.enabled;
    } catch (failure) {
        problem.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function focus(id) {
    await nextTick();
    document.getElementById(id)?.focus();
}

async function change(event) {
    if (busy.value) return;
    const action = enabled.value ? event.submitter?.value ?? 'recovery-codes' : secret.value ? 'confirm' : 'setup';
    const data = codeNeeded.value ? { ...form } : { password: form.password };
    busy.value = true;
    errors.value = {};
    problem.value = '';
    feedback.value = '';
    try {
        const { data: result } = (await changeTwoFactor(action, data)).data;
        form.password = '';
        form.two_factor_code = '';
        enabled.value = result.enabled;
        secret.value = result.secret ?? '';
        recoveryCodes.value = result.recovery_codes ?? [];
        if (secret.value) await focus('factor-setup-heading');
        else if (recoveryCodes.value.length) await focus('factor-recovery-heading');
        else feedback.value = t('auth.factor.disabled');
    } catch (failure) {
        errors.value = validationErrors(failure);
        if (errors.value.password) await focus('password');
        else if (errors.value.two_factor_code) await focus('two_factor_code');
        else {
            problem.value = errorMessage(failure);
            if (action === 'confirm' && failure.response?.status === 409) {
                secret.value = '';
                form.password = '';
                form.two_factor_code = '';
                await focus('password');
            }
        }
    } finally {
        busy.value = false;
    }
}

function cancelSetup() {
    secret.value = '';
    form.password = '';
    form.two_factor_code = '';
    errors.value = {};
    problem.value = '';
    focus('password');
}

function dismissRecoveryCodes() {
    recoveryCodes.value = [];
    focus('factor-heading');
}

onMounted(load);
</script>

<template>
  <section class="w-full min-w-0 space-y-5 py-6 sm:py-8">
    <header class="ui-section-flow">
      <UiButton icon="history" variant="ghost" size="sm" :to="{ name: 'account-sessions' }" class="justify-self-start">{{ t('auth.browserSessions') }}</UiButton>
      <UiHeading as="h1">{{ t('auth.factor.security') }}</UiHeading>
    </header>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="enabled === null" state="error" :message="problem" :action-label="t('common.retry')" @action="load" />
    <section v-else class="grid gap-4 rounded-lg border border-subtle bg-surface p-4 sm:p-6" aria-labelledby="factor-heading">
      <UiHeading id="factor-heading" as="h2" tabindex="-1">{{ t('auth.factor.title') }}</UiHeading>
      <p class="text-sm text-secondary">{{ t(enabled ? 'auth.factor.enabled' : 'auth.factor.intro') }}</p>
      <p v-if="feedback" role="status" class="text-sm text-success">{{ feedback }}</p>
      <p v-if="problem" role="alert" class="text-sm text-danger">{{ problem }}</p>

      <div v-if="recoveryCodes.length" class="grid gap-3">
        <UiHeading id="factor-recovery-heading" as="h3" tabindex="-1">{{ t('auth.factor.recoveryTitle') }}</UiHeading>
        <p class="text-sm text-secondary">{{ t('auth.factor.recoveryHint') }}</p>
        <ul class="grid gap-2" role="list">
          <li v-for="code in recoveryCodes" :key="code" class="wrap-anywhere font-mono text-sm" data-test="factor-recovery-code">{{ code }}</li>
        </ul>
        <UiButton icon="confirm" variant="secondary" class="justify-self-start" @click="dismissRecoveryCodes">{{ t('auth.factor.done') }}</UiButton>
      </div>

      <template v-else>
        <div v-if="secret" class="space-y-2">
          <UiHeading id="factor-setup-heading" as="h3" tabindex="-1">{{ t('auth.factor.setupTitle') }}</UiHeading>
          <p class="text-sm text-secondary">{{ t('auth.factor.setupHint') }}</p>
          <FormField icon="password" id="factor-secret" :label="t('auth.factor.setupKey')">
            <FormInput :model-value="secret" autocomplete="off" readonly @focus="$event.target.select()" />
          </FormField>
        </div>
        <UiForm :validation-route="enabled ? 'auth.two-factor.recovery' : secret ? 'auth.two-factor.confirm' : 'auth.two-factor.setup'" :validation-values="form" class="grid gap-4" :aria-busy="busy" @submit="change">
          <input type="hidden" name="username" autocomplete="username" :value="auth.user?.email">
          <FormField icon="password" id="password" name="password" :label="t('common.password')" :error="errors.password" required>
            <FormPasswordInput v-model="form.password" autocomplete="current-password" maxlength="1024" />
          </FormField>
          <FormField icon="password" v-if="codeNeeded" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')" :error="errors.two_factor_code"
            :description="t(enabled ? 'auth.factor.loginHint' : 'auth.factor.confirmHint')" required>
            <FormInput v-model.trim="form.two_factor_code" autocomplete="one-time-code" :inputmode="enabled ? 'text' : 'numeric'"
              autocapitalize="none" :spellcheck="false" :maxlength="enabled ? 40 : 6" />
          </FormField>
          <div class="flex flex-wrap gap-2">
            <template v-if="enabled">
              <UiButton icon="key" type="submit" value="recovery-codes" variant="secondary" :disabled="busy">{{ t('auth.factor.replace') }}</UiButton>
              <UiButton icon="reject" type="submit" value="disable" variant="danger" :disabled="busy">{{ t('auth.factor.disable') }}</UiButton>
            </template>
            <template v-else>
              <UiButton icon="security" type="submit" :loading="busy">{{ t(secret ? 'auth.factor.enable' : 'auth.factor.start') }}</UiButton>
              <UiButton icon="close" v-if="secret" variant="secondary" :disabled="busy" @click="cancelSetup">{{ t('auth.factor.cancel') }}</UiButton>
            </template>
          </div>
        </UiForm>
      </template>
    </section>
  </section>
</template>
