<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

interface Props {
    open: boolean;
    title: string;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const panel = ref<HTMLElement | null>(null);

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        emit('close');
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (!isOpen) {
            document.removeEventListener('keydown', onKeydown);

            return;
        }

        document.addEventListener('keydown', onKeydown);

        await nextTick();

        panel.value?.focus();
    },
    { immediate: true }
);

onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body" :disabled="true">
        <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4">
            <div class="absolute inset-0 bg-slate-900/50" aria-hidden="true" @click="emit('close')"></div>
            <div
                ref="panel"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                tabindex="-1"
                class="relative flex max-h-[92vh] w-full flex-col rounded-t-xl bg-white shadow-xl focus:outline-none sm:max-w-2xl sm:rounded-xl dark:bg-slate-900"
            >
                <header
                    class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800"
                >
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ title }}</h2>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                        :aria-label="$t('common.close')"
                        @click="emit('close')"
                    >
                        <iconify-icon icon="tabler:x" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                    </button>
                </header>
                <div class="overflow-y-auto px-5 py-4">
                    <slot />
                </div>
            </div>
        </div>
    </Teleport>
</template>
