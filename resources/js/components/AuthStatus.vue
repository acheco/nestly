<script setup lang="ts">
// D-107: the inline status of every authentication screen (D-104: they show no toasts). The
// message is already translated by whoever sends it.
defineProps<{
    message?: string | null;
}>();
</script>

<template>
    <p
        v-if="message"
        role="status"
        class="text-muted-foreground mb-4 text-center text-sm font-medium"
    >
        {{ message }}
    </p>
</template>
