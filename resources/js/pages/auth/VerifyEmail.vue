<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AuthStatus from '@/components/AuthStatus.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: t('Email verification'),
        description: t(
            'Please verify your email address by clicking on the link we just emailed to you.',
        ),
    },
});

const props = defineProps<{
    status?: string;
}>();

// Fortify sends a code for the resent link; any other status (the session-expired notice of
// D-107) is already translated.
const statusMessage = computed(() =>
    props.status === 'verification-link-sent'
        ? t(
              'A new verification link has been sent to the email address you provided during registration.',
          )
        : props.status,
);
</script>

<template>
    <Head :title="t('Email verification')" />

    <AuthStatus :message="statusMessage" />

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            {{ t('Resend verification email') }}
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            {{ t('Log out') }}
        </TextLink>
    </Form>
</template>
