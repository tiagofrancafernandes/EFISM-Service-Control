<script setup lang="ts">
import { ref } from 'vue';

interface Props {
    tags: string[];
    canEdit: boolean;
    isBusy?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    isBusy: false,
});

const emit = defineEmits<{
    (e: 'update', tags: string[]): void;
}>();

const MAX_TAGS = 20;

const draft = ref('');

function add(): void {
    const name = draft.value.trim();

    draft.value = '';

    if (name === '' || props.tags.includes(name) || props.tags.length >= MAX_TAGS) {
        return;
    }

    emit('update', [...props.tags, name]);
}

function remove(tag: string): void {
    emit(
        'update',
        props.tags.filter((item) => item !== tag)
    );
}
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('tags.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $t('tags.heading') }}</h2>

        <p v-if="tags.length === 0" class="text-sm text-slate-500">{{ $t('tags.empty') }}</p>

        <ul class="flex flex-wrap gap-1.5">
            <li
                v-for="tag in tags"
                :key="tag"
                data-test="tag"
                class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-950 dark:text-blue-300"
            >
                {{ tag }}
                <button
                    v-if="canEdit"
                    type="button"
                    data-test="tag-remove"
                    :disabled="isBusy"
                    :aria-label="$t('tags.remove', { tag })"
                    @click="remove(tag)"
                >
                    <iconify-icon icon="tabler:x" class="h-3 w-3" aria-hidden="true"></iconify-icon>
                </button>
            </li>
        </ul>

        <form v-if="canEdit" class="flex gap-2" @submit.prevent="add">
            <label for="new-tag" class="sr-only">{{ $t('tags.add') }}</label>
            <input
                id="new-tag"
                v-model="draft"
                type="text"
                maxlength="100"
                class="app-input"
                :placeholder="$t('tags.placeholder')"
                :disabled="isBusy"
            />
            <button
                type="submit"
                data-test="tag-add"
                class="rounded-lg bg-slate-100 px-3 text-sm font-medium hover:bg-slate-200 disabled:opacity-50 dark:bg-slate-800 dark:hover:bg-slate-700"
                :disabled="isBusy || draft.trim() === ''"
            >
                {{ $t('tags.add') }}
            </button>
        </form>
    </section>
</template>
