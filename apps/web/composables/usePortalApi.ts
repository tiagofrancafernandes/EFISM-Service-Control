import { useHttpClient, type HttpClient } from '@saas/ui';
import type {
    Category,
    FaqArticle,
    FaqCategory,
    Paginated,
    PortalServiceOrder,
    PublicTicket,
    Ticket,
    TicketPriority,
} from '../types/api';
import type { QueryValue } from '../utils/ticketQuery';
import { createTicketsApi } from './useTicketsApi';

const BASE = '/api/tenant';

export interface NewTicketPayload {
    title: string;
    description: string;
    priority: TicketPriority;
    category_id?: number;
}

export interface LookupPayload {
    protocol: string;
    email?: string;
    token?: string;
}

/**
 * Client portal endpoints. The API has no dedicated `/portal` prefix: clients use the regular tenant routes, which
 * are scoped to their own records by the policies (tickets they requested, public timeline only).
 */
export function createPortalApi(http: HttpClient) {
    return {
        ...createTicketsApi(http),

        async createTicket(payload: NewTicketPayload): Promise<Ticket> {
            const response = await http.post<{ data: Ticket }>(`${BASE}/tickets`, payload);

            return response.data;
        },

        categories: () =>
            http.get<Paginated<Category>>(`${BASE}/categories`, { query: { is_active: 1, per_page: 100 } }),

        serviceOrders: (ticketId: number) =>
            http.get<{ data: PortalServiceOrder[] }>(`${BASE}/service-orders`, {
                query: { ticket_id: ticketId, per_page: 50 },
            }),

        faqArticles: (query: Record<string, QueryValue>) =>
            http.get<Paginated<FaqArticle>>(`${BASE}/public/faq/articles`, { query }),

        async faqArticle(slug: string): Promise<FaqArticle> {
            const response = await http.get<{ data: FaqArticle }>(
                `${BASE}/public/faq/articles/${encodeURIComponent(slug)}`
            );

            return response.data;
        },

        faqCategories: () => http.get<{ data: FaqCategory[] }>(`${BASE}/public/faq/categories`),

        /**
         * Protocol plus the e-mail or the secret token. Sent without the bearer token: it is the endpoint a visitor
         * without an account uses, and a wrong proof must not look like an expired session.
         */
        async lookup(payload: LookupPayload): Promise<PublicTicket> {
            const response = await http.post<{ data: PublicTicket }>(`${BASE}/public/tickets/lookup`, payload, {
                authenticated: false,
            });

            return response.data;
        },
    };
}

export type PortalApi = ReturnType<typeof createPortalApi>;

export function usePortalApi(): PortalApi {
    return createPortalApi(useHttpClient());
}
