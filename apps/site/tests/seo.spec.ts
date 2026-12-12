import { beforeEach, describe, expect, it } from 'vitest';
import IndexPage from '../app/pages/index.vue';
import DefaultLayout from '../app/layouts/default.vue';
import { seoMetaCalls } from './stubs/imports';
import { mountWithI18n, setPublicConfig } from './helpers';

function resolve(value: unknown): unknown {
    if (typeof value === 'function') {
        return (value as () => unknown)();
    }

    return value;
}

describe('homepage', () => {
    beforeEach(() => {
        seoMetaCalls.length = 0;
        setPublicConfig({});
    });

    it('registers the seo meta tags with translated values', () => {
        mountWithI18n(IndexPage);

        expect(seoMetaCalls).toHaveLength(1);

        const meta = seoMetaCalls[0];

        expect(resolve(meta.title)).toContain('EFISM Service Control');
        expect(String(resolve(meta.description)).length).toBeGreaterThan(50);
        expect(resolve(meta.ogTitle)).toBe(resolve(meta.title));
        expect(resolve(meta.ogDescription)).toBe(resolve(meta.description));
        expect(meta.ogType).toBe('website');
        expect(resolve(meta.ogLocale)).toBe('en');
        expect(meta.twitterCard).toBe('summary_large_image');
    });

    it('provides the seo meta tags in Portuguese', () => {
        mountWithI18n(IndexPage, 'pt-BR');

        const meta = seoMetaCalls[0];

        expect(String(resolve(meta.description))).toContain('chamados');
        expect(resolve(meta.ogLocale)).toBe('pt_BR');
    });

    it('renders every section once with semantic landmarks', () => {
        const wrapper = mountWithI18n(IndexPage);

        for (const section of ['hero', 'pillars', 'features', 'how', 'apps', 'pricing', 'faq', 'cta']) {
            expect(wrapper.findAll(`[data-test="section-${section}"]`)).toHaveLength(1);
        }

        expect(wrapper.findAll('h1')).toHaveLength(1);
    });

    it('wraps the page with header, main and footer landmarks', () => {
        const wrapper = mountWithI18n(DefaultLayout);

        expect(wrapper.find('header').exists()).toBe(true);
        expect(wrapper.find('main#main').exists()).toBe(true);
        expect(wrapper.find('footer').exists()).toBe(true);
        expect(wrapper.get('a[href="#main"]').text()).toBe('Skip to content');
    });
});
