<script setup lang="ts">
import { useSubscription } from '@saas/ui';

const { isReadOnly, showWarningBanner, warningMessage, dismissWarning } = useSubscription();
</script>

<template>
    <div>
        <div
            v-if="showWarningBanner"
            class="flex items-center justify-between bg-amber-500 px-4 py-2 text-sm font-medium text-white shadow-sm"
        >
            <div class="flex items-center gap-2">
                <iconify-icon icon="tabler:alert-triangle" class="h-5 w-5 text-white"></iconify-icon>
                <span>{{ warningMessage || $t('banners.graceWarningDefault') }}</span>
            </div>
            <button
                type="button"
                class="text-xs uppercase tracking-wider underline hover:opacity-80"
                @click="dismissWarning"
            >
                {{ $t('banners.dismiss') }}
            </button>
        </div>

        <div
            v-if="isReadOnly"
            class="flex items-center justify-between bg-red-600 px-4 py-2 text-sm font-medium text-white shadow-sm"
        >
            <div class="flex items-center gap-2">
                <iconify-icon icon="tabler:lock" class="h-5 w-5 text-white"></iconify-icon>
                <span>{{ $t('banners.readOnly') }}</span>
            </div>
            <a
                href="#billing"
                class="rounded bg-white/20 px-3 py-1 text-xs font-semibold uppercase tracking-wider hover:bg-white/30"
            >
                {{ $t('banners.renewNow') }}
            </a>
        </div>
    </div>
</template>
