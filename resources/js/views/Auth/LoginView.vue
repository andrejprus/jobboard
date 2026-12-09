<script setup>
import { ref, onMounted } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { useRoute, useRouter } from 'vue-router';
import { safeRedirect } from '@/router/redirect';

const authStore = useAuthStore();
const route = useRoute();
const router = useRouter();
const submitting = ref(false);

const form = ref({
  email: '',
  password: '',
});

// errors from another auth page (or an earlier visit) must not show up here
onMounted(() => authStore.clearErrors());

const handleLogin = async () => {
  submitting.value = true;
  try {
    await authStore.login(form.value);
    // back to the page that required a login (?redirect=/profile), else the user's own cabinet
    router.push(safeRedirect(route.query.redirect, authStore.homePath));
  } catch (error) {
    // the store holds the messages shown above the form (field errors or a general error)
  } finally {
    submitting.value = false;
  }
};
</script>

<template>
  <div class="flex min-h-full flex-col justify-center px-6 py-12 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-sm">
      <h2 class="mt-10 text-center text-2xl font-bold leading-9 tracking-tight text-gray-900">Sign in to your account</h2>
    </div>

    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-sm">
      <form class="space-y-6" @submit.prevent="handleLogin">
        
        <div v-if="authStore.generalError" class="bg-red-50 text-red-500 p-3 rounded text-sm mb-4" role="alert" data-test="general-error">
             {{ authStore.generalError }}
        </div>

        <div v-if="authStore.errors && Object.keys(authStore.errors).length > 0" class="bg-red-50 text-red-500 p-3 rounded text-sm mb-4" role="alert" data-test="field-errors">
             <ul>
                <li v-for="(errors, field) in authStore.errors" :key="field">{{ errors[0] }}</li>
             </ul>
        </div>

        <div>
          <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email address</label>
          <div class="mt-2">
            <input v-model="form.email" id="email" name="email" type="email" autocomplete="email" required="" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-2" />
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between">
            <label for="password" class="block text-sm font-medium leading-6 text-gray-900">Password</label>
            <div class="text-sm">
              <a href="#" class="font-semibold text-primary-600 hover:text-primary-500">Forgot password?</a>
            </div>
          </div>
          <div class="mt-2">
            <input v-model="form.password" id="password" name="password" type="password" autocomplete="current-password" required="" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-2" />
          </div>
        </div>

        <div>
          <button type="submit" :disabled="submitting" class="flex w-full justify-center rounded-md bg-primary-600 px-3 py-1.5 text-sm font-semibold leading-6 text-white shadow-sm hover:bg-primary-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 disabled:opacity-50">Sign in</button>
        </div>
      </form>

      <p class="mt-10 text-center text-sm text-gray-500">
        Not a member?
        {{ ' ' }}
        <router-link :to="{ name: 'register', query: route.query }" class="font-semibold leading-6 text-primary-600 hover:text-primary-500">Start a 14 day free trial</router-link>
      </p>
    </div>
  </div>
</template>

