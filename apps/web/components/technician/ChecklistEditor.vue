<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ChecklistItem } from '../../types/api';
import { MAX_CHECKLIST_ITEMS, checklistProgress, newChecklistItem } from '../../utils/fieldOrders';

interface Props {
    items: ChecklistItem[];
    disabled?: boolean;
    error?: string | null;
}

const props = withDefaults(defineProps<Props>(), {
    disabled: false,
    error: null,
});

const emit = defineEmits<{
    (e: 'update', items: ChecklistItem[]): void;
}>();

const newLabel = ref('');
const progress = computed(() => checklistProgress(props.items));
const canAdd = computed(() => !props.disabled && props.items.length < MAX_CHECKLIST_ITEMS);

function toggle(index: number): void {
    emit(
        'update',
        props.items.map((item, position) => (position === index ? { ...item, checked: !item.checked } : item))
    );
}

function changeNote(index: number, note: string): void {
    emit(
        'update',
        props.items.map((item, position) => (position === index ? { ...item, note: note === '' ? null : note } : item))
    );
}

function remove(index: number): void {
    emit(
        'update',
        props.items.filter((_, position) => position !== index)
    );
}

function add(): void {
    const label = newLabel.value.trim();

    if (label === '') {
        return;
    }

    emit('update', [...props.items, newChecklistItem(label)]);

    newLabel.value = '';
}
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('technician.checklist.heading')">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                {{ $t('technician.checklist.heading') }}
            </h2>
            <span v-if="items.length > 0" data-test="checklist-progress" class="text-sm text-slate-500">
                {{ $t('technician.checklist.progress', { done: progress.done, total: progress.total }) }}
            </span>
        </div>

        <p v-if="items.length === 0" data-test="checklist-empty" class="text-sm text-slate-500">
            {{ $t('technician.checklist.empty') }}
        </p>

        <ul class="space-y-2">
            <li
                v-for="(item, index) in items"
                :key="item.id ?? `${index}-${item.label}`"
                data-test="checklist-item"
                class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
            >
                <div class="flex items-start gap-3">
                    <label class="flex min-h-12 flex-1 cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            data-test="checklist-check"
                            class="h-6 w-6 shrink-0 rounded border-slate-300"
                            :checked="item.checked"
                            :disabled="disabled"
                            @change="toggle(index)"
                        />
                        <span
                            :class="[
                                'text-base break-words',
                                {
                                    'text-slate-400 line-through': item.checked,
                                    'text-slate-900 dark:text-slate-100': !item.checked,
                                },
                            ]"
                        >
                            {{ item.label }}
                            <span
                                v-if="item.required"
                                class="text-xs font-semibold text-red-600"
                                :title="$t('technician.checklist.required')"
                            >
                                *
                            </span>
                        </span>
                    </label>
                    <button
                        v-if="!disabled"
                        type="button"
                        data-test="checklist-remove"
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:text-red-600"
                        :aria-label="$t('technician.checklist.remove', { label: item.label })"
                        @click="remove(index)"
                    >
                        <iconify-icon icon="tabler:trash" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                    </button>
                </div>
                <input
                    type="text"
                    data-test="checklist-note"
                    class="app-input mt-2 min-h-11"
                    maxlength="1000"
                    :value="item.note ?? ''"
                    :disabled="disabled"
                    :placeholder="$t('technician.checklist.notePlaceholder')"
                    :aria-label="$t('technician.checklist.note', { label: item.label })"
                    @change="changeNote(index, ($event.target as HTMLInputElement).value)"
                />
            </li>
        </ul>

        <form v-if="canAdd" class="flex gap-2" @submit.prevent="add">
            <input
                v-model="newLabel"
                type="text"
                data-test="checklist-new"
                class="app-input min-h-12 flex-1"
                maxlength="255"
                :placeholder="$t('technician.checklist.newPlaceholder')"
                :aria-label="$t('technician.checklist.newLabel')"
            />
            <button
                type="submit"
                data-test="checklist-add"
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-white disabled:opacity-40"
                :disabled="newLabel.trim() === ''"
                :aria-label="$t('technician.checklist.add')"
            >
                <iconify-icon icon="tabler:plus" class="h-6 w-6" aria-hidden="true"></iconify-icon>
            </button>
        </form>

        <p v-if="error" role="alert" data-test="checklist-error" class="text-sm text-red-600">{{ error }}</p>
    </section>
</template>
