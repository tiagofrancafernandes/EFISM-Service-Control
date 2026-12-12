import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import LanguageSwitcher from '../../../packages/ui/src/components/LanguageSwitcher.vue';
import FaqFooter from '../app/components/FaqFooter.vue';
import en from '../i18n/locales/en.json';
import ptBR from '../i18n/locales/pt-BR.json';
import { createTestI18n } from './helpers';

function collectKeys(node: unknown, prefix = ''): string[] {
    if (typeof node !== 'object' || node === null) {
        return [prefix];
    }

    return Object.entries(node).flatMap(([key, value]) => collectKeys(value, prefix === '' ? key : `${prefix}.${key}`));
}

describe('i18n', () => {
    it('keeps the same keys in both languages', () => {
        expect(collectKeys(ptBR).sort()).toEqual(collectKeys(en).sort());
    });

    it('switches the language through the shared language switcher', async () => {
        const i18n = createTestI18n('en');
        const wrapper = mount(
            { components: { LanguageSwitcher, FaqFooter }, template: '<div><LanguageSwitcher /><FaqFooter /></div>' },
            { global: { plugins: [i18n] }, attachTo: document.body }
        );

        expect(wrapper.text()).toContain('All rights reserved.');

        await wrapper.get('button').trigger('click');

        const portuguese = wrapper.findAll('button').find((button) => button.text().includes('Português'));

        await portuguese!.trigger('click');

        expect(i18n.global.locale.value).toBe('pt-BR');
        expect(wrapper.text()).toContain('Todos os direitos reservados.');

        wrapper.unmount();
    });
});
