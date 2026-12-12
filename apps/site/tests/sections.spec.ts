import { beforeEach, describe, expect, it } from 'vitest';
import HeroSection from '../app/components/HeroSection.vue';
import PillarsStrip from '../app/components/PillarsStrip.vue';
import FeaturesSection from '../app/components/FeaturesSection.vue';
import HowItWorksSection from '../app/components/HowItWorksSection.vue';
import AppsSection from '../app/components/AppsSection.vue';
import PricingSection from '../app/components/PricingSection.vue';
import FaqSection from '../app/components/FaqSection.vue';
import CtaSection from '../app/components/CtaSection.vue';
import SiteFooter from '../app/components/SiteFooter.vue';
import { mountWithI18n, setPublicConfig } from './helpers';

const configuredUrls = {
    webUrl: 'https://desk.example.com',
    faqUrl: 'https://faq.example.com',
    adminUrl: 'https://admin.example.com',
    mobileUrl: 'https://tech.example.com',
    apiUrl: 'https://api.example.com',
};

describe('page sections', () => {
    beforeEach(() => {
        setPublicConfig(configuredUrls);
    });

    it('renders the hero with title, ctas and the ticket mock', () => {
        const wrapper = mountWithI18n(HeroSection);

        expect(wrapper.get('h1').text()).toBe('From the first request to the signed service order');
        expect(wrapper.get('[data-test="hero-primary"]').attributes('href')).toBe('https://desk.example.com/register');
        expect(wrapper.get('[data-test="hero-secondary"]').attributes('href')).toBe('#how-it-works');
        expect(wrapper.get('[data-test="ticket-mock"]').text()).toContain('EFISM-2026-000123');
        expect(wrapper.get('[data-test="ticket-mock"]').text()).toContain('SLA');
    });

    it('renders the three pillars', () => {
        const wrapper = mountWithI18n(PillarsStrip);
        const text = wrapper.text();

        expect(wrapper.findAll('li')).toHaveLength(3);
        expect(text).toContain('Enterprise');
        expect(text).toContain('Field');
        expect(text).toContain('IT');
    });

    it('renders the nine feature cards', () => {
        const wrapper = mountWithI18n(FeaturesSection);

        expect(wrapper.attributes('id')).toBe('features');
        expect(wrapper.findAll('[data-test^="feature-"]')).toHaveLength(9);
        expect(wrapper.text()).toContain('Tickets with protocol');
        expect(wrapper.text()).toContain('Multi-tenant with roles');
    });

    it('renders the five steps in order', () => {
        const wrapper = mountWithI18n(HowItWorksSection);
        const steps = wrapper.findAll('[data-test^="step-"]');

        expect(wrapper.attributes('id')).toBe('how-it-works');
        expect(steps).toHaveLength(5);
        expect(steps[0].text()).toContain('Open');
        expect(steps[4].text()).toContain('Close with PDF');
    });

    it('renders the plans with the placeholder when no price is configured', () => {
        const wrapper = mountWithI18n(PricingSection);

        expect(wrapper.findAll('[data-test^="plan-cta-"]')).toHaveLength(3);
        expect(wrapper.get('[data-test="plan-price-starter"]').text()).toBe('Talk to us');
        expect(wrapper.get('[data-test="plan-cta-starter"]').attributes('href')).toBe(
            'https://desk.example.com/register'
        );
    });

    it('renders configured plan prices', () => {
        setPublicConfig({ ...configuredUrls, planStarterPrice: 'R$ 99', planProfessionalPrice: '  ' });

        const wrapper = mountWithI18n(PricingSection);

        expect(wrapper.get('[data-test="plan-price-starter"]').text()).toBe('R$ 99');
        expect(wrapper.get('[data-test="plan-price-professional"]').text()).toBe('Talk to us');
    });

    it('renders the closing call to action with links from the config', () => {
        const wrapper = mountWithI18n(CtaSection);

        expect(wrapper.get('[data-test="cta-primary"]').attributes('href')).toBe('https://desk.example.com/register');
        expect(wrapper.get('[data-test="cta-secondary"]').attributes('href')).toBe('https://faq.example.com');
    });

    it('renders the footer with the current year and the language switcher', () => {
        const wrapper = mountWithI18n(SiteFooter);
        const year = new Date().getFullYear();

        expect(wrapper.get('[data-test="footer-copy"]').text()).toContain(String(year));
        expect(wrapper.find('button[aria-haspopup="true"]').exists()).toBe(true);
        expect(wrapper.get('[data-test="footer-link-admin"]').attributes('href')).toBe('https://admin.example.com');
    });

    it('renders the footer in Portuguese', () => {
        const wrapper = mountWithI18n(SiteFooter, 'pt-BR');

        expect(wrapper.get('[data-test="footer-copy"]').text()).toContain('Todos os direitos reservados');
    });
});

describe('applications section', () => {
    it('links every application using the runtime config', () => {
        setPublicConfig(configuredUrls);

        const wrapper = mountWithI18n(AppsSection);
        const href = (id: string): string | undefined => wrapper.get(`[data-test="app-link-${id}"]`).attributes('href');

        expect(wrapper.findAll('[data-test^="app-link-"]')).toHaveLength(5);
        expect(href('web')).toBe('https://desk.example.com');
        expect(href('portal')).toBe('https://desk.example.com/portal');
        expect(href('faq')).toBe('https://faq.example.com');
        expect(href('mobile')).toBe('https://tech.example.com');
        expect(href('admin')).toBe('https://admin.example.com');
    });

    it('falls back to the development urls when the variables are missing', () => {
        setPublicConfig({});

        const wrapper = mountWithI18n(AppsSection);
        const href = (id: string): string | undefined => wrapper.get(`[data-test="app-link-${id}"]`).attributes('href');

        expect(href('web')).toBe('http://localhost:1803');
        expect(href('portal')).toBe('http://localhost:1803/portal');
        expect(href('faq')).toBe('http://localhost:1805');
        expect(href('mobile')).toBe('http://localhost:1804');
        expect(href('admin')).toBe('http://localhost:1802');
    });

    it('falls back when the configured value is not a valid url', () => {
        setPublicConfig({ webUrl: 'desk.example.com', faqUrl: '' });

        const wrapper = mountWithI18n(AppsSection);

        expect(wrapper.get('[data-test="app-link-web"]').attributes('href')).toBe('http://localhost:1803');
        expect(wrapper.get('[data-test="app-link-faq"]').attributes('href')).toBe('http://localhost:1805');
    });

    it('translates the cards', () => {
        setPublicConfig({});

        const wrapper = mountWithI18n(AppsSection, 'pt-BR');

        expect(wrapper.text()).toContain('Acesse as aplicações');
        expect(wrapper.text()).toContain('App do técnico');
    });
});

describe('faq accordion', () => {
    it('starts collapsed', () => {
        const wrapper = mountWithI18n(FaqSection);

        expect(wrapper.findAll('[data-test^="faq-panel-"]')).toHaveLength(0);
        expect(wrapper.get('[data-test="faq-trigger-what"]').attributes('aria-expanded')).toBe('false');
    });

    it('opens an answer and exposes it to assistive technology', async () => {
        const wrapper = mountWithI18n(FaqSection);
        const trigger = wrapper.get('[data-test="faq-trigger-sla"]');

        await trigger.trigger('click');

        const panel = wrapper.get('[data-test="faq-panel-sla"]');

        expect(trigger.attributes('aria-expanded')).toBe('true');
        expect(trigger.attributes('aria-controls')).toBe(panel.attributes('id'));
        expect(panel.attributes('aria-labelledby')).toBe(trigger.attributes('id'));
        expect(panel.text()).toContain('response and resolution targets');
    });

    it('keeps only one answer open at a time', async () => {
        const wrapper = mountWithI18n(FaqSection);

        await wrapper.get('[data-test="faq-trigger-what"]').trigger('click');
        await wrapper.get('[data-test="faq-trigger-field"]').trigger('click');

        expect(wrapper.find('[data-test="faq-panel-what"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="faq-panel-field"]').exists()).toBe(true);
    });

    it('closes an open answer when its question is clicked again', async () => {
        const wrapper = mountWithI18n(FaqSection);
        const trigger = wrapper.get('[data-test="faq-trigger-what"]');

        await trigger.trigger('click');
        await trigger.trigger('click');

        expect(wrapper.find('[data-test="faq-panel-what"]').exists()).toBe(false);
        expect(trigger.attributes('aria-expanded')).toBe('false');
    });
});
