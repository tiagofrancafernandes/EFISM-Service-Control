import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import FaqSuggestions from '../../components/portal/FaqSuggestions.vue';
import PortalProgress from '../../components/portal/PortalProgress.vue';
import PortalTicketFilters from '../../components/portal/PortalTicketFilters.vue';
import PortalTicketList from '../../components/portal/PortalTicketList.vue';
import { resolvePortalProgress } from '../../utils/portalProgress';
import { emptyTicketFilters } from '../../utils/ticketQuery';
import { mountWithApp } from '../helpers';
import { makeOrder, makeTicket } from '../fixtures';

describe('PortalProgress', () => {
    it('renders the four stages, marks the current one and exposes it to assistive tech', () => {
        const progress = resolvePortalProgress('in_progress', [makeOrder({ status: 'in_progress' })]);
        const wrapper = mountWithApp(PortalProgress, { props: { progress } });
        const steps = wrapper.findAll('[data-step]');

        expect(steps.map((step) => step.attributes('data-step'))).toEqual([
            'received',
            'analysis',
            'technician',
            'completed',
        ]);
        expect(steps.map((step) => step.attributes('data-state'))).toEqual(['done', 'done', 'current', 'upcoming']);
        expect(wrapper.get('[aria-current="step"]').text()).toContain('Technician on the way');
    });

    it('asks the client for an answer when the ticket waits for them', () => {
        const wrapper = mountWithApp(PortalProgress, { props: { progress: resolvePortalProgress('waiting_client') } });

        expect(wrapper.find('[data-test="waiting-client"]').exists()).toBe(true);
    });

    it('shows the scheduled visit only when there is one', () => {
        const none = mountWithApp(PortalProgress, { props: { progress: resolvePortalProgress('in_progress') } });
        const scheduled = mountWithApp(PortalProgress, {
            props: {
                progress: resolvePortalProgress('in_progress', [
                    makeOrder({ status: 'scheduled', scheduled_for: '2026-12-20T09:00:00Z' }),
                ]),
            },
        });

        expect(none.find('[data-test="scheduled-visit"]').exists()).toBe(false);
        expect(scheduled.find('[data-test="scheduled-visit"]').exists()).toBe(true);
    });
});

describe('PortalTicketList', () => {
    it('links every ticket to its portal detail and hides the SLA of resolved tickets', () => {
        const wrapper = mountWithApp(PortalTicketList, {
            props: {
                tickets: [
                    makeTicket({ id: 1, title: 'Open one' }),
                    makeTicket({ id: 2, title: 'Done', status: 'resolved' }),
                ],
            },
        });
        const links = wrapper.findAll('[data-test="nav-link"]');

        expect(links.map((link) => link.attributes('href'))).toEqual(['/portal/tickets/1', '/portal/tickets/2']);
        expect(wrapper.findAll('[data-sla-state]')).toHaveLength(1);
        expect(wrapper.text()).toContain('Open one');
    });
});

describe('PortalTicketFilters', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('debounces the search and emits the selected status and priority', async () => {
        const wrapper = mountWithApp(PortalTicketFilters, { props: { filters: emptyTicketFilters() } });

        await wrapper.get('#portal-search').setValue('printer');
        vi.advanceTimersByTime(400);
        await wrapper.get('#portal-status').setValue('open');
        await wrapper.get('#portal-priority').setValue('high');

        expect(wrapper.emitted('change')).toEqual([
            [{ search: 'printer' }],
            [{ status: 'open' }],
            [{ priority: 'high' }],
        ]);
    });

    it('offers to clear only when a filter is active', async () => {
        const idle = mountWithApp(PortalTicketFilters, { props: { filters: emptyTicketFilters() } });
        const active = mountWithApp(PortalTicketFilters, {
            props: { filters: { ...emptyTicketFilters(), status: 'open' } },
        });

        expect(idle.find('[data-test="portal-reset"]').exists()).toBe(false);

        await active.get('[data-test="portal-reset"]').trigger('click');

        expect(active.emitted('reset')).toHaveLength(1);
    });
});

describe('FaqSuggestions', () => {
    const articles = [{ id: 1, title: 'Reset wifi', slug: 'reset-wifi', summary: 'Turn it off and on' }] as never[];

    it('renders nothing without suggestions', () => {
        const wrapper = mountWithApp(FaqSuggestions, {
            props: { articles: [], isConfirming: false, isSubmitting: false },
        });

        expect(wrapper.find('[data-test="faq-suggestions"]').exists()).toBe(false);
    });

    it('links each article to the help center and only asks for confirmation when sending', async () => {
        const wrapper = mountWithApp(FaqSuggestions, { props: { articles, isConfirming: false, isSubmitting: false } });

        expect(wrapper.get('[data-test="nav-link"]').attributes('href')).toBe('/portal/faq?article=reset-wifi');
        expect(wrapper.find('[data-test="faq-confirm"]').exists()).toBe(false);

        await wrapper.setProps({ isConfirming: true });
        await wrapper.get('[data-test="faq-solved"]').trigger('click');
        await wrapper.get('[data-test="faq-continue"]').trigger('click');

        expect(wrapper.emitted('solved')).toHaveLength(1);
        expect(wrapper.emitted('continue')).toHaveLength(1);
    });
});
