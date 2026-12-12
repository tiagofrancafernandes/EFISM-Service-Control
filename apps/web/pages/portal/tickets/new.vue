<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { BaseButton } from '@saas/ui';
import AppField from '../../../components/AppField.vue';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import FaqSuggestions from '../../../components/portal/FaqSuggestions.vue';
import { usePortalApi } from '../../../composables/usePortalApi';
import { MAX_DESCRIPTION_LENGTH, MAX_TITLE_LENGTH, useNewTicket } from '../../../composables/usePortalNewTicket';
import { MAX_REPLY_FILES } from '../../../composables/useTicketTimeline';
import { TICKET_PRIORITIES } from '../../../types/api';
import { formatFileSize } from '../../../utils/format';

definePageMeta({ layout: 'client' });

const router = useRouter();
const state = useNewTicket(usePortalApi());

const errorKey = computed(() => state.errors.value.files ?? null);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;

    state.addFiles(Array.from(input.files ?? []));

    input.value = '';
}

async function finish(result: Awaited<ReturnType<typeof state.submit>>): Promise<void> {
    if (result === null) {
        return;
    }

    const query: Record<string, string> = { created: '1' };

    if (result.failedFiles.length > 0) {
        query.uploadFailed = '1';
    }

    await router.push({ path: `/portal/tickets/${result.ticket.id}`, query });
}

async function onSubmit(): Promise<void> {
    await finish(await state.submit());
}

async function onContinue(): Promise<void> {
    await finish(await state.confirmSubmit());
}

async function onSolved(): Promise<void> {
    await router.push('/portal');
}

onMounted(state.loadCategories);
</script>

<template>
    <section class="mx-auto max-w-2xl space-y-4">
        <NuxtLink
            to="/portal"
            class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.new.back') }}
        </NuxtLink>

        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('portal.new.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t('portal.new.subtitle') }}</p>
        </header>

        <p
            v-if="!state.isLinkedToCustomer.value"
            role="alert"
            data-test="not-linked"
            class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
        >
            {{ $t('portal.new.notLinked') }}
        </p>

        <form class="app-card space-y-4 p-4 sm:p-6" novalidate @submit.prevent="onSubmit">
            <AppField id="new-title" :label="$t('portal.new.fields.title')" :error="state.errors.value.title" required>
                <template #default="{ invalid, describedBy }">
                    <input
                        id="new-title"
                        v-model="state.form.value.title"
                        type="text"
                        class="app-input"
                        :maxlength="MAX_TITLE_LENGTH"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                        :placeholder="$t('portal.new.placeholders.title')"
                    />
                </template>
            </AppField>

            <FaqSuggestions
                :articles="state.suggestions.value"
                :is-confirming="state.isReviewingSuggestions.value"
                :is-submitting="state.isSubmitting.value"
                @solved="onSolved"
                @continue="onContinue"
            />

            <AppField
                id="new-description"
                :label="$t('portal.new.fields.description')"
                :error="state.errors.value.description"
                :hint="$t('portal.new.hints.description')"
                required
            >
                <template #default="{ invalid, describedBy }">
                    <textarea
                        id="new-description"
                        v-model="state.form.value.description"
                        rows="6"
                        class="app-input"
                        :maxlength="MAX_DESCRIPTION_LENGTH"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                        :placeholder="$t('portal.new.placeholders.description')"
                    ></textarea>
                </template>
            </AppField>

            <div class="grid gap-4 sm:grid-cols-2">
                <AppField
                    v-if="state.categories.value.length > 0"
                    id="new-category"
                    :label="$t('portal.new.fields.category')"
                    :error="state.errors.value.categoryId"
                >
                    <template #default="{ invalid, describedBy }">
                        <select
                            id="new-category"
                            v-model="state.form.value.categoryId"
                            class="app-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        >
                            <option value="">{{ $t('common.select') }}</option>
                            <option v-for="category in state.categories.value" :key="category.id" :value="category.id">
                                {{ category.name }}
                            </option>
                        </select>
                    </template>
                </AppField>

                <AppField
                    id="new-priority"
                    :label="$t('portal.new.fields.priority')"
                    :error="state.errors.value.priority"
                    :hint="$t('portal.new.hints.priority')"
                >
                    <template #default="{ invalid, describedBy }">
                        <select
                            id="new-priority"
                            v-model="state.form.value.priority"
                            class="app-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        >
                            <option v-for="priority in TICKET_PRIORITIES" :key="priority" :value="priority">
                                {{ $t(`ticket.priority.${priority}`) }}
                            </option>
                        </select>
                    </template>
                </AppField>
            </div>

            <div class="space-y-2">
                <label
                    class="inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
                >
                    <iconify-icon icon="tabler:paperclip" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                    {{ $t('composer.attach', { max: MAX_REPLY_FILES }) }}
                    <input
                        type="file"
                        multiple
                        class="sr-only"
                        data-test="new-files"
                        :disabled="state.files.value.length >= MAX_REPLY_FILES"
                        @change="onFiles"
                    />
                </label>
                <p class="text-xs text-slate-500">{{ $t('portal.new.hints.files') }}</p>
                <ul v-if="state.files.value.length > 0" class="flex flex-wrap gap-2">
                    <li
                        v-for="(file, index) in state.files.value"
                        :key="`${file.name}-${index}`"
                        data-test="new-file"
                        class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800"
                    >
                        {{ file.name }} ({{ formatFileSize(file.size) }})
                        <button
                            type="button"
                            :aria-label="$t('composer.removeFile', { name: file.name })"
                            @click="state.removeFile(index)"
                        >
                            <iconify-icon icon="tabler:x" class="h-3 w-3" aria-hidden="true"></iconify-icon>
                        </button>
                    </li>
                </ul>
                <p v-if="errorKey" role="alert" data-test="files-error" class="text-xs text-red-600">
                    {{ $t(errorKey) }}
                </p>
            </div>

            <ErrorNotice :error="state.submitError.value" />

            <div class="flex justify-end">
                <BaseButton
                    type="submit"
                    icon="tabler:send"
                    data-test="new-submit"
                    :loading="state.isSubmitting.value"
                    :disabled="!state.canCreate.value || !state.isLinkedToCustomer.value"
                >
                    {{ $t('portal.new.submit') }}
                </BaseButton>
            </div>
        </form>
    </section>
</template>
