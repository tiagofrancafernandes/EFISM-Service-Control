<script setup lang="ts">
interface Props {
    modelValue: string;
}

defineProps<Props>();

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

function handleInput(event: Event): void {
    emit('update:modelValue', (event.target as HTMLInputElement).value);
}

function clear(): void {
    emit('update:modelValue', '');
}
</script>

<template>
    <form role="search" class="relative" @submit.prevent>
        <label for="faq-search" class="sr-only">{{ $t('search.label') }}</label>
        <iconify-icon
            icon="tabler:search"
            class="pointer-events-none absolute top-1/2 left-4 h-5 w-5 -translate-y-1/2 text-xl text-slate-500"
        ></iconify-icon>
        <input
            id="faq-search"
            :value="modelValue"
            type="search"
            autocomplete="off"
            :placeholder="$t('search.placeholder')"
            class="focus-ring-light w-full rounded-xl border-0 bg-white py-4 pr-12 pl-12 text-base text-slate-900 shadow-lg placeholder:text-slate-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
            data-test="search-input"
            @input="handleInput"
        />
        <button
            v-if="modelValue !== ''"
            type="button"
            class="focus-ring absolute top-1/2 right-3 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full text-slate-600 hover:bg-slate-100"
            :aria-label="$t('search.clear')"
            data-test="search-clear"
            @click="clear"
        >
            <iconify-icon icon="tabler:x" class="h-4 w-4 text-base"></iconify-icon>
        </button>
    </form>
</template>
