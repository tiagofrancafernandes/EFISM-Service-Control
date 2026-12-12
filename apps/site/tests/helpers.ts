import { mount, type VueWrapper } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import type { Component } from 'vue';
import en from '../i18n/locales/en.json';
import ptBR from '../i18n/locales/pt-BR.json';
import { runtimeConfigState } from './stubs/imports';

export function createTestI18n(locale = 'en') {
    return createI18n({
        legacy: false,
        locale,
        fallbackLocale: 'en',
        messages: { en, 'pt-BR': ptBR },
    });
}

export function setPublicConfig(config: Record<string, unknown>): void {
    runtimeConfigState.public = { ...config };
}

export function mountWithI18n(component: Component, locale = 'en'): VueWrapper {
    const i18n = createTestI18n(locale);

    return mount(component, {
        global: {
            plugins: [i18n],
            stubs: { NuxtLayout: false },
        },
    });
}
