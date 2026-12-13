import { describe, expect, it } from 'vitest';
import ServiceOrderActionsPanel from '../../components/serviceOrders/ServiceOrderActionsPanel.vue';
import ServiceOrderFilters from '../../components/serviceOrders/ServiceOrderFilters.vue';
import ServiceOrderPhotos from '../../components/serviceOrders/ServiceOrderPhotos.vue';
import ServiceOrderTable from '../../components/serviceOrders/ServiceOrderTable.vue';
import TicketServiceOrdersPanel from '../../components/tickets/TicketServiceOrdersPanel.vue';
import { mountWithApp } from '../helpers';
import { makeFieldOrder, makePhoto } from '../fixtures';
import { emptyServiceOrderFilters } from '../../utils/serviceOrderQuery';
import type { TenantUser } from '../../types/api';

const FULL = { canSchedule: true, canCancel: true, canPickTechnician: true, canDownloadPdf: true, canViewPhotos: true };
const NONE = {
    canSchedule: false,
    canCancel: false,
    canPickTechnician: false,
    canDownloadPdf: false,
    canViewPhotos: false,
};
const technicians = [{ id: 7, name: 'Tom Tech', roles: ['technician'] }] as TenantUser[];

function mountPanel(overrides: Record<string, unknown> = {}) {
    return mountWithApp(ServiceOrderActionsPanel, {
        props: {
            capabilities: FULL,
            technicians,
            currentTechnicianId: 7,
            currentTechnicianName: 'Tom Tech',
            currentScheduledFor: '2026-12-20T15:00:00Z',
            isBusy: false,
            isPdfBusy: false,
            error: null,
            fieldErrors: {},
            ...overrides,
        },
    });
}

describe('ServiceOrderActionsPanel', () => {
    it('shows every action the capabilities allow', () => {
        const wrapper = mountPanel();

        expect(wrapper.find('[data-test="schedule-open"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="pdf-download"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="cancel-open"]').exists()).toBe(true);
    });

    it('shows a message and no button when nothing is allowed', () => {
        const wrapper = mountPanel({ capabilities: NONE });

        expect(wrapper.find('[data-test="no-actions"]').exists()).toBe(true);
        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('opens the schedule dialog prefilled and emits the form', async () => {
        const wrapper = mountPanel();

        await wrapper.get('[data-test="schedule-open"]').trigger('click');

        const select = wrapper.get<HTMLSelectElement>('#schedule-technician');

        expect(select.element.value).toBe('7');
        expect(wrapper.get<HTMLInputElement>('#schedule-date').element.value).not.toBe('');

        await wrapper.get('#schedule-date').setValue('2027-01-02T10:30');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('schedule')?.[0]).toEqual([{ technicianId: '7', scheduledFor: '2027-01-02T10:30' }]);
        expect(wrapper.emitted('dismiss')).toBeTruthy();
    });

    it('shows field errors inside the schedule dialog', async () => {
        const wrapper = mountPanel({ fieldErrors: { scheduled_for: 'serviceOrders.validation.datePast' } });

        await wrapper.get('[data-test="schedule-open"]').trigger('click');

        expect(wrapper.get('#schedule-date-error').text()).toBe('Choose a future date and time.');
        expect(wrapper.get('#schedule-date').attributes('aria-invalid')).toBe('true');
    });

    it('keeps the current technician for sessions that cannot pick one', async () => {
        const wrapper = mountPanel({ capabilities: { ...FULL, canPickTechnician: false }, technicians: [] });

        await wrapper.get('[data-test="schedule-open"]').trigger('click');

        expect(wrapper.find('select#schedule-technician').exists()).toBe(false);
        expect(wrapper.get('p#schedule-technician').text()).toContain('Tom Tech');
        expect(wrapper.get('p#schedule-technician').text()).toContain('current technician is kept');
    });

    it('asks an administrator when there is no technician and none can be picked', async () => {
        const wrapper = mountPanel({
            capabilities: { ...FULL, canPickTechnician: false },
            technicians: [],
            currentTechnicianId: null,
            currentTechnicianName: null,
        });

        await wrapper.get('[data-test="schedule-open"]').trigger('click');

        expect(wrapper.get('p#schedule-technician').text()).toContain('Ask an administrator');
    });

    it('emits the cancellation reason from the dialog and the PDF request', async () => {
        const wrapper = mountPanel();

        await wrapper.get('[data-test="cancel-open"]').trigger('click');
        await wrapper.get('#cancel-reason').setValue('Customer gave up');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('cancel')?.[0]).toEqual(['Customer gave up']);

        await wrapper.get('[data-test="pdf-download"]').trigger('click');

        expect(wrapper.emitted('download')).toHaveLength(1);
    });

    it('shows the cancel field error and closes dialogs on closeAll', async () => {
        const wrapper = mountPanel({ fieldErrors: { reason: 'serviceOrders.validation.reasonRequired' } });

        await wrapper.get('[data-test="cancel-open"]').trigger('click');

        expect(wrapper.get('#cancel-reason-error').text()).toBe('Tell why the order is being cancelled.');

        (wrapper.vm as unknown as { closeAll: () => void }).closeAll();
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('closes the dialog with Escape', async () => {
        const wrapper = mountPanel();

        await wrapper.get('[data-test="cancel-open"]').trigger('click');
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });
});

describe('ServiceOrderFilters', () => {
    it('emits status and technician changes and hides the technician filter without technicians', async () => {
        const wrapper = mountWithApp(ServiceOrderFilters, {
            props: { filters: emptyServiceOrderFilters(), technicians },
        });

        await wrapper.get('#so-filter-status').setValue('pending');
        await wrapper.get('#so-filter-technician').setValue('7');

        expect(wrapper.emitted('change')).toEqual([[{ status: 'pending' }], [{ technicianId: '7' }]]);

        const bare = mountWithApp(ServiceOrderFilters, { props: { filters: emptyServiceOrderFilters() } });

        expect(bare.find('#so-filter-technician').exists()).toBe(false);
    });

    it('debounces the search and offers a reset only with active filters', async () => {
        const wrapper = mountWithApp(ServiceOrderFilters, { props: { filters: emptyServiceOrderFilters() } });

        expect(wrapper.find('[data-test="filters-reset"]').exists()).toBe(false);

        await wrapper.get('#so-filter-search').setValue('router');
        expect(wrapper.emitted('change')).toBeUndefined();

        await new Promise((resolve) => setTimeout(resolve, 400));

        expect(wrapper.emitted('change')?.[0]).toEqual([{ search: 'router' }]);

        await wrapper.setProps({ filters: { ...emptyServiceOrderFilters(), status: 'pending' } });
        await wrapper.get('[data-test="filters-reset"]').trigger('click');

        expect(wrapper.emitted('reset')).toHaveLength(1);
    });
});

describe('ServiceOrderTable', () => {
    it('renders desktop rows and mobile cards with links, technician and schedule fallbacks', () => {
        const wrapper = mountWithApp(ServiceOrderTable, {
            props: {
                orders: [
                    makeFieldOrder({ id: 3 }),
                    makeFieldOrder({
                        id: 4,
                        code: 'OS-0004',
                        technician: null,
                        scheduled_for: null,
                        status: 'pending',
                    }),
                ],
            },
        });

        expect(wrapper.findAll('[data-test="order-row"]')).toHaveLength(2);
        expect(wrapper.findAll('[data-test="order-card"]')).toHaveLength(2);
        expect(wrapper.html()).toContain('/agent/service-orders/3');
        expect(wrapper.text()).toContain('Tom Tech');
        expect(wrapper.text()).toContain('Unassigned');
        expect(wrapper.text()).toContain('Not scheduled');
    });
});

describe('ServiceOrderPhotos', () => {
    it('groups photos by kind and emits the one to open', async () => {
        const wrapper = mountWithApp(ServiceOrderPhotos, {
            props: { photos: [makePhoto({ id: 1 }), makePhoto({ id: 2, kind: 'after', original_name: 'after.jpg' })] },
        });

        expect(wrapper.get('[data-test="photos-before"]').text()).toContain('router.jpg');
        expect(wrapper.get('[data-test="photos-after"]').text()).toContain('after.jpg');

        await wrapper.findAll('[data-test="photo-open"]')[1].trigger('click');

        expect(wrapper.emitted('open')?.[0]).toEqual([2]);
    });

    it('shows an empty state', () => {
        const wrapper = mountWithApp(ServiceOrderPhotos, { props: { photos: [] } });

        expect(wrapper.find('[data-test="photos-empty"]').exists()).toBe(true);
    });
});

describe('TicketServiceOrdersPanel', () => {
    it('lists orders as links, with loading, empty and error states', () => {
        const filled = mountWithApp(TicketServiceOrdersPanel, {
            props: { orders: [makeFieldOrder()], isLoading: false, error: null },
        });

        expect(filled.findAll('[data-test="ticket-order"]')).toHaveLength(1);
        expect(filled.html()).toContain('/agent/service-orders/3');

        const loading = mountWithApp(TicketServiceOrdersPanel, { props: { orders: [], isLoading: true, error: null } });

        expect(loading.find('[data-test="orders-loading"]').exists()).toBe(true);

        const empty = mountWithApp(TicketServiceOrdersPanel, { props: { orders: [], isLoading: false, error: null } });

        expect(empty.find('[data-test="orders-empty"]').exists()).toBe(true);

        const failed = mountWithApp(TicketServiceOrdersPanel, {
            props: {
                orders: [],
                isLoading: false,
                error: { kind: 'forbidden', messageKey: 'errors.forbidden', fieldErrors: {}, serverMessage: null },
            },
        });

        expect(failed.find('[role="alert"]').exists()).toBe(true);
        expect(failed.find('[data-test="orders-empty"]').exists()).toBe(false);
    });
});
