const button = 'Save vacancy';
const longButton = 'Dalyvauti nuotoliniame darbo pokalbyje su darbuotojų atrankos komanda';
const longTitle = 'Инженер распределённых систем для международной платформы';
const titleLabel = 'Nurodykite pagrindines profesines pareigas, kurias norėtumėte eiti kitame darbe';
const field = (label, control, attrs = '') => `<div class="w-full max-w-xl"><FormField label="${label}" ${attrs}>${control}</FormField></div>`;
const textField = '<FormInput v-model="value" placeholder="e.g. Backend developer" :maxlength="150" />';
const columns = [
    { key: 'title', label: 'Vacancy', sortable: true }, { key: 'status', label: 'Status' },
    { key: 'applications', label: 'Applications', align: 'right', sortable: true },
];
const table = (rows) => ({
    template: '<UiDataTable caption="Company vacancies" :columns="columns" :rows="rows" :sort="sort" @sort="sort = $event" empty-title="No vacancies" empty-message="Publish a vacancy to receive applications."><template #cell-status="{ value }"><UiStatusBadge :status="value" /></template></UiDataTable>',
    values: { rows, columns },
});
const jobHeader = (title) => ({
    template: '<JobHeader :title="title" :company="company" place="Vilnius, Lithuania" :labels="[\'Hybrid\']" preview><JobSalary :source="salary" compact /></JobHeader>',
    values: { title, company: { name: 'Baltic Systems Lab', verified: true }, salary: { min: '2500.01', max: '3200.00', currency: 'EUR', period: 'monthly', basis: 'gross' } },
});
const branches = (title, names, kind, firstId) => ({
    template: '<JobDiscoveryBranches :title="title" :nodes="nodes" heading />',
    values: { title, nodes: names.map(([name, jobs_count], index) => ({ id: firstId + index, kind, name, description: null, jobs_count })) },
});
const grid = '<UiGrid :columns="2" min-width="14rem" :gap="2"><UiCard title="Applications">12 received</UiCard><UiCard title="Interviews">4 scheduled</UiCard></UiGrid>';
const dialog = (tag, trigger, title) => `<UiButton @click="open = true">${trigger}</UiButton><${tag} v-model:open="open" title="${title}" description="System design with the backend team."><template #footer="{ close }"><UiButton data-autofocus @click="close()">Done</UiButton></template></${tag}>`;

export const fixtures = {
    button: '<UiButton>' + button + '</UiButton>',
    'button-long-mobile': '<UiButton>' + longButton + '</UiButton>',
    'input-localized-mobile': field(titleLabel, textField, 'required description="Šis pavadinimas bus rodomas jūsų profesiniame profilyje."'),
    'table-empty': table([]),
    'job-header': jobHeader('Platform engineer'),
    'job-header-long-mobile': jobHeader(longTitle),
    'discovery-regions': branches('Regions', [['Vilnius County', 21], ['Kaunas County', 8], ['Klaipėda County', 4]], 'regions', 1),
    'discovery-long-mobile': branches('Подкатегории', [['Разработка распределённых систем и инфраструктуры', 35], ['Международная информационная безопасность', 7]], 'subcategories', 4),
    grid,
    stack: '<UiStack><UiText>Interview</UiText><UiText>Job offer</UiText></UiStack>',
    skeleton: '<UiSkeleton />',
    'loading-form': '<UiLoadingState label="Loading vacancies" layout="form" />',
    search: { template: field('Search vacancies', '<FormSearchInput v-model="value" />'), values: { value: 'Platform engineer' } },
    image: field('Profile photo', '<FormImageUpload v-model="value" accept="image/png,image/jpeg,image/webp" preview-label="Profile photo preview" />'),
    'field-errors': {
        template: '<FormErrorSummary :errors="errors" :field-ids="ids" focus-on-error /><FormField v-for="(label, name) in labels" :key="name" :id="ids[name]" :label="label" :error="errors[name]"><FormInput /></FormField>',
        values: { labels: { title: 'Vacancy title', email: 'Recruiter email' }, ids: { title: 'title', email: 'email' }, errors: { title: ['Enter a vacancy title.'], email: ['Enter the recruiter’s work email address.'] } },
    },
    alerts: '<UiStack><UiAlert variant="success" title="Application sent" /><UiAlert variant="warning" title="Complete your profile" /><UiAlert variant="danger" title="Changes could not be saved" announce /></UiStack>',
    statuses: '<UiStatusBadge status="hired" /><UiStatusBadge status="rejected" />',
    calendar: {
        template: '<UiCalendar v-model="value" locale="en-GB" initial-month="2026-05-18" :events="events" label="Interview calendar" />',
        values: { value: '2026-05-18', events: [{ id: 'screening', date: '2026-05-18', label: 'Recruiter screening' }] },
    },
    notice: '<UiAlert dismissible title="Bestätigung des geänderten Vorstellungsgesprächstermins" message="Please respond by Wednesday." />',
    modal: dialog('UiModal', 'View interview details', 'Interview details'),
    drawer: dialog('UiDrawer', 'Open candidate details', 'Candidate details'),
    sheet: dialog('UiSheet', 'View interview invitation', 'Interview invitation'),
    confirmation: '<UiButton @click="open=true">Delete vacancy</UiButton><UiConfirmDialog v-model:open="open" title="Delete draft vacancy?" confirm-label="Delete draft" />',
    commands: '<UiButton @click="open=true">Search workspace</UiButton><UiCommandPalette v-model:open="open" title="Find a workspace command" :items="[{id: 1, label: \'Interview calendar\'}]" />',
    popover: '<UiPopover label="Salary details">Gross salary, before taxes and pension contributions.</UiPopover>',
    headings: '<UiStack><UiHeading as="h1" size="xl">Your career workspace</UiHeading><UiHeading as="h2" size="lg">Applications</UiHeading><UiHeading as="h3" size="md">Awaiting a reply</UiHeading><UiHeading as="h4" size="sm">Application history</UiHeading></UiStack>',
    text: '<UiStack><UiText>System design with the backend team</UiText><UiText size="sm" weight="medium">Please join via the calendar invitation.</UiText><UiText as="small" size="xs">09:00</UiText></UiStack>',
    actions: '<UiStack direction="row" align="center" wrap><UiButton size="sm">Save</UiButton><UiButton variant="secondary">Preview</UiButton><UiButton variant="ghost" size="lg">Cancel</UiButton><UiButton variant="danger"><template #leading><UiIcon name="delete" size="button" /></template>Delete draft</UiButton></UiStack>',
    input: field('Professional title', textField, 'required'),
    table: table([{ id: 1, title: 'Backend developer', status: 'active', applications: 11 }]),
    'icon-sizes': '<UiIcon v-for="size in [\'inline\',\'button\',\'navigation\',\'primary\']" :size="size" name="location" />',
    'icon-labels': '<UiIcon name="work-from-home" label="Work from home" /><UiIcon name="remote" label="Remote work" /><UiIcon name="keyboard-help" label="Keyboard shortcuts" />',
    avatars: '<UiAvatar v-for="size in [\'sm\',\'md\',\'lg\',\'xl\',\'2xl\']" :size="size" name="Asta Vilkaitė" />',
    card: '<UiCard title="Interview details">System design with the backend team</UiCard>',
    dropdown: '<UiDropdown label="Vacancy actions" :items="[{ id: \'edit\', label: \'Edit vacancy\' }]" />',
    tooltip: '<UiTooltip label="About recruiter notes" text="Only authorized members can see recruiter notes." />',
    'tooltip-trigger': '<UiTooltip placement="bottom" text="Zugriff auf vertrauliche Bewerbungsunterlagen"><template #default="{ attrs }"><UiButton v-bind="attrs" variant="secondary">Access details</UiButton></template></UiTooltip>',
    checkbox: field('Email preferences', '<FormCheckbox v-model="value" label="Send a weekly summary of saved vacancies" />'),
    select: field('Work format', '<FormSelect v-model="value" :options="[{value: \'hybrid\', label: \'Hybrid\'}]" />'),
};

// Exercise the rest of the shared UI and form library with the same narrow-screen text expansion.
Object.assign(fixtures, {
    accordion: '<UiAccordion :items="[{ id: 1, title: \'Hiring process\', content: \'Interview with the team\' }]" />',
    badge: '<UiBadge>New application</UiBadge>',
    breadcrumbs: '<UiBreadcrumbs :items="[{ label: \'Home\', to: \'/\' }, { label: \'Vacancies\' }]" />',
    chart: '<UiChart title="Applications per day" :data="[{label: \'Monday\', value: 12}]" show-table />',
    container: '<UiContainer size="page">Company dashboard</UiContainer>',
    descriptions: '<UiDescriptionList :items="[{label: \'Location\', value: \'Vilnius\'}]" />',
    divider: '<UiDivider>More information</UiDivider>',
    'dropdown-item': '<UiDropdownItem :item="{ id: \'copy\', label: \'Copy vacancy\' }" />',
    empty: '<UiEmptyState title="No applications yet" message="Review your published vacancies." />',
    error: '<UiErrorState title="Applications unavailable" message="Try loading this page again." />',
    'icon-action': '<UiIconButton icon="search" label="Find applications" />',
    'company-image': '<UiImage src="/pwa/icon-192.png" alt="Company profile photo" />',
    board: '<UiKanbanBoard :columns="[{ id: \'interview\', title: \'Interview\', cards: [{ id: 1, title: \'Hiring team\' }] }]" />',
    link: '<UiLink href="/">My applications</UiLink>',
    pagination: '<UiPagination :page="1" :last-page="4" />',
    progress: '<UiProgress label="Resume completeness" :value="60" />',
    spinner: '<UiSpinner label="Checking your application" />',
    statistic: '<UiStatCard label="Open positions" :value="4" />',
    tabs: '<UiTabs model-value="profile" :items="[{id: \'profile\', label: \'Profile\'}, {id: \'applications\', label: \'Applications\'}]" />',
    timeline: '<UiTimeline :items="[{id: 1, title: \'Application received\', description: \'Review pending\'}]" />',
    toast: '<UiToast title="Your vacancy has been saved" message="You can now preview the result." />',
    stepper: '<FormStepper :steps="[{ id: \'job\', label: \'Job details\' }, { id: \'salary\', label: \'Salary information\' }]" />',
    'field-label': '<FormLabel for="email">Recruiter email</FormLabel>',
    'field-description': '<FormDescription>Enter the company email address</FormDescription>',
    'field-error': '<FormError>Complete the required fields</FormError>',
});

const formControls = {
    FormTextarea: 'Describe this vacancy', FormCombobox: 'Occupation', FormMultiSelect: 'Work locations',
    FormRadioGroup: 'Preferred schedule', FormSwitch: 'Notify me about offers', FormDatePicker: 'Starting date',
    FormDateRangePicker: 'Availability period', FormTimePicker: 'Interview time', FormPhoneInput: 'Phone number',
    FormEmailInput: 'Recruiter email', FormPasswordInput: 'Password', FormNumberInput: 'Number of positions',
    FormCurrencyInput: 'Salary currency', FormSalaryRange: 'Salary range', FormFileUpload: 'Attach a resume',
    FormRichTextEditor: 'Responsibilities', FormTagInput: 'Skills', FormSkillsSelect: 'Select your skills',
    FormLanguageSelect: 'Spoken languages', FormLocationSelect: 'Work location',
};
for (const [component, label] of Object.entries(formControls)) {
    fixtures[component] = field(label, `<${component} />`);
}

export async function mount(page, id) {
    if (!fixtures[id]) throw new Error('Unknown component fixture ' + id);
    if (!page.url().startsWith('http')) await page.goto('/');
    await page.waitForFunction(() => typeof window.mountComponent === 'function');
    const config = fixtures[id];
    await page.evaluate((fixture) => window.mountComponent(fixture), typeof config === 'string' ? { template: config } : config);
}
