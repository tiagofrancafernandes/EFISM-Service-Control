<script setup lang="ts">
import { computed } from 'vue';
import LinkButton from './LinkButton.vue';
import { useAppLinks } from '../composables/useAppLinks';

const links = useAppLinks();

const apps = computed(() => {
    return [
        { id: 'web', icon: 'tabler:layout-dashboard', href: links.value.web },
        { id: 'portal', icon: 'tabler:user-circle', href: links.value.portal },
        { id: 'faq', icon: 'tabler:help-circle', href: links.value.faq },
        { id: 'mobile', icon: 'tabler:device-mobile', href: links.value.mobile },
        { id: 'admin', icon: 'tabler:shield-lock', href: links.value.admin },
    ];
});
</script>

<template>
    <section id="apps" class="bg-slate-50 py-20 lg:py-28" aria-labelledby="apps-title" data-test="section-apps">
        <div class="mx-auto max-w-7xl px-5 lg:px-8">
            <div class="max-w-2xl">
                <h2 id="apps-title" class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('apps.title') }}</h2>
                <p class="mt-4 text-lg text-slate-600">{{ $t('apps.subtitle') }}</p>
            </div>

            <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="app in apps"
                    :key="app.id"
                    class="flex flex-col rounded-xl border border-slate-200 bg-white p-6"
                    :data-test="`app-${app.id}`"
                >
                    <iconify-icon :icon="app.icon" class="h-7 w-7 text-3xl text-blue-700"></iconify-icon>
                    <h3 class="mt-4 text-lg font-semibold">{{ $t(`apps.items.${app.id}.title`) }}</h3>
                    <p class="mt-2 flex-1 leading-relaxed text-slate-600">
                        {{ $t(`apps.items.${app.id}.description`) }}
                    </p>

                    <LinkButton
                        :href="app.href"
                        class="mt-6 self-start"
                        :data-test="`app-link-${app.id}`"
                        variant="outline"
                        icon="tabler:arrow-up-right"
                        icon-position="right"
                    >
                        {{ $t(`apps.items.${app.id}.cta`) }}
                    </LinkButton>
                </li>
            </ul>
        </div>
    </section>
</template>
