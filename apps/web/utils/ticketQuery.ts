export interface TicketFilters {
    search: string;
    status: string;
    priority: string;
    departmentId: string;
    /** '' = everyone, 'mine', 'unassigned' or a user id. */
    assignee: string;
    tags: string[];
}

export const DEFAULT_PER_PAGE = 15;

export function emptyTicketFilters(): TicketFilters {
    return { search: '', status: '', priority: '', departmentId: '', assignee: '', tags: [] };
}

export type QueryValue = string | number | boolean | Array<string | number> | undefined;

/**
 * Builds the API query string of `GET /tickets` from the UI filters. Empty filters are omitted.
 */
export function buildTicketQuery(
    filters: TicketFilters,
    page: number,
    perPage: number = DEFAULT_PER_PAGE
): Record<string, QueryValue> {
    const query: Record<string, QueryValue> = {
        sort: '-created_at',
        page,
        per_page: perPage,
    };

    const search = filters.search.trim();

    if (search.length > 0) {
        query.search = search;
    }

    if (filters.status !== '') {
        query.status = filters.status;
    }

    if (filters.priority !== '') {
        query.priority = filters.priority;
    }

    if (filters.departmentId !== '') {
        query.department_id = filters.departmentId;
    }

    if (filters.assignee === 'mine') {
        query.mine = 1;
    }

    if (filters.assignee === 'unassigned') {
        query.unassigned = 1;
    }

    if (/^\d+$/.test(filters.assignee)) {
        query.assignee_id = Number(filters.assignee);
    }

    if (filters.tags.length > 0) {
        query.tag = filters.tags;
    }

    return query;
}

type RouteQuery = Record<string, string | null | Array<string | null> | undefined>;

function firstValue(value: RouteQuery[string]): string {
    if (Array.isArray(value)) {
        return value[0] ?? '';
    }

    return value ?? '';
}

/**
 * Restores filters and page from the page URL, so a filtered queue can be shared and survives a reload.
 */
export function ticketStateFromRoute(query: RouteQuery): { filters: TicketFilters; page: number } {
    const rawPage = Number.parseInt(firstValue(query.page), 10);
    const tags = firstValue(query.tags)
        .split(',')
        .map((tag) => tag.trim())
        .filter((tag) => tag.length > 0);

    return {
        filters: {
            search: firstValue(query.search),
            status: firstValue(query.status),
            priority: firstValue(query.priority),
            departmentId: firstValue(query.department),
            assignee: firstValue(query.assignee),
            tags,
        },
        page: Number.isFinite(rawPage) && rawPage > 0 ? rawPage : 1,
    };
}

export function ticketStateToRoute(filters: TicketFilters, page: number): Record<string, string> {
    const query: Record<string, string> = {};

    if (filters.search.trim() !== '') {
        query.search = filters.search.trim();
    }

    if (filters.status !== '') {
        query.status = filters.status;
    }

    if (filters.priority !== '') {
        query.priority = filters.priority;
    }

    if (filters.departmentId !== '') {
        query.department = filters.departmentId;
    }

    if (filters.assignee !== '') {
        query.assignee = filters.assignee;
    }

    if (filters.tags.length > 0) {
        query.tags = filters.tags.join(',');
    }

    if (page > 1) {
        query.page = String(page);
    }

    return query;
}

export function hasActiveFilters(filters: TicketFilters): boolean {
    return (
        filters.search.trim() !== '' ||
        filters.status !== '' ||
        filters.priority !== '' ||
        filters.departmentId !== '' ||
        filters.assignee !== '' ||
        filters.tags.length > 0
    );
}
