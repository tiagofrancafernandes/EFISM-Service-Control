import type { QueryValue } from './ticketQuery';

export interface ServiceOrderFilters {
    search: string;
    /** '' = every status, otherwise one status. */
    status: string;
    /** '' = everyone or a technician id. */
    technicianId: string;
}

export const SERVICE_ORDER_PER_PAGE = 15;

export function emptyServiceOrderFilters(): ServiceOrderFilters {
    return { search: '', status: '', technicianId: '' };
}

/**
 * Builds the query string of `GET /service-orders` from the UI filters. Empty filters are omitted.
 */
export function buildServiceOrderQuery(
    filters: ServiceOrderFilters,
    page: number,
    perPage: number = SERVICE_ORDER_PER_PAGE
): Record<string, QueryValue> {
    const query: Record<string, QueryValue> = { page, per_page: perPage };
    const search = filters.search.trim();

    if (search !== '') {
        query.search = search;
    }

    if (filters.status !== '') {
        query.status = filters.status;
    }

    if (/^\d+$/.test(filters.technicianId)) {
        query.technician_id = Number(filters.technicianId);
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

export function serviceOrderStateFromRoute(query: RouteQuery): { filters: ServiceOrderFilters; page: number } {
    const rawPage = Number.parseInt(firstValue(query.page), 10);

    return {
        filters: {
            search: firstValue(query.search),
            status: firstValue(query.status),
            technicianId: firstValue(query.technician),
        },
        page: Number.isFinite(rawPage) && rawPage > 0 ? rawPage : 1,
    };
}

export function serviceOrderStateToRoute(filters: ServiceOrderFilters, page: number): Record<string, string> {
    const query: Record<string, string> = {};

    if (filters.search.trim() !== '') {
        query.search = filters.search.trim();
    }

    if (filters.status !== '') {
        query.status = filters.status;
    }

    if (filters.technicianId !== '') {
        query.technician = filters.technicianId;
    }

    if (page > 1) {
        query.page = String(page);
    }

    return query;
}

export function hasActiveServiceOrderFilters(filters: ServiceOrderFilters): boolean {
    return filters.search.trim() !== '' || filters.status !== '' || filters.technicianId !== '';
}
