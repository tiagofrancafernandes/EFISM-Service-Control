<script setup lang="ts">
import type { MappedApiError } from '../utils/apiError';

interface Props {
    error: MappedApiError | null;
}

defineProps<Props>();
</script>

<template>
    <div
        v-if="error"
        role="alert"
        class="flex items-start gap-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
    >
        <iconify-icon icon="tabler:alert-circle" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></iconify-icon>
        <p>
            <span>{{ $t(error.messageKey) }}</span>
            <span v-if="error.kind === 'validation' && error.serverMessage" class="block text-xs opacity-90">
                {{ error.serverMessage }}
            </span>
        </p>
    </div>
</template>
