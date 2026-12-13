import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { useServiceOrderList } from '../../composables/useServiceOrderList';
import type { FieldServiceOrder, Paginated } from '../../types/api';
import { emptyServiceOrderFilters } from '../../utils/serviceOrderQuery';

function page(ids: number[], current = 1, last = 3): Paginated<FieldServiceOrder> {
    return {
        data: ids.map((id) => ({ id, code: `OS-000${id}` }) as FieldServiceOrder),
        meta: { current_page: current, last_page: last, per_page: 15, total: 40, from: 1, to: ids.length },
    };
}

describe('useServiceOrderList', () => {
    const list = vi.fn();

    beforeEach(() => {
        list.mockReset();
        list.mockResolvedValue(page([1, 2]));
    });

    it('loads the first page', async () => {
        const state = useServiceOrderList({ list });

        await state.load();

        expect(list).toHaveBeenCalledWith({ page: 1, per_page: 15 });
        expect(state.orders.value).toHaveLength(2);
        expect(state.meta.value?.total).toBe(40);
        expect(state.hasLoaded.value).toBe(true);
        expect(state.isLoading.value).toBe(false);
    });

    it('goes back to page 1 when a filter changes and keeps earlier filters', async () => {
        const state = useServiceOrderList({ list }, { page: 3 });

        await state.applyFilters({ status: 'pending' });
        await state.applyFilters({ search: 'router' });

        expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 15, status: 'pending', search: 'router' });
        expect(state.page.value).toBe(1);
    });

    it('resets every filter', async () => {
        const state = useServiceOrderList(
            { list },
            { filters: { ...emptyServiceOrderFilters(), status: 'cancelled' } }
        );

        await state.resetFilters();

        expect(list).toHaveBeenLastCalledWith({ page: 1, per_page: 15 });
    });

    it('changes pages only inside the valid range', async () => {
        const state = useServiceOrderList({ list });

        await state.load();
        list.mockClear();

        await state.goToPage(0);
        await state.goToPage(9);
        await state.goToPage(1);

        expect(list).not.toHaveBeenCalled();

        await state.goToPage(2);

        expect(list).toHaveBeenCalledWith({ page: 2, per_page: 15 });
    });

    it('maps API errors and empties the list (403, network)', async () => {
        const state = useServiceOrderList({ list });

        list.mockRejectedValueOnce(new HttpError(403, 'Forbidden', null, null));
        await state.load();

        expect(state.error.value?.kind).toBe('forbidden');
        expect(state.orders.value).toEqual([]);
        expect(state.meta.value).toBeNull();

        list.mockRejectedValueOnce(new TypeError('offline'));
        await state.load();

        expect(state.error.value?.kind).toBe('network');
    });

    it('never lets a slow earlier response overwrite a newer one', async () => {
        const state = useServiceOrderList({ list });
        let resolveSlow: (value: Paginated<FieldServiceOrder>) => void = () => undefined;

        list.mockReturnValueOnce(new Promise((resolve) => (resolveSlow = resolve)));
        const slow = state.load();

        list.mockResolvedValueOnce(page([9]));
        await state.load();

        resolveSlow(page([1, 2]));
        await slow;

        expect(state.orders.value.map((order) => order.id)).toEqual([9]);
    });
});
