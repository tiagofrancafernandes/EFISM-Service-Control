<script setup lang="ts">
interface Props {
    variant: 'loading' | 'empty' | 'error';
    title?: string;
    hint?: string;
    retryLabel?: string;
}

withDefaults(defineProps<Props>(), {
    title: '',
    hint: '',
    retryLabel: '',
});

const emit = defineEmits<{
    (event: 'retry'): void;
}>();
</script>

<template>
    <div
        v-if="variant === 'loading'"
        class="space-y-3"
        role="status"
        aria-live="polite"
        aria-busy="true"
        data-test="state-loading"
    >
        <span class="sr-only">{{ title || $t('state.loading') }}</span>
        <div v-for="index in 3" :key="index" class="animate-pulse rounded-lg border border-slate-200 p-5">
            <div class="h-4 w-2/5 rounded bg-slate-200"></div>
            <div class="mt-3 h-3 w-4/5 rounded bg-slate-100"></div>
        </div>
    </div>

    <div
        v-else
        :class="[
            'rounded-xl border border-dashed p-8 text-center sm:p-10',
            {
                'border-slate-300 bg-slate-50': variant === 'empty',
                'border-red-300 bg-red-50': variant === 'error',
            },
        ]"
        :role="variant === 'error' ? 'alert' : 'status'"
        :data-test="`state-${variant}`"
    >
        <iconify-icon
            :icon="variant === 'error' ? 'tabler:alert-triangle' : 'tabler:file-search'"
            :class="[
                'mx-auto mb-3 h-10 w-10 text-4xl',
                {
                    'text-slate-500': variant === 'empty',
                    'text-red-700': variant === 'error',
                },
            ]"
        ></iconify-icon>
        <p class="text-base font-semibold text-slate-900">{{ title }}</p>
        <p v-if="hint" class="mx-auto mt-1.5 max-w-md text-sm text-slate-700">{{ hint }}</p>
        <button
            v-if="variant === 'error' && retryLabel"
            type="button"
            class="focus-ring mt-5 inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-blue-800"
            data-test="state-retry"
            @click="emit('retry')"
        >
            <iconify-icon icon="tabler:refresh" class="h-4 w-4 text-base"></iconify-icon>
            {{ retryLabel }}
        </button>
    </div>
</template>
