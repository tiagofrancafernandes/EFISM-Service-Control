<script setup lang="ts">
import { BaseButton } from '@saas/ui';
import { ref } from 'vue';
import type { PaginationMeta } from '../../types/api';
import type { MappedApiError } from '../../utils/apiError';
import ErrorNotice from '../ErrorNotice.vue';
import PaginationBar from '../PaginationBar.vue';

interface Props {
    title: string;
    subtitle?: string;
    isLoading: boolean;
    isEmpty: boolean;
    error: MappedApiError | null;
    canCreate: boolean;
    createLabel?: string;
    searchable?: boolean;
    meta?: PaginationMeta | null;
}

withDefaults(defineProps<Props>(), {
    subtitle: '',
    createLabel: '',
    searchable: true,
    meta: null,
});

const emit = defineEmits<{
    (e: 'create'): void;
    (e: 'search', value: string): void;
    (e: 'page', value: number): void;
}>();

const draft = ref('');
</script>

<template>
    <section class="space-y-4">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1 text-sm text-slate-500">{{ subtitle }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
                <BaseButton v-if="canCreate" data-test="create" icon="tabler:plus" @click="emit('create')">
                    {{ createLabel || $t('common.new') }}
                </BaseButton>
            </div>
        </header>

        <form v-if="searchable" role="search" class="flex gap-2" @submit.prevent="emit('search', draft)">
            <label for="admin-search" class="sr-only">{{ $t('common.search') }}</label>
            <input
                id="admin-search"
                v-model="draft"
                type="search"
                class="app-input max-w-sm"
                :placeholder="$t('common.search')"
            />
            <BaseButton type="submit" variant="secondary" icon="tabler:search">{{ $t('common.search') }}</BaseButton>
        </form>

        <slot name="notice" />

        <ErrorNotice :error="error" />

        <p v-if="isLoading" role="status" class="py-8 text-center text-sm text-slate-500">
            {{ $t('common.loading') }}
        </p>

        <p
            v-else-if="isEmpty && !error"
            data-test="empty"
            class="app-card px-4 py-12 text-center text-sm text-slate-500"
        >
            {{ $t('common.empty') }}
        </p>

        <div v-else-if="!error" class="app-card overflow-x-auto">
            <slot />
        </div>

        <PaginationBar :meta="meta" @change="emit('page', $event)" />

        <slot name="modals" />
    </section>
</template>
