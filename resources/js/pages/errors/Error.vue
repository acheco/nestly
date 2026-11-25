<script lang="ts">
import { t } from '@/lib/i18n';

type ErrorStatus = 403 | 404 | 500;

type ErrorText = {
    title: string;
    description: string;
};

// Module scope, because defineOptions() below is hoisted out of setup() and cannot see setup
// variables. Literal keys, so the translation guards can find them (D-091).
function errorText(status: ErrorStatus): ErrorText {
    switch (status) {
        case 403:
            return {
                title: t('Access denied'),
                description: t('You do not have permission to view this page.'),
            };
        case 404:
            return {
                title: t('Page not found'),
                description: t('The page you are looking for does not exist.'),
            };
        default:
            return {
                title: t('Something went wrong'),
                description: t('Please try again in a few minutes.'),
            };
    }
}
</script>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import TextLink from '@/components/TextLink.vue';
import { home } from '@/routes';

const props = defineProps<{
    status: ErrorStatus;
}>();

defineOptions({
    layout: (layoutProps: { status: ErrorStatus }) =>
        errorText(layoutProps.status),
});

const text = computed(() => errorText(props.status));
</script>

<template>
    <Head :title="text.title" />

    <!-- R11: "/" takes a signed-in user to their team's home and a guest to the login. -->
    <div class="text-center">
        <TextLink :href="home()">{{ t('Go to home') }}</TextLink>
    </div>
</template>
