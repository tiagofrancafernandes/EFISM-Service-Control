import { beforeEach, describe, expect, it } from 'vitest';
import SiteHeader from '../app/components/SiteHeader.vue';
import { mountWithI18n, setPublicConfig } from './helpers';

describe('SiteHeader', () => {
    beforeEach(() => {
        setPublicConfig({ webUrl: 'https://desk.example.com' });
    });

    it('renders the brand, the anchors and the call to actions', () => {
        const wrapper = mountWithI18n(SiteHeader);

        expect(wrapper.get('[data-test="brand"]').text()).toBe('EFISM Service Control');
        expect(wrapper.get('[data-test="nav-features"]').attributes('href')).toBe('#features');
        expect(wrapper.get('[data-test="nav-how"]').attributes('href')).toBe('#how-it-works');
        expect(wrapper.get('[data-test="nav-pricing"]').attributes('href')).toBe('#pricing');
        expect(wrapper.get('[data-test="nav-faq"]').attributes('href')).toBe('#faq');
        expect(wrapper.get('[data-test="cta-login"]').attributes('href')).toBe('https://desk.example.com/login');
        expect(wrapper.get('[data-test="cta-register"]').attributes('href')).toBe('https://desk.example.com/register');
    });

    it('keeps the mobile menu closed by default', () => {
        const wrapper = mountWithI18n(SiteHeader);

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="menu-toggle"]').attributes('aria-expanded')).toBe('false');
    });

    it('opens and closes the mobile menu with the toggle button', async () => {
        const wrapper = mountWithI18n(SiteHeader);
        const toggle = wrapper.get('[data-test="menu-toggle"]');

        await toggle.trigger('click');

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(true);
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(toggle.attributes('aria-label')).toBe('Close menu');

        await toggle.trigger('click');

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(false);
        expect(toggle.attributes('aria-label')).toBe('Open menu');
    });

    it('closes the mobile menu when a link is chosen', async () => {
        const wrapper = mountWithI18n(SiteHeader);

        await wrapper.get('[data-test="menu-toggle"]').trigger('click');
        await wrapper.get('[data-test="mobile-nav-pricing"]').trigger('click');

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(false);
    });

    it('closes the mobile menu with the Escape key', async () => {
        const wrapper = mountWithI18n(SiteHeader);

        await wrapper.get('[data-test="menu-toggle"]').trigger('click');
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(false);
    });

    it('ignores other keys while the menu is open', async () => {
        const wrapper = mountWithI18n(SiteHeader);

        await wrapper.get('[data-test="menu-toggle"]').trigger('click');
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }));
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="mobile-menu"]').exists()).toBe(true);
    });

    it('switches the language through the language switcher', async () => {
        const wrapper = mountWithI18n(SiteHeader, 'en');

        expect(wrapper.get('[data-test="nav-features"]').text()).toBe('Features');

        const switcherToggle = wrapper.get('button[aria-haspopup="true"]');
        await switcherToggle.trigger('click');

        const portugueseOption = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Português (BR)') && button !== switcherToggle);

        expect(portugueseOption).toBeDefined();

        await portugueseOption!.trigger('click');

        expect(wrapper.get('[data-test="nav-features"]').text()).toBe('Recursos');
        expect(wrapper.get('[data-test="cta-login"]').text()).toBe('Entrar');
    });
});
