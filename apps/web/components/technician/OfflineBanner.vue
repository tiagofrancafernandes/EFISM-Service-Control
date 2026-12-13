<script setup lang="ts">
import { useOnlineStatus } from '../../composables/useOnlineStatus';

const { isOnline } = useOnlineStatus();
</script>

<template>
    <p
        v-if="!isOnline"
        role="status"
        data-test="offline-banner"
        class="flex items-center gap-2 bg-amber-100 px-4 py-2 text-sm font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200"
    >
        <iconify-icon icon="tabler:wifi-off" class="h-5 w-5 shrink-0" aria-hidden="true"></iconify-icon>
        {{ $t('technician.offline') }}
    </p>
</template>
