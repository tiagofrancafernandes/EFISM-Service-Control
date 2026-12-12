<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import LanguageSwitcher from '@saas/ui/components/LanguageSwitcher.vue';
import LinkButton from './LinkButton.vue';
import { useAppLinks } from '../composables/useAppLinks';

const links = useAppLinks();
const isMenuOpen = ref(false);

const navItems = [
    { id: 'features', href: '#features' },
    { id: 'how', href: '#how-it-works' },
    { id: 'pricing', href: '#pricing' },
    { id: 'faq', href: '#faq' },
];

function toggleMenu(): void {
    isMenuOpen.value = !isMenuOpen.value;
}

function closeMenu(): void {
    isMenuOpen.value = false;
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Escape') {
        return;
    }

    closeMenu();
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <header class="bg-[#0b1f33]/95 sticky top-0 z-50 border-b border-white/10 text-white backdrop-blur">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-5 lg:px-8">
            <a href="#top" class="focus-ring flex items-center gap-2.5 font-semibold tracking-tight" @click="closeMenu">
                <span class="bg-signal flex h-8 w-8 items-center justify-center rounded-md text-slate-900">
                    <iconify-icon icon="tabler:headset" class="h-5 w-5 text-xl"></iconify-icon>
                </span>
                <span data-test="brand">{{ $t('app.title') }}</span>
            </a>

            <nav class="hidden items-center gap-7 text-sm text-slate-300 lg:flex" :aria-label="$t('a11y.mainNav')">
                <a
                    v-for="item in navItems"
                    :key="item.id"
                    :href="item.href"
                    class="focus-ring transition hover:text-white"
                    :data-test="`nav-${item.id}`"
                >
                    {{ $t(`nav.${item.id}`) }}
                </a>
            </nav>

            <div class="hidden items-center gap-3 lg:flex">
                <LanguageSwitcher />
                <a
                    :href="links.login"
                    class="focus-ring text-sm font-medium text-slate-200 hover:text-white"
                    data-test="cta-login"
                >
                    {{ $t('nav.login') }}
                </a>
                <LinkButton
                    :href="links.register"
                    data-test="cta-register"
                    variant="primary"
                    icon="tabler:arrow-right"
                    icon-position="right"
                >
                    {{ $t('nav.getStarted') }}
                </LinkButton>
            </div>

            <button
                type="button"
                class="focus-ring inline-flex h-10 w-10 items-center justify-center rounded-md border border-white/15 lg:hidden"
                aria-controls="mobile-menu"
                :aria-expanded="isMenuOpen"
                :aria-label="$t(isMenuOpen ? 'a11y.closeMenu' : 'a11y.openMenu')"
                data-test="menu-toggle"
                @click="toggleMenu"
            >
                <iconify-icon :icon="isMenuOpen ? 'tabler:x' : 'tabler:menu-2'" class="h-5 w-5 text-xl"></iconify-icon>
            </button>
        </div>

        <div
            v-if="isMenuOpen"
            id="mobile-menu"
            class="border-t border-white/10 px-5 pt-3 pb-6 lg:hidden"
            data-test="mobile-menu"
        >
            <nav class="flex flex-col" :aria-label="$t('a11y.mainNav')">
                <a
                    v-for="item in navItems"
                    :key="item.id"
                    :href="item.href"
                    class="focus-ring border-b border-white/5 py-3 text-base text-slate-200"
                    :data-test="`mobile-nav-${item.id}`"
                    @click="closeMenu"
                >
                    {{ $t(`nav.${item.id}`) }}
                </a>
            </nav>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <LanguageSwitcher />
                <a
                    :href="links.login"
                    class="focus-ring text-sm font-medium text-slate-200"
                    data-test="mobile-cta-login"
                >
                    {{ $t('nav.login') }}
                </a>
                <LinkButton :href="links.register" data-test="mobile-cta-register" variant="primary">
                    {{ $t('nav.getStarted') }}
                </LinkButton>
            </div>
        </div>
    </header>
</template>
