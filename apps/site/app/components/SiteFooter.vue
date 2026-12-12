<script setup lang="ts">
import { computed } from 'vue';
import LanguageSwitcher from '@saas/ui/components/LanguageSwitcher.vue';
import { useAppLinks } from '../composables/useAppLinks';

const links = useAppLinks();
const year = new Date().getFullYear();

const footerLinks = computed(() => {
    return [
        { id: 'web', href: links.value.web },
        { id: 'portal', href: links.value.portal },
        { id: 'faq', href: links.value.faq },
        { id: 'mobile', href: links.value.mobile },
        { id: 'admin', href: links.value.admin },
    ];
});
</script>

<template>
    <footer class="bg-ink text-slate-300" data-test="site-footer">
        <div class="mx-auto flex max-w-7xl flex-col gap-8 px-5 py-12 lg:flex-row lg:justify-between lg:px-8">
            <div class="max-w-sm">
                <p class="font-semibold text-white">{{ $t('app.title') }}</p>
                <p class="mt-2 text-sm">{{ $t('footer.tagline') }}</p>
            </div>

            <nav :aria-label="$t('footer.apps')">
                <ul class="grid grid-cols-2 gap-x-10 gap-y-2 text-sm">
                    <li v-for="item in footerLinks" :key="item.id">
                        <a :href="item.href" class="focus-ring hover:text-white" :data-test="`footer-link-${item.id}`">
                            {{ $t(`apps.items.${item.id}.title`) }}
                        </a>
                    </li>
                </ul>
            </nav>

            <div>
                <LanguageSwitcher />
            </div>
        </div>

        <div class="border-t border-white/10 py-5 text-center text-xs" data-test="footer-copy">
            {{ $t('footer.copyright', { year }) }}
        </div>
    </footer>
</template>
