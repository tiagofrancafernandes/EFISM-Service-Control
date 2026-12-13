import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { useSubscription } from '@saas/ui';
import AccountActions from '../components/AccountActions.vue';
import AppMenu from '../components/AppMenu.vue';
import SubscriptionBanners from '../components/SubscriptionBanners.vue';
import AgentLayout from '../layouts/agent.vue';
import ClientLayout from '../layouts/client.vue';
import TechnicianLayout from '../layouts/technician.vue';
import { navigateToMock } from './nuxtStubs';
import { jsonResponse, loginResponse, mountWithApp, resetSharedState, signInAs } from './helpers';

const components = { SubscriptionBanners, AppMenu, AccountActions };

function mountLayout(layout: object) {
    return mountWithApp(layout, { components });
}

function menuLinks(wrapper: ReturnType<typeof mountWithApp>): Record<string, string> {
    const result: Record<string, string> = {};

    for (const link of wrapper.findAll('nav a')) {
        result[link.text()] = link.attributes('href') ?? '';
    }

    return result;
}

describe('role based layouts and menus', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        resetSharedState();
    });

    it('agent layout shows only the agent menu items', async () => {
        await signInAs(['agent']);

        const wrapper = mountLayout(AgentLayout);

        expect(menuLinks(wrapper)).toEqual({
            Dashboard: '/agent',
            Tickets: '/agent/tickets',
            'Service orders': '/agent/service-orders',
            Customers: '/agent/customers',
        });
        expect(wrapper.text()).toContain('Tenant App');
    });

    it('agent layout shows the admin entries only for the admin role', async () => {
        await signInAs(['admin']);

        const links = menuLinks(mountLayout(AgentLayout));

        expect(links.Users).toBe('/agent/admin/users');
        expect(links.Departments).toBe('/agent/admin/departments');
        expect(links['SLA policies']).toBe('/agent/admin/sla');
        expect(links.Settings).toBe('/agent/admin/settings');
        expect(Object.keys(links)).toHaveLength(8);
    });

    it('technician layout shows only the technician items and no other profile entries', async () => {
        await signInAs(['technician']);

        const wrapper = mountLayout(TechnicianLayout);

        expect(menuLinks(wrapper)).toEqual({ 'My service orders': '/technician' });
        expect(wrapper.text()).not.toContain('Customers');
        expect(wrapper.text()).not.toContain('My tickets');
    });

    it('technician layout warns when the device goes offline', async () => {
        await signInAs(['technician']);

        const wrapper = mountLayout(TechnicianLayout);

        expect(wrapper.find('[data-test="offline-banner"]').exists()).toBe(false);

        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        window.dispatchEvent(new Event('offline'));
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="offline-banner"]').exists()).toBe(true);

        vi.restoreAllMocks();
        wrapper.unmount();
    });

    it('client layout shows only the client items and no staff entries', async () => {
        await signInAs(['client']);

        const wrapper = mountLayout(ClientLayout);

        expect(menuLinks(wrapper)).toEqual({
            'My tickets': '/portal',
            'New ticket': '/portal/tickets/new',
            'Track a ticket': '/portal/lookup',
            'Help center': '/portal/faq',
        });
        expect(wrapper.text()).toContain('Customer Portal');
        expect(wrapper.text()).not.toContain('Service orders');
        expect(wrapper.text()).not.toContain('Users');
    });

    it('lets the horizontal portal menu scroll instead of overflowing on small screens', async () => {
        await signInAs(['client']);

        const wrapper = mountLayout(ClientLayout);

        expect(wrapper.get('nav').element.parentElement?.className).toContain('overflow-x-auto');
        expect(wrapper.get('nav').classes()).toContain('min-w-max');
    });

    it('renders an empty menu when there is no authenticated role', () => {
        const wrapper = mountWithApp(AppMenu);

        expect(wrapper.findAll('a')).toHaveLength(0);
    });

    it.each([
        ['vertical', 'space-y-1'],
        ['horizontal', 'flex items-center gap-1'],
        ['tabs', 'grid auto-cols-fr grid-flow-col'],
    ])('applies the %s orientation classes to the menu', async (orientation, expectedClass) => {
        await signInAs(['agent']);

        const wrapper = mountWithApp(AppMenu, { props: { orientation } });

        expect(wrapper.get('nav').classes()).toEqual(expect.arrayContaining(expectedClass.split(' ')));
    });

    it('shows the user name and translated role in the account actions', async () => {
        await signInAs(['technician']);

        const wrapper = mountWithApp(AccountActions);

        expect(wrapper.text()).toContain('Jane Doe');
        expect(wrapper.text()).toContain('Technician');
    });

    it('renders no banner by default', () => {
        const wrapper = mountWithApp(SubscriptionBanners);

        expect(wrapper.text()).toBe('');
    });

    it('shows the read-only banner when the subscription is read-only', () => {
        useSubscription().setReadOnly(true);

        const wrapper = mountWithApp(SubscriptionBanners);

        expect(wrapper.text()).toContain('Read-Only mode');
        expect(wrapper.text()).toContain('Renew Now');
    });

    it('shows the grace warning and lets the user dismiss it', async () => {
        useSubscription().setWarning('Payment pending since Monday');

        const wrapper = mountWithApp(SubscriptionBanners);

        expect(wrapper.text()).toContain('Payment pending since Monday');

        await wrapper.get('button').trigger('click');

        expect(wrapper.text()).not.toContain('Payment pending since Monday');
    });

    it('shows the read-only banner inside a layout after a 403 SUBSCRIPTION_READ_ONLY response', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(loginResponse(['agent']))
            .mockResolvedValueOnce(jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'Read only' }));
        const { session } = await signInAs(['agent'], fetchImpl as unknown as typeof fetch);
        const wrapper = mountLayout(AgentLayout);

        await session.logout();
        await flushPromises();

        expect(wrapper.text()).toContain('Read-Only mode');
    });
});

describe('agent layout responsiveness', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('keeps the sidebar closed on small screens until the toggle is pressed, and exposes its state', async () => {
        await signInAs(['agent']);

        const wrapper = mountLayout(AgentLayout);
        const toggle = wrapper.get('[data-test="menu-toggle"]');
        const sidebar = wrapper.get('#agent-sidebar');

        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(sidebar.classes()).toContain('-translate-x-full');

        await toggle.trigger('click');

        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(sidebar.classes()).toContain('translate-x-0');
        expect(sidebar.classes()).not.toContain('-translate-x-full');
    });
});
