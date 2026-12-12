import { describe, expect, it } from 'vitest';
import {
    buildTicketQuery,
    emptyTicketFilters,
    hasActiveFilters,
    ticketStateFromRoute,
    ticketStateToRoute,
} from '../../utils/ticketQuery';

describe('buildTicketQuery', () => {
    it('sends only sorting and pagination when no filter is active', () => {
        expect(buildTicketQuery(emptyTicketFilters(), 1)).toEqual({ sort: '-created_at', page: 1, per_page: 15 });
    });

    it('maps every filter to the API parameter names', () => {
        const query = buildTicketQuery(
            {
                search: '  printer ',
                status: 'open',
                priority: 'high',
                departmentId: '3',
                assignee: '7',
                tags: ['#a', '#b'],
            },
            2,
            30
        );

        expect(query).toEqual({
            sort: '-created_at',
            page: 2,
            per_page: 30,
            search: 'printer',
            status: 'open',
            priority: 'high',
            department_id: '3',
            assignee_id: 7,
            tag: ['#a', '#b'],
        });
    });

    it('translates the "mine" and "unassigned" assignee shortcuts to flags', () => {
        expect(buildTicketQuery({ ...emptyTicketFilters(), assignee: 'mine' }, 1)).toMatchObject({ mine: 1 });
        expect(buildTicketQuery({ ...emptyTicketFilters(), assignee: 'unassigned' }, 1)).toMatchObject({
            unassigned: 1,
        });
        expect(buildTicketQuery({ ...emptyTicketFilters(), assignee: 'mine' }, 1)).not.toHaveProperty('assignee_id');
    });

    it('ignores a blank search made only of spaces', () => {
        expect(buildTicketQuery({ ...emptyTicketFilters(), search: '   ' }, 1)).not.toHaveProperty('search');
    });
});

describe('URL state', () => {
    it('round-trips filters and page through the route query', () => {
        const filters = {
            search: 'router',
            status: 'in_progress',
            priority: '',
            departmentId: '2',
            assignee: 'mine',
            tags: ['#urgent', '#vip'],
        };

        const query = ticketStateToRoute(filters, 3);

        expect(query).toEqual({
            search: 'router',
            status: 'in_progress',
            department: '2',
            assignee: 'mine',
            tags: '#urgent,#vip',
            page: '3',
        });
        expect(ticketStateFromRoute(query)).toEqual({ filters, page: 3 });
    });

    it('omits page 1 and empty filters from the URL', () => {
        expect(ticketStateToRoute(emptyTicketFilters(), 1)).toEqual({});
    });

    it('falls back to page 1 for invalid page values and reads the first of repeated params', () => {
        expect(ticketStateFromRoute({ page: 'abc' }).page).toBe(1);
        expect(ticketStateFromRoute({ page: '-4' }).page).toBe(1);
        expect(ticketStateFromRoute({ status: ['open', 'closed'] }).filters.status).toBe('open');
    });
});

describe('hasActiveFilters', () => {
    it('is false for empty filters and true when any filter is set', () => {
        expect(hasActiveFilters(emptyTicketFilters())).toBe(false);
        expect(hasActiveFilters({ ...emptyTicketFilters(), tags: ['x'] })).toBe(true);
        expect(hasActiveFilters({ ...emptyTicketFilters(), search: ' ' })).toBe(false);
    });
});
