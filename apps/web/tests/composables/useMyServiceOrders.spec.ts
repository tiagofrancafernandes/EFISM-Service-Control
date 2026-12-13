import { describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { useMyServiceOrders } from '../../composables/useMyServiceOrders';
import { makeFieldOrder, paginated } from '../fixtures';

const NOW = new Date(2026, 11, 12, 10, 0, 0);
const at = (day: number, hour: number) => new Date(2026, 11, day, hour).toISOString();

describe('useMyServiceOrders', () => {
    it('groups the technician orders and opens on today by default', async () => {
        const api = {
            list: vi
                .fn()
                .mockResolvedValue(
                    paginated([
                        makeFieldOrder({ id: 1, scheduled_for: at(12, 14) }),
                        makeFieldOrder({ id: 2, scheduled_for: at(14, 9) }),
                    ])
                ),
        };
        const orders = useMyServiceOrders(api, () => NOW);

        await orders.load();

        expect(orders.counts.value).toEqual({ inProgress: 0, today: 1, upcoming: 1 });
        expect(orders.activeTab.value).toBe('today');
        expect(orders.visibleOrders.value.map((order) => order.id)).toEqual([1]);

        orders.selectTab('upcoming');

        expect(orders.visibleOrders.value.map((order) => order.id)).toEqual([2]);
    });

    it('opens on the running order when there is one', async () => {
        const api = {
            list: vi
                .fn()
                .mockResolvedValue(
                    paginated([makeFieldOrder({ id: 9, status: 'in_progress' }), makeFieldOrder({ id: 1 })])
                ),
        };
        const orders = useMyServiceOrders(api, () => NOW);

        await orders.load();

        expect(orders.activeTab.value).toBe('inProgress');
        expect(orders.visibleOrders.value.map((order) => order.id)).toEqual([9]);
    });

    it('handles an empty list', async () => {
        const orders = useMyServiceOrders({ list: vi.fn().mockResolvedValue(paginated([])) }, () => NOW);

        await orders.load();

        expect(orders.visibleOrders.value).toEqual([]);
        expect(orders.loadError.value).toBeNull();
    });

    it.each([
        [new HttpError(401, 'x', null, {}), 'unauthorized'],
        [new HttpError(403, 'x', null, {}), 'forbidden'],
        [new HttpError(403, 'x', 'SUBSCRIPTION_READ_ONLY', {}), 'readOnly'],
        [new TypeError('Failed to fetch'), 'network'],
    ])('exposes the load failure as %#', async (failure, kind) => {
        const orders = useMyServiceOrders({ list: vi.fn().mockRejectedValue(failure) }, () => NOW);

        await orders.load();

        expect(orders.loadError.value?.kind).toBe(kind);
        expect(orders.isLoading.value).toBe(false);
    });
});
