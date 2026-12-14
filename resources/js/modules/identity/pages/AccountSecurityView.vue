<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useConfirmation } from '@/composables/useConfirmation';
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiRegion from '@/components/layouts/UiRegion.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiText from '@/components/ui/UiText.vue';
import AccountSecurityHeader from '../components/AccountSecurityHeader.vue';
import RecoveryCodeList from '../components/RecoveryCodeList.vue';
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

const prompts = useConfirmation();
const { confirmation, ask } = prompts;
const auth = useAuthStore();
const { text: t } = useLanguageStore();
const enabled = ref(null);
const secret = ref('');
const recoveryCodes = ref([]);
const form = reactive({ password: '', two_factor_code: '' });
const loading = ref(true);
const busy = ref(false);
const disabledNotice = ref(false);
const problem = ref('');
const errors = ref({});
useDraftGuard(() => recoveryCodes.value.length > 0, () => busy.value, prompts, () => ({
    title: t('auth.factor.recoveryTitle'), description: t('auth.factor.recoveryHint'),
    confirmLabel: t('auth.factor.done'), confirmIcon: 'confirm', variant: 'primary',
}));

const codeNeeded = computed(() => enabled.value || Boolean(secret.value));
const validationRoute = computed(() => enabled.value ? 'auth.two-factor.recovery'
    : secret.value ? 'auth.two-factor.confirm' : 'auth.two-factor.setup');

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

function resetCredentials() {
    form.password = '';
    form.two_factor_code = '';
    secret.value = '';
    errors.value = {};
}

function chooseAction(event) {
    if (!enabled.value || event.isComposing || event.target.tagName !== 'INPUT') return;
    event.preventDefault();
    event.currentTarget.querySelector('button[value="recovery-codes"]')?.focus();
}

async function change(event) {
    if (busy.value) return;
    const action = enabled.value ? event.submitter?.value : secret.value ? 'confirm' : 'setup';
    if (enabled.value) {
        if (!['disable', 'recovery-codes'].includes(action)) return;
        const disable = action === 'disable';
        const label = disable ? 'auth.factor.disable' : 'auth.factor.replace';
        if (!await ask(() => ({
            title: t(label), confirmLabel: t(label), confirmIcon: disable ? 'reject' : 'key',
            description: t(disable ? 'confirmation.account.disable' : 'confirmation.account.replace'),
        }))) return;
    }
    const data = codeNeeded.value ? { ...form } : { password: form.password };
    busy.value = true;
    errors.value = {};
    problem.value = '';
    disabledNotice.value = false;
    try {
        const { data: result } = (await changeTwoFactor(action, data)).data;
        resetCredentials();
        enabled.value = result.enabled;
        secret.value = result.secret ?? '';
        recoveryCodes.value = result.recovery_codes ?? [];
        if (secret.value) await focus('factor-setup-heading');
        else if (recoveryCodes.value.length) await focus('factor-recovery-heading');
        else if (action === 'disable' && !enabled.value) {
            disabledNotice.value = true;
            await focus('factor-heading');
        }
    } catch (failure) {
        errors.value = validationErrors(failure);
        if (errors.value.password) await focus('password');
        else if (errors.value.two_factor_code) await focus('two_factor_code');
        else {
            problem.value = errorMessage(failure);
            if (action === 'confirm' && failure.response?.status === 409) {
                resetCredentials();
                await focus('password');
            }
        }
    } finally {
        busy.value = false;
    }
}

function cancelSetup() {
    if (busy.value) return;
    resetCredentials();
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
  <UiRegion as="section" layout="account" class="account-security">
    <PageHeader :title="t('auth.factor.security')" class="account-security-title">
      <template #actions>
        <UiButton icon="history" variant="secondary" :to="{ name: 'account-sessions' }">{{ t('auth.browserSessions') }}</UiButton>
      </template>
    </PageHeader>
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="enabled === null" state="error" :message="problem" :action-label="t('common.retry')" @action="load" />
    <UiCard v-else variant="surface" class="security-panel" :data-enabled="enabled" aria-labelledby="factor-heading">
      <AccountSecurityHeader :enabled="enabled" />
      <RecoveryCodeList v-if="recoveryCodes.length" :codes="recoveryCodes" @dismiss="dismissRecoveryCodes" />
      <UiRegion v-else class="security-controls">
        <UiAlert v-if="disabledNotice" announce variant="success" :message="t('auth.factor.disabled')" />
        <UiAlert v-if="problem" announce variant="danger" :message="problem" />
        <UiRegion v-if="secret" layout="flow">
          <UiHeading id="factor-setup-heading" as="h3" tabindex="-1">{{ t('auth.factor.setupTitle') }}</UiHeading>
          <UiText size="sm" tone="secondary">{{ t('auth.factor.setupHint') }}</UiText>
          <FormField icon="key" id="factor-secret" :label="t('auth.factor.setupKey')" readonly>
            <FormInput icon="key" :model-value="secret" dir="ltr" autocomplete="off" :spellcheck="false" readonly @focus="$event.target.select()" />
          </FormField>
        </UiRegion>
        <UiForm :validation-route="validationRoute" :validation-values="form" class="security-form" @keydown.enter="chooseAction" :aria-busy="busy" @submit="change">
          <FormField icon="password" id="password" name="password" :label="t('common.password')" :error="errors.password" required>
            <FormPasswordInput :key="validationRoute" v-model="form.password" :username="auth.user?.email" autocomplete="current-password" maxlength="1024" />
          </FormField>
          <FormField icon="smartphone" v-if="codeNeeded" id="two_factor_code" name="two_factor_code" :label="t('auth.factor.code')" :error="errors.two_factor_code"
            :description="t(enabled ? 'auth.factor.loginHint' : 'auth.factor.confirmHint')" required>
            <FormInput icon="smartphone" v-model.trim="form.two_factor_code" dir="ltr" autocomplete="one-time-code" :inputmode="enabled ? 'text' : 'numeric'"
              autocapitalize="none" :spellcheck="false" :maxlength="enabled ? 40 : 6" />
          </FormField>
          <UiRegion class="security-actions">
            <template v-if="enabled">
              <UiButton icon="key" type="submit" aria-haspopup="dialog" value="recovery-codes" variant="secondary" :disabled="busy">{{ t('auth.factor.replace') }}</UiButton>
              <UiButton icon="reject" type="submit" aria-haspopup="dialog" value="disable" variant="danger" :disabled="busy">{{ t('auth.factor.disable') }}</UiButton>
            </template>
            <template v-else>
              <UiButton :icon="secret ? 'security' : 'smartphone'" size="lg" type="submit" :loading="busy">{{ t(secret ? 'auth.factor.enable' : 'auth.factor.start') }}</UiButton>
              <UiButton icon="close" v-if="secret" variant="secondary" :disabled="busy" @click="cancelSetup">{{ t('auth.factor.cancel') }}</UiButton>
            </template>
          </UiRegion>
        </UiForm>
      </UiRegion>
    </UiCard>
  </UiRegion>
  <UiConfirmDialog v-bind="confirmation" />
</template>
