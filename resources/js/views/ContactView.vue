<script setup>
import { ref } from 'vue';

const form = ref({
  name: '',
  email: '',
  message: ''
});

const submitted = ref(false);

const submitForm = () => {
  // Simulate form submission
  console.log('Form submitted:', form.value);
  submitted.value = true;
};
</script>

<template>
  <div class="max-w-xl mx-auto py-12 px-4">
    <h1 class="text-3xl font-bold text-strong mb-8 text-center">Contact Us</h1>
    
    <div v-if="submitted" class="bg-success-surface border border-green-200 rounded-md p-4 text-center">
      <p class="text-success font-medium">Thank you for contacting us! We'll get back to you soon.</p>
      <button @click="submitted = false; form = { name: '', email: '', message: '' }" class="mt-4 text-sm text-success hover:text-success underline">Send another message</button>
    </div>

    <form v-else @submit.prevent="submitForm" class="space-y-6 bg-surface p-8 rounded-lg shadow-sm border border-subtle">
      <div>
        <label for="name" class="block text-sm font-medium text-secondary">Name</label>
        <div class="mt-1">
          <input v-model="form.name" type="text" name="name" id="name" required class="block w-full rounded-md border-control shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm border p-2">
        </div>
      </div>

      <div>
        <label for="email" class="block text-sm font-medium text-secondary">Email</label>
        <div class="mt-1">
          <input v-model="form.email" type="email" name="email" id="email" required class="block w-full rounded-md border-control shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm border p-2">
        </div>
      </div>

      <div>
        <label for="message" class="block text-sm font-medium text-secondary">Message</label>
        <div class="mt-1">
          <textarea v-model="form.message" id="message" name="message" rows="4" required class="block w-full rounded-md border-control shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm border p-2"></textarea>
        </div>
      </div>

      <div>
        <button type="submit" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-on-primary bg-primary hover:bg-action-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
          Send Message
        </button>
      </div>
    </form>
  </div>
</template>
