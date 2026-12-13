import { describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { dayBounds, SLA_SAMPLE_SIZE, useAgentDashboard } from '../../composables/useAgentDashboard';
import { makeFieldOrder, makeTicket, paginated } from '../fixtures';

const NOW = new Date('2026-12-12T12:00:00');

function totalOf(total: number) {
    return paginated([], { total });
}

function makeApi() {
    return {
        tickets: vi.fn(async (query: Record<string, unknown>) => {
            if (query.per_page === SLA_SAMPLE_SIZE) {
                return {
                    ...paginated([
                        makeTicket({ id: 1, sla_state: 'warning' }),
                        makeTicket({ id: 2, sla_state: 'ok' }),
                        makeTicket({ id: 3, sla_state: 'breached' }),
                    ]),
                };
            }

            if (query.unassigned) {
                return totalOf(4);
            }

            if (query.mine) {
                return totalOf(2);
            }

            return totalOf(query.status === 'open' ? 9 : 3);
        }),
        orders: vi.fn(async (query: Record<string, unknown>) => {
            if (query.scheduled_from) {
                return paginated([makeFieldOrder({ id: 1 }), makeFieldOrder({ id: 2 })]);
            }

            return totalOf(query.status === 'in_progress' ? 5 : 6);
        }),
    };
}

describe('useAgentDashboard', () => {
    it('computes counters from meta.total and lists SLA risk with breached first', async () => {
        const api = makeApi();
        const dashboard = useAgentDashboard(api, { canSeeOrders: true, now: () => NOW });

        await dashboard.load();

        expect(dashboard.counters.value.byStatus.open).toBe(9);
        expect(dashboard.counters.value.byStatus.in_progress).toBe(3);
        expect(dashboard.counters.value.unassigned).toBe(4);
        expect(dashboard.counters.value.mine).toBe(2);
        expect(dashboard.counters.value.ordersInProgress).toBe(5);
        expect(dashboard.counters.value.ordersToSchedule).toBe(6);
        expect(dashboard.atRisk.value.map((ticket) => ticket.id)).toEqual([3, 1]);
        expect(dashboard.todayOrders.value).toHaveLength(2);
        expect(dashboard.hasLoaded.value).toBe(true);
        expect(dashboard.isLoading.value).toBe(false);
        expect(dashboard.hasFailed.value).toBe(false);
    });

    it('asks for today only, with the active statuses', async () => {
        const api = makeApi();

        await useAgentDashboard(api, { canSeeOrders: true, now: () => NOW }).load();

        const { from, to } = dayBounds(NOW);

        expect(api.orders).toHaveBeenCalledWith(
            expect.objectContaining({ scheduled_from: from, scheduled_to: to, status: 'scheduled,in_progress' })
        );
        expect(new Date(from).getTime()).toBeLessThan(NOW.getTime());
        expect(new Date(to).getTime()).toBeGreaterThan(NOW.getTime());
        expect(api.tickets).toHaveBeenCalledWith(
            expect.objectContaining({ unassigned: 1, status: 'open,in_progress,waiting_client,waiting_part' })
        );
    });

    it('skips service order queries without permission', async () => {
        const api = makeApi();
        const dashboard = useAgentDashboard(api, { canSeeOrders: false, now: () => NOW });

        await dashboard.load();

        expect(api.orders).not.toHaveBeenCalled();
        expect(dashboard.counters.value.ordersToday).toBeNull();
        expect(dashboard.counters.value.byStatus.open).toBe(9);
    });

    it('flags a sampled SLA list when there are more active tickets than the sample', async () => {
        const api = makeApi();

        api.tickets.mockImplementation(async (query: Record<string, unknown>) =>
            query.per_page === SLA_SAMPLE_SIZE ? paginated([], { total: 250 }) : totalOf(1)
        );

        const dashboard = useAgentDashboard(api, { canSeeOrders: false, now: () => NOW });

        await dashboard.load();

        expect(dashboard.isSlaSampled.value).toBe(true);
        expect(dashboard.atRisk.value).toEqual([]);
    });

    it('fails block by block: unknown counters become null while the rest still shows', async () => {
        const api = makeApi();
        const original = api.tickets.getMockImplementation()!;

        api.tickets.mockImplementation(async (query: Record<string, unknown>) => {
            if (query.mine) {
                throw new HttpError(500, 'boom', null, null);
            }

            return original(query);
        });

        const dashboard = useAgentDashboard(api, { canSeeOrders: true, now: () => NOW });

        await dashboard.load();

        expect(dashboard.counters.value.mine).toBeNull();
        expect(dashboard.counters.value.unassigned).toBe(4);
        expect(dashboard.hasFailed.value).toBe(false);
    });

    it('reports a total failure so the screen can offer a retry', async () => {
        const failing = vi.fn().mockRejectedValue(new TypeError('offline'));
        const dashboard = useAgentDashboard(
            { tickets: failing, orders: failing },
            { canSeeOrders: true, now: () => NOW }
        );

        await dashboard.load();

        expect(dashboard.hasFailed.value).toBe(true);
        expect(dashboard.atRisk.value).toEqual([]);
        expect(dashboard.counters.value.byStatus.open).toBeNull();
        expect(dashboard.isLoading.value).toBe(false);
    });
});
