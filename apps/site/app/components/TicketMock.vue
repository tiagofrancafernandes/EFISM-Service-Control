<script setup lang="ts">
const timelineKeys = ['opened', 'assigned', 'serviceOrder'];
</script>

<template>
    <div
        class="relative rounded-2xl border border-white/10 bg-white p-5 text-slate-900 shadow-2xl shadow-black/40"
        role="img"
        :aria-label="$t('hero.mock.aria')"
        data-test="ticket-mock"
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="font-mono text-xs text-slate-500">EFISM-2026-000123</p>
                <p class="mt-1 text-base font-semibold">{{ $t('hero.mock.subject') }}</p>
            </div>

            <span
                class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800"
            >
                <iconify-icon icon="tabler:clock-hour-4" class="h-3.5 w-3.5 text-sm"></iconify-icon>
                {{ $t('hero.mock.sla') }}
            </span>
        </div>

        <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-slate-100">
            <div class="sla-bar h-full w-2/3 rounded-full bg-amber-500"></div>
        </div>

        <ol class="mt-5 space-y-4 border-l border-slate-200 pl-5">
            <li v-for="key in timelineKeys" :key="key" class="relative">
                <span
                    class="absolute top-1.5 -left-[25px] h-2.5 w-2.5 rounded-full bg-blue-600 ring-4 ring-white"
                ></span>
                <p class="text-sm font-medium">{{ $t(`hero.mock.timeline.${key}`) }}</p>
                <p class="text-xs text-slate-500">{{ $t(`hero.mock.timeline.${key}Meta`) }}</p>
            </li>
        </ol>

        <div class="mt-5 flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2.5 text-sm">
            <span class="flex items-center gap-2 font-medium">
                <iconify-icon icon="tabler:clipboard-check" class="h-4 w-4 text-base text-emerald-600"></iconify-icon>
                {{ $t('hero.mock.order') }}
            </span>
            <span class="flex items-center gap-1.5 text-xs text-slate-500">
                <iconify-icon icon="tabler:file-type-pdf" class="h-4 w-4 text-base"></iconify-icon>
                PDF
            </span>
        </div>
    </div>
</template>
