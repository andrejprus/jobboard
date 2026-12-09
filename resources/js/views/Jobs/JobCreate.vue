<script setup>
import { computed, ref, onMounted } from 'vue';
import { useJobStore } from '@/stores/job';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import SkillPicker from '@/components/SkillPicker.vue';

const jobStore = useJobStore();
const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();
const editing = computed(() => route.name === 'employer.jobs.edit');
const companyParams = computed(() => route.query.company_id ? { company_id: route.query.company_id } : {});
const saving = ref(false);

const form = ref({
    title: '',
    company_name: '',
    category_id: '',
    job_type_id: '',
    location: '',
    salary_range: '',
    description: '',
    country: '',
    city: '',
    currency: '',
    expires_at: ''
});

const categories = ref([]);
const jobTypes = ref([]);
const errors = ref({});
const submitError = ref('');
const selectedSkills = ref([]);
const matchingRequirements = ref({});
const screeningQuestions = ref([]);
const matchInputs = {
    minimum_experience_years: 'Minimum years of experience', maximum_salary: 'Maximum salary',
    salary_currency: 'Salary currency', salary_period: 'Salary period', work_format: 'Work format',
    education_level: 'Education level', language: 'Language', language_level: 'Language level',
};

const fetchOptions = async () => {
    try {
        const [catRes, typeRes] = await Promise.all([
            api.get('/categories'),
            api.get('/job-types')
        ]);
        categories.value = catRes.data.data || catRes.data;
        jobTypes.value = typeRes.data.data || typeRes.data;
    } catch (e) {
        submitError.value = errorMessage(e, 'Could not load categories and job types.');
    }
};

onMounted(async () => {
    // the router guard has already loaded the user (with their company)
    if (authStore.user?.company) {
        form.value.company_name = authStore.user.company.name;
    }
    fetchOptions();
    try {
        if (editing.value) {
            const job = (await api.get(`/v1/employer/jobs/${route.params.id}`, { params: companyParams.value })).data.data;
            for (const key of ['title', 'category_id', 'job_type_id', 'location', 'salary_range', 'description', 'country', 'city', 'currency']) {
                form.value[key] = job[key] ?? '';
            }
            form.value.company_name = job.company?.name ?? '';
            selectedSkills.value = job.skills ?? [];
            matchingRequirements.value = job.matching_requirements ?? {};
            screeningQuestions.value = job.screening_questions ?? [];
        } else if (route.query.company_id) {
            const response = await api.get('/v1/employer/companies');
            form.value.company_name = response.data.data.find((company) => String(company.id) === String(route.query.company_id))?.name ?? '';
        }
    } catch (error) {
        submitError.value = errorMessage(error, 'Could not load the vacancy.');
    }
});

const handleSubmit = async () => {
    errors.value = {};
    submitError.value = '';
    saving.value = true;
    try {
        const payload = {
            ...Object.fromEntries(Object.entries(form.value).filter(([key, value]) => value !== '' || !['country', 'city', 'currency', 'expires_at'].includes(key))),
            skills: selectedSkills.value.map((skill) => skill.id),
        };
        if (route.meta.cabinet === 'employer') {
            payload.screening_questions = screeningQuestions.value.map((question) => question.trim()).filter(Boolean);
            payload.matching_requirements = Object.fromEntries(Object.entries(matchingRequirements.value).filter(([, value]) => value !== '' && value !== null));
        }
        if (editing.value) {
            delete payload.company_name;
            await api.patch(`/v1/employer/jobs/${route.params.id}`, payload, { params: companyParams.value });
            router.push({ name: 'employer.jobs.show', params: { id: route.params.id }, query: companyParams.value });
        } else if (route.meta.cabinet === 'employer') {
            const job = (await api.post('/v1/employer/jobs', { ...payload, ...companyParams.value })).data.data;
            router.push({ name: 'employer.jobs.show', params: { id: job.id }, query: companyParams.value });
        } else {
            const job = await jobStore.createJob(payload);
            router.push(job?.slug ? { name: 'job-details', params: { slug: job.slug } } : { name: 'jobs' });
        }
    } catch (error) {
        if (error.response?.status === 422) {
            errors.value = error.response.data.errors ?? {};
            if (!Object.keys(errors.value).length) submitError.value = errorMessage(error);
        } else {
            submitError.value = errorMessage(error, 'Could not post the job. Please try again.');
        }
    } finally {
        saving.value = false;
    }
};
</script>

<template>
  <div class="max-w-2xl mx-auto py-12 px-4 sm:px-6 lg:px-8">
    <div class="md:flex md:items-center md:justify-between mb-8">
      <div class="min-w-0 flex-1">
        <h2 class="text-2xl font-bold leading-7 text-gray-900 sm:truncate sm:text-3xl sm:tracking-tight">{{ editing ? 'Edit vacancy' : 'Post a New Job' }}</h2>
      </div>
    </div>

    <form @submit.prevent="handleSubmit" class="space-y-6 bg-white p-6 shadow-sm rounded-lg border border-gray-100">
      <p v-if="submitError" class="rounded-md bg-red-50 p-3 text-sm text-red-700" role="alert" data-test="submit-error">{{ submitError }}</p>

      <!-- Title -->
      <div>
        <label for="title" class="block text-sm font-medium leading-6 text-gray-900">Job Title</label>
        <div class="mt-2">
          <input v-model="form.title" type="text" name="title" id="title" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3" placeholder="e.g. Senior Software Engineer" />
          <p v-if="errors.title" class="mt-2 text-sm text-red-600">{{ errors.title[0] }}</p>
        </div>
      </div>

      <!-- Company Name -->
      <div>
        <label for="company_name" class="block text-sm font-medium leading-6 text-gray-900">Company Name</label>
        <div class="mt-2">
          <input v-model="form.company_name" type="text" name="company_name" id="company_name" :readonly="editing || Boolean(route.query.company_id)" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3" placeholder="e.g. Acme Corp" />
          <p v-if="errors.company_name" class="mt-2 text-sm text-red-600">{{ errors.company_name[0] }}</p>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-x-6 gap-y-6 sm:grid-cols-2">
        <!-- Category -->
        <div>
            <label for="category" class="block text-sm font-medium leading-6 text-gray-900">Category</label>
            <div class="mt-2">
                <select v-model="form.category_id" id="category" name="category" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:max-w-xs sm:text-sm sm:leading-6 px-3">
                    <option value="" disabled>Select a category</option>
                    <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                </select>
                <p v-if="errors.category_id" class="mt-2 text-sm text-red-600">{{ errors.category_id[0] }}</p>
            </div>
        </div>

        <!-- Job Type -->
        <div>
            <label for="type" class="block text-sm font-medium leading-6 text-gray-900">Job Type</label>
            <div class="mt-2">
                <select v-model="form.job_type_id" id="type" name="type" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:max-w-xs sm:text-sm sm:leading-6 px-3">
                    <option value="" disabled>Select a job type</option>
                    <option v-for="type in jobTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                </select>
                <p v-if="errors.job_type_id" class="mt-2 text-sm text-red-600">{{ errors.job_type_id[0] }}</p>
            </div>
        </div>
      </div>

      <!-- Location -->
      <div>
        <label for="location" class="block text-sm font-medium leading-6 text-gray-900">Location</label>
        <div class="mt-2">
          <input v-model="form.location" type="text" name="location" id="location" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3" placeholder="e.g. Remote, New York, NY" />
           <p v-if="errors.location" class="mt-2 text-sm text-red-600">{{ errors.location[0] }}</p>
        </div>
      </div>

      <!-- Salary Range -->
      <div>
        <label for="salary_range" class="block text-sm font-medium leading-6 text-gray-900">Salary Range</label>
        <div class="mt-2">
          <input v-model="form.salary_range" type="text" name="salary_range" id="salary_range" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3" placeholder="e.g. $100k - $120k" />
           <p v-if="errors.salary_range" class="mt-2 text-sm text-red-600">{{ errors.salary_range[0] }}</p>
        </div>
      </div>

      <div v-if="route.meta.cabinet === 'employer'" class="grid gap-4 sm:grid-cols-2">
        <label v-for="(label, name) in { country: 'Country', city: 'City', currency: 'Currency', expires_at: 'Publication expiry' }" :key="name" class="grid gap-1 text-sm font-medium text-gray-900">
          {{ label }}
          <input v-model="form[name]" :type="name === 'expires_at' ? 'date' : 'text'" :maxlength="name === 'currency' ? 3 : 100" class="rounded-md border-gray-300 text-sm">
          <span v-if="errors[name]" class="text-red-600">{{ errors[name][0] }}</span>
        </label>
      </div>

      <!-- Description -->
      <div>
        <label for="description" class="block text-sm font-medium leading-6 text-gray-900">Job Description</label>
        <div class="mt-2">
          <textarea v-model="form.description" id="description" name="description" rows="5" class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3"></textarea>
           <p v-if="errors.description" class="mt-2 text-sm text-red-600">{{ errors.description[0] }}</p>
        </div>
      </div>

      <!-- Skills -->
      <div class="sm:col-span-2">
        <SkillPicker v-model="selectedSkills" label="Required Skills" input-id="job-skills" />
        <p v-if="errors.skills" class="mt-2 text-sm text-red-600">{{ errors.skills[0] }}</p>
      </div>

      <details v-if="route.meta.cabinet === 'employer'" class="rounded-md border border-gray-200 p-4">
        <summary class="cursor-pointer text-sm font-semibold">Candidate matching criteria</summary>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <label v-for="(label, name) in matchInputs" :key="name" class="grid gap-1 text-sm font-medium">
            {{ label }}
            <select v-if="name === 'salary_period' || name === 'language_level'" v-model="matchingRequirements[name]" class="rounded-md border-gray-300 text-sm">
              <option value="">Any</option>
              <option v-for="unit in name === 'salary_period' ? ['hour', 'month', 'year'] : ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native']" :key="unit" :value="unit">{{ unit }}</option>
            </select>
            <input v-else v-model="matchingRequirements[name]" :type="['minimum_experience_years', 'maximum_salary'].includes(name) ? 'number' : 'text'" class="rounded-md border-gray-300 text-sm">
            <span v-if="errors[`matching_requirements.${name}`]" class="text-red-600">{{ errors[`matching_requirements.${name}`][0] }}</span>
          </label>
        </div>
      </details>

      <details v-if="route.meta.cabinet === 'employer'" class="rounded-md border border-gray-200 p-4">
        <summary class="cursor-pointer text-sm font-semibold">Application questions</summary>
        <div v-for="(_, index) in screeningQuestions" :key="index" class="mt-3 flex items-end gap-2">
          <label class="grid flex-1 gap-1 text-sm font-medium">
            Question {{ index + 1 }}
            <input v-model="screeningQuestions[index]" maxlength="500" class="rounded-md border-gray-300 text-sm">
          </label>
          <button type="button" class="rounded-md border px-3 py-2 text-sm" @click="screeningQuestions.splice(index, 1)">Remove</button>
        </div>
        <button v-if="screeningQuestions.length < 10" type="button" class="mt-3 rounded-md border px-3 py-2 text-sm font-medium" @click="screeningQuestions.push('')">Add question</button>
      </details>

      <div class="flex justify-end gap-x-3">
        <router-link :to="route.meta.cabinet === 'employer' ? { name: 'employer.jobs', query: companyParams } : '/jobs'" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Cancel</router-link>
        <button type="submit" :disabled="saving || jobStore.loading" class="rounded-md bg-primary-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600 disabled:opacity-50">{{ editing ? 'Save changes' : 'Post Job' }}</button>
      </div>

    </form>
  </div>
</template>
