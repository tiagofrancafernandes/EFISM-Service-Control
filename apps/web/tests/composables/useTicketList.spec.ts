import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { useTicketList } from '../../composables/useTicketList';
import type { Paginated, Ticket } from '../../types/api';
import { emptyTicketFilters } from '../../utils/ticketQuery';

function page(items: number[], current = 1, last = 3): Paginated<Ticket> {
    return {
        data: items.map((id) => ({ id, protocol: `2026-00000${id}` }) as Ticket),
        meta: { current_page: current, last_page: last, per_page: 15, total: 40, from: 1, to: items.length },
    };
}

describe('useTicketList', () => {
    const list = vi.fn();

    beforeEach(() => {
        list.mockReset();
        list.mockResolvedValue(page([1, 2]));
    });

    it('loads the first page with default sorting and pagination', async () => {
        const state = useTicketList({ list });

        await state.load();

        expect(list).toHaveBeenCalledWith({ sort: '-created_at', page: 1, per_page: 15 });
        expect(state.tickets.value).toHaveLength(2);
        expect(state.meta.value?.total).toBe(40);
        expect(state.hasLoaded.value).toBe(true);
        expect(state.isLoading.value).toBe(false);
    });

    it('sends the new filter to the API and goes back to page 1', async () => {
        const state = useTicketList({ list }, { page: 3 });

        await state.applyFilters({ status: 'open', priority: 'high' });

        expect(list).toHaveBeenLastCalledWith({
            sort: '-created_at',
            page: 1,
            per_page: 15,
            status: 'open',
            priority: 'high',
        });
        expect(state.page.value).toBe(1);
    });

    it('keeps previous filters when applying a partial patch', async () => {
        const state = useTicketList({ list });

        await state.applyFilters({ status: 'open' });
        await state.applyFilters({ tags: ['#vip'] });

        expect(list).toHaveBeenLastCalledWith(expect.objectContaining({ status: 'open', tag: ['#vip'] }));
    });

    it('resets every filter', async () => {
        const state = useTicketList({ list }, { filters: { ...emptyTicketFilters(), status: 'closed' } });

        await state.resetFilters();

        expect(list).toHaveBeenLastCalledWith({ sort: '-created_at', page: 1, per_page: 15 });
    });

    it('navigates between pages within bounds only', async () => {
        const state = useTicketList({ list });

        await state.load();
        list.mockClear();

        await state.goToPage(2);
        expect(list).toHaveBeenCalledWith(expect.objectContaining({ page: 2 }));

        list.mockClear();
        await state.goToPage(0);
        await state.goToPage(4);
        await state.goToPage(2);

        expect(list).not.toHaveBeenCalled();
    });

    it('maps API failures and empties the list', async () => {
        list.mockRejectedValueOnce(new HttpError(403, 'Forbidden', null, null));

        const state = useTicketList({ list });

        await state.load();

        expect(state.error.value?.kind).toBe('forbidden');
        expect(state.tickets.value).toEqual([]);
        expect(state.meta.value).toBeNull();
    });

    it('maps a 401 and a 422 on the filters', async () => {
        const state = useTicketList({ list });

        list.mockRejectedValueOnce(new HttpError(401, 'Unauthenticated', null, null));
        await state.load();
        expect(state.error.value?.kind).toBe('unauthorized');

        list.mockRejectedValueOnce(new HttpError(422, 'Invalid', null, { errors: { status: ['Invalid status'] } }));
        await state.load();
        expect(state.error.value?.kind).toBe('validation');
    });

    it('ignores a slow response that arrives after a newer request', async () => {
        let resolveSlow: (value: Paginated<Ticket>) => void = () => undefined;

        list.mockReturnValueOnce(new Promise((resolve) => (resolveSlow = resolve)));
        list.mockResolvedValueOnce(page([9]));

        const state = useTicketList({ list });
        const slow = state.load();

        await state.applyFilters({ status: 'open' });
        resolveSlow(page([1, 2, 3]));
        await slow;

        expect(state.tickets.value.map((ticket) => ticket.id)).toEqual([9]);
    });
});
