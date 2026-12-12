<script setup lang="ts">
import { computed } from 'vue';
import { BaseButton, useAuthSession } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import AppField from '../../components/AppField.vue';
import ErrorNotice from '../../components/ErrorNotice.vue';
import PortalProgress from '../../components/portal/PortalProgress.vue';
import TicketPriorityBadge from '../../components/tickets/TicketPriorityBadge.vue';
import TicketStatusBadge from '../../components/tickets/TicketStatusBadge.vue';
import TicketTimeline from '../../components/tickets/TicketTimeline.vue';
import { usePortalApi } from '../../composables/usePortalApi';
import { useProtocolLookup } from '../../composables/useProtocolLookup';
import { formatDateTime } from '../../utils/format';
import { resolvePortalProgress } from '../../utils/portalProgress';
import { publicEntriesToTimeline } from '../../utils/portalTimeline';

definePageMeta({ layout: 'client' });

const { locale, t } = useI18n();
const { user } = useAuthSession();

const lookup = useProtocolLookup(usePortalApi(), user.value?.email ?? '');

const result = lookup.result;
const progress = computed(() => {
    if (result.value === null) {
        return null;
    }

    return resolvePortalProgress(result.value.status);
});
const entries = computed(() => {
    if (result.value === null) {
        return [];
    }

    return publicEntriesToTimeline(result.value.timeline, {
        client: t('portal.lookup.authorClient'),
        staff: t('portal.lookup.authorStaff'),
    });
});
</script>

<template>
    <section class="mx-auto max-w-2xl space-y-4">
        <NuxtLink
            to="/portal"
            class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.detail.back') }}
        </NuxtLink>

        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('portal.lookup.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t('portal.lookup.subtitle') }}</p>
        </header>

        <form class="app-card space-y-4 p-4 sm:p-6" novalidate @submit.prevent="lookup.search">
            <AppField
                id="lookup-protocol"
                :label="$t('portal.lookup.protocol')"
                :error="lookup.errors.value.protocol"
                required
            >
                <template #default="{ invalid, describedBy }">
                    <input
                        id="lookup-protocol"
                        v-model="lookup.protocol.value"
                        type="text"
                        class="app-input font-mono"
                        placeholder="2026-000001"
                        autocomplete="off"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </template>
            </AppField>

            <div role="radiogroup" :aria-label="$t('portal.lookup.proofLabel')" class="flex flex-wrap gap-4 text-sm">
                <label class="inline-flex items-center gap-2">
                    <input v-model="lookup.proof.value" type="radio" value="email" data-test="proof-email" />
                    {{ $t('portal.lookup.proofEmail') }}
                </label>
                <label class="inline-flex items-center gap-2">
                    <input v-model="lookup.proof.value" type="radio" value="token" data-test="proof-token" />
                    {{ $t('portal.lookup.proofToken') }}
                </label>
            </div>

            <AppField
                v-if="lookup.proof.value === 'email'"
                id="lookup-email"
                :label="$t('portal.lookup.email')"
                :error="lookup.errors.value.email"
                required
            >
                <template #default="{ invalid, describedBy }">
                    <input
                        id="lookup-email"
                        v-model="lookup.email.value"
                        type="email"
                        class="app-input"
                        autocomplete="email"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </template>
            </AppField>

            <AppField
                v-if="lookup.proof.value === 'token'"
                id="lookup-token"
                :label="$t('portal.lookup.token')"
                :error="lookup.errors.value.token"
                required
            >
                <template #default="{ invalid, describedBy }">
                    <input
                        id="lookup-token"
                        v-model="lookup.token.value"
                        type="text"
                        class="app-input font-mono"
                        autocomplete="off"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </template>
            </AppField>

            <p
                v-if="lookup.error.value?.kind === 'notFound'"
                role="alert"
                data-test="lookup-not-found"
                class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
            >
                {{ $t('portal.lookup.notFound') }}
            </p>
            <ErrorNotice v-else :error="lookup.error.value" />

            <div class="flex justify-end">
                <BaseButton
                    type="submit"
                    icon="tabler:search"
                    data-test="lookup-submit"
                    :loading="lookup.isLoading.value"
                >
                    {{ $t('portal.lookup.submit') }}
                </BaseButton>
            </div>
        </form>

        <template v-if="result">
            <header class="app-card space-y-2 p-4" data-test="lookup-result">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-500">{{ result.protocol }}</span>
                    <TicketStatusBadge :status="result.status" />
                    <TicketPriorityBadge :priority="result.priority" />
                </div>
                <h2 class="text-lg font-bold break-words text-slate-900 dark:text-slate-100">{{ result.title }}</h2>
                <p class="text-xs text-slate-500">
                    {{ $t('portal.detail.opened') }}: {{ formatDateTime(result.created_at, locale) }}
                </p>
            </header>

            <PortalProgress v-if="progress" :progress="progress" />

            <section class="app-card p-4" :aria-label="$t('timeline.heading')">
                <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ $t('timeline.heading') }}
                </h2>
                <TicketTimeline :entries="entries" />
            </section>
        </template>
    </section>
</template>
