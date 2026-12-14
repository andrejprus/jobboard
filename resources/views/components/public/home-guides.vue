<script setup>
defineProps(['labels', 'lang']);
</script>

<template>
    <section class="ui-surface home-guides" aria-labelledby="home-guides">
        <h2 class="ui-heading" id="home-guides" data-size="lg">{{ labels['home.guides'] }}</h2>
        <div class="home-guide-notes">
            <article v-for="guide in [
                { icon: 'resume', title: 'home.guides.resumeTitle', body: 'home.guides.resumeText' },
                { icon: 'briefcase', title: 'home.guides.jobTitle', body: 'home.guides.jobText' }
            ]" :key="guide.title" class="home-tip">
                <span class="home-tip-paper" aria-hidden="true"><LucideIcon :name="guide.icon" :size="24" /></span>
                <h3 class="ui-heading" data-size="sm">{{ labels[guide.title] }}</h3>
                <p>{{ labels[guide.body] }}</p>
            </article>
        </div>
        <section class="home-guides-faq" aria-labelledby="home-faq">
            <div>
                <h3 id="home-faq" class="ui-heading" data-size="sm">{{ labels['navigation.footer.help'] }}</h3>
                <p class="mt-1 text-secondary">{{ labels['public.contact.faqHelp'] }}</p>
            </div>
            <UiAction icon="help" :href="route('web.public.faq', lang)" data-variant="secondary">{{ labels['public.faq.open'] }}</UiAction>
        </section>
    </section>
</template>
