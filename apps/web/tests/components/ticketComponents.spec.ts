import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import TicketActionsPanel from '../../components/tickets/TicketActionsPanel.vue';
import TicketFilters from '../../components/tickets/TicketFilters.vue';
import TicketTimeline from '../../components/tickets/TicketTimeline.vue';
import TimelineComposer from '../../components/tickets/TimelineComposer.vue';
import { resolveTicketCapabilities } from '../../utils/ticketCapabilities';
import { emptyTicketFilters } from '../../utils/ticketQuery';
import { mountWithApp } from '../helpers';
import { makeEntry, makeTicket } from '../fixtures';
import { ADMIN_PERMISSIONS, AGENT_PERMISSIONS, CLIENT_PERMISSIONS, TECHNICIAN_PERMISSIONS } from '../apiMock';

describe('TicketFilters', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    const departments = [{ id: 1, name: 'Support' }] as never[];

    it('debounces the protocol search and emits a single change', async () => {
        const wrapper = mountWithApp(TicketFilters, { props: { filters: emptyTicketFilters(), departments } });
        const input = wrapper.get('#filter-search');

        await input.setValue('2026-0');
        await input.setValue('2026-000001');
        vi.advanceTimersByTime(349);

        expect(wrapper.emitted('change')).toBeUndefined();

        vi.advanceTimersByTime(2);

        expect(wrapper.emitted('change')).toEqual([[{ search: '2026-000001' }]]);
    });

    it('emits the selected status, priority, queue and assignee', async () => {
        const wrapper = mountWithApp(TicketFilters, { props: { filters: emptyTicketFilters(), departments } });

        await wrapper.get('#filter-status').setValue('open');
        await wrapper.get('#filter-priority').setValue('critical');
        await wrapper.get('#filter-department').setValue('1');
        await wrapper.get('#filter-assignee').setValue('unassigned');

        expect(wrapper.emitted('change')).toEqual([
            [{ status: 'open' }],
            [{ priority: 'critical' }],
            [{ departmentId: '1' }],
            [{ assignee: 'unassigned' }],
        ]);
    });

    it('adds tags on Enter without duplicating and removes them', async () => {
        const wrapper = mountWithApp(TicketFilters, {
            props: { filters: { ...emptyTicketFilters(), tags: ['#vip'] }, departments },
        });
        const input = wrapper.get('#filter-tags');

        await input.setValue('#vip');
        await input.trigger('keydown', { key: 'Enter' });

        expect(wrapper.emitted('change')).toBeUndefined();

        await input.setValue('#urgent');
        await input.trigger('keydown', { key: 'Enter' });

        expect(wrapper.emitted('change')).toEqual([[{ tags: ['#vip', '#urgent'] }]]);

        await wrapper.get('button[aria-label="Remove tag #vip"]').trigger('click');

        expect(wrapper.emitted('change')?.[1]).toEqual([{ tags: [] }]);
    });

    it('shows the clear button only when a filter is active', async () => {
        const wrapper = mountWithApp(TicketFilters, { props: { filters: emptyTicketFilters(), departments } });

        expect(wrapper.find('[data-test="filters-reset"]').exists()).toBe(false);

        await wrapper.setProps({ filters: { ...emptyTicketFilters(), status: 'open' } });
        await wrapper.get('[data-test="filters-reset"]').trigger('click');

        expect(wrapper.emitted('reset')).toHaveLength(1);
    });
});

describe('TimelineComposer', () => {
    const base = {
        modes: ['public', 'internal'],
        mode: 'public',
        content: '',
        files: [],
        contentError: null,
        error: null,
        isSending: false,
    };

    it('shows the mode tabs only when more than one mode is available and switches between them', async () => {
        const wrapper = mountWithApp(TimelineComposer, { props: base });

        expect(wrapper.find('[data-test="mode-public"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="mode-internal"]').exists()).toBe(true);

        await wrapper.get('[data-test="mode-internal"]').trigger('click');

        expect(wrapper.emitted('update:mode')).toEqual([['internal']]);
    });

    it('renders no internal tab for a client (public only)', () => {
        const wrapper = mountWithApp(TimelineComposer, { props: { ...base, modes: ['public'] } });

        expect(wrapper.find('[data-test="mode-internal"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="mode-public"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Internal note');
    });

    it('warns that internal notes are staff only and hides file attachments in that mode', () => {
        const wrapper = mountWithApp(TimelineComposer, { props: { ...base, mode: 'internal' } });

        expect(wrapper.text()).toContain('Only staff can see internal notes');
        expect(wrapper.find('[data-test="composer-files"]').exists()).toBe(false);
    });

    it('renders an unavailable message when the user can not reply', () => {
        const wrapper = mountWithApp(TimelineComposer, { props: { ...base, modes: [] } });

        expect(wrapper.find('[data-test="composer"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="composer-unavailable"]').exists()).toBe(true);
    });

    it('shows the validation message and emits send on submit', async () => {
        const wrapper = mountWithApp(TimelineComposer, {
            props: { ...base, contentError: 'validation.contentRequired' },
        });

        expect(wrapper.get('[role="alert"]').text()).toBe('Write a message before sending.');

        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('send')).toHaveLength(1);
    });
});

describe('TicketActionsPanel', () => {
    function mountPanel(permissions: string[], ticketPartial = {}, extra: Record<string, unknown> = {}) {
        const ticket = makeTicket(ticketPartial);

        return mountWithApp(TicketActionsPanel, {
            props: {
                ticket,
                capabilities: resolveTicketCapabilities(permissions, ticket, false),
                staff: [{ id: 4, name: 'Bob Agent' }],
                currentUserId: 2,
                isBusy: false,
                error: null,
                ...extra,
            },
        });
    }

    it('offers only the transitions allowed by the state machine', () => {
        const wrapper = mountPanel(AGENT_PERMISSIONS, {
            status: 'resolved',
            allowed_transitions: ['in_progress', 'closed'],
        });
        const options = wrapper.findAll('#next-status option').map((option) => option.text());

        expect(options).toEqual(['Select the new status', 'In progress', 'Closed']);
    });

    it('emits the chosen status when applied and keeps Apply disabled until one is picked', async () => {
        const wrapper = mountPanel(AGENT_PERMISSIONS);

        expect(wrapper.get('[data-test="status-apply"]').attributes('disabled')).toBeDefined();

        await wrapper.get('#next-status').setValue('resolved');
        await wrapper.get('[data-test="status-apply"]').trigger('click');

        expect(wrapper.emitted('changeStatus')).toEqual([['resolved']]);
    });

    it('lets an agent assign to themselves and unassign, but not choose other users', async () => {
        const wrapper = mountPanel(AGENT_PERMISSIONS, { assignee_id: 7, assignee: { id: 7, name: 'Carl' } });

        expect(wrapper.find('select#assignee').exists()).toBe(false);

        await wrapper.get('[data-test="assign-me"]').trigger('click');
        await wrapper.get('[data-test="unassign"]').trigger('click');

        expect(wrapper.emitted('assign')).toEqual([[2], [null]]);
    });

    it('hides "assign to me" when the current user is already the assignee', () => {
        const wrapper = mountPanel(AGENT_PERMISSIONS, { assignee_id: 2, assignee: { id: 2, name: 'Me' } });

        expect(wrapper.find('[data-test="assign-me"]').exists()).toBe(false);
    });

    it('lets an admin pick any staff member', async () => {
        const wrapper = mountPanel(ADMIN_PERMISSIONS);

        expect(wrapper.find('select#assignee').exists()).toBe(true);

        await wrapper.get('select#assignee').setValue('4');

        expect(wrapper.emitted('assign')).toEqual([[4]]);
    });

    it.each([
        ['technician', TECHNICIAN_PERMISSIONS],
        ['client', CLIENT_PERMISSIONS],
    ])('renders no write controls for a %s', (_role, permissions) => {
        const wrapper = mountPanel(permissions);

        expect(wrapper.find('[data-test="status-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="assign-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="convert"]').exists()).toBe(false);
    });

    it('hides every control on a closed ticket', () => {
        const wrapper = mountPanel(ADMIN_PERMISSIONS, { status: 'closed', allowed_transitions: [] });

        expect(wrapper.find('[data-test="status-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="assign-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="convert"]').exists()).toBe(false);
    });

    it('asks for confirmation before converting to a service order', async () => {
        const wrapper = mountPanel(AGENT_PERMISSIONS);

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);

        await wrapper.get('[data-test="convert"]').trigger('click');

        expect(wrapper.get('[role="dialog"]').text()).toContain('2026-000005');
        expect(wrapper.emitted('convert')).toBeUndefined();

        await wrapper.get('[data-test="convert-confirm"]').trigger('click');

        expect(wrapper.emitted('convert')).toEqual([[undefined]]);
    });

    it('shows the mapped API error', () => {
        const wrapper = mountPanel(
            AGENT_PERMISSIONS,
            {},
            {
                error: { kind: 'forbidden', messageKey: 'errors.forbidden', fieldErrors: {}, serverMessage: null },
            }
        );

        expect(wrapper.get('[role="alert"]').text()).toContain('You do not have permission');
    });
});

describe('TicketTimeline', () => {
    it('marks internal entries and renders content as plain text (no HTML injection)', () => {
        const entries = [
            makeEntry({ id: 1, content: '<img src=x onerror=alert(1)>' }),
            makeEntry({ id: 2, type: 'internal_note', is_internal: true, content: 'Staff only' }),
        ];
        const wrapper = mountWithApp(TicketTimeline, { props: { entries } });
        const rows = wrapper.findAll('[data-test="timeline-entry"]');

        expect(rows).toHaveLength(2);
        expect(rows[0].find('img').exists()).toBe(false);
        expect(rows[0].text()).toContain('<img src=x onerror=alert(1)>');
        expect(rows[0].find('[data-test="internal-badge"]').exists()).toBe(false);
        expect(rows[1].find('[data-test="internal-badge"]').exists()).toBe(true);
    });

    it('describes system events and translates the statuses', () => {
        const wrapper = mountWithApp(TicketTimeline, {
            props: {
                entries: [
                    makeEntry({ type: 'status_change', content: null, metadata: { from: 'open', to: 'resolved' } }),
                    makeEntry({
                        id: 3,
                        type: 'assignment',
                        is_internal: true,
                        content: null,
                        metadata: { to: { id: 4, name: 'Bob' } },
                    }),
                ],
            },
        });

        expect(wrapper.text()).toContain('Ana Agent changed the status from Open to Resolved');
        expect(wrapper.text()).toContain('Ana Agent assigned the ticket to Bob');
    });

    it('lists attachments and emits download', async () => {
        const wrapper = mountWithApp(TicketTimeline, {
            props: {
                entries: [
                    makeEntry({
                        attachments: [{ id: 12, original_name: 'log.pdf', mime_type: 'application/pdf', size: 2048 }],
                    }),
                ],
            },
        });

        await wrapper.get('li li button').trigger('click');

        expect(wrapper.emitted('download')).toEqual([[12]]);
        expect(wrapper.text()).toContain('2.0 KB');
    });

    it('shows the empty state and the load more button', async () => {
        const wrapper = mountWithApp(TicketTimeline, { props: { entries: [], hasMore: true } });

        expect(wrapper.text()).toContain('No activity yet.');

        await wrapper.get('button').trigger('click');

        expect(wrapper.emitted('loadMore')).toHaveLength(1);
    });
});
