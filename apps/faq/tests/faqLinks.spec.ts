import { beforeEach, describe, expect, it } from 'vitest';
import FaqHeader from '../app/components/FaqHeader.vue';
import TicketCta from '../app/components/TicketCta.vue';
import { buildFaqLinks, normalizeHttpUrl, resolveApiBase, resolveTenantId } from '../app/utils/faqLinks';
import { mountPage, setPublicConfig } from './helpers';

describe('faq links from runtime config', () => {
    beforeEach(() => {
        setPublicConfig({});
    });

    it('builds the portal link from the configured web url', () => {
        expect(buildFaqLinks({ webUrl: 'https://app.example.com/' }).portal).toBe('https://app.example.com/portal');
    });

    it.each([undefined, '', '   ', 'app.example.com', 'javascript:alert(1)', 42])(
        'returns no portal link for the invalid value %s',
        (value) => {
            expect(buildFaqLinks({ webUrl: value as string }).portal).toBeNull();
            expect(normalizeHttpUrl(value)).toBeNull();
        }
    );

    it('handles a missing config object', () => {
        expect(buildFaqLinks(undefined).portal).toBeNull();
        expect(buildFaqLinks(null).portal).toBeNull();
    });

    it('falls back to the same-origin api path when the api base is missing', () => {
        expect(resolveApiBase({})).toBe('/api');
        expect(resolveApiBase({ apiBase: '  ' })).toBe('/api');
        expect(resolveApiBase({ apiBase: 'https://api.example.com/api/' })).toBe('https://api.example.com/api');
    });

    it('resolves the tenant only when configured', () => {
        expect(resolveTenantId({})).toBeNull();
        expect(resolveTenantId({ tenantId: ' ' })).toBeNull();
        expect(resolveTenantId({ tenantId: ' acme ' })).toBe('acme');
    });

    it('renders the open-ticket links using the configured url', async () => {
        setPublicConfig({ webUrl: 'https://app.example.com' });

        const header = await mountPage(FaqHeader);
        const cta = await mountPage(TicketCta);

        expect(header.get('[data-test="header-portal"]').attributes('href')).toBe('https://app.example.com/portal');
        expect(cta.get('[data-test="ticket-cta-link"]').attributes('href')).toBe('https://app.example.com/portal');
    });

    it('hides the open-ticket links when the variable is missing', async () => {
        const header = await mountPage(FaqHeader);
        const cta = await mountPage(TicketCta);

        expect(header.find('[data-test="header-portal"]').exists()).toBe(false);
        expect(cta.find('[data-test="ticket-cta"]').exists()).toBe(false);
    });
});
