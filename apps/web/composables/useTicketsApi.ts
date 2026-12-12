import { useHttpClient, type HttpClient } from '@saas/ui';
import type {
    Attachment,
    Customer,
    Department,
    Paginated,
    ServiceChannel,
    ServiceRecord,
    SlaPolicy,
    SlaTemplate,
    Tag,
    TenantUser,
    Ticket,
    TicketStatus,
    TimelineEntry,
} from '../types/api';
import type { QueryValue } from '../utils/ticketQuery';

const BASE = '/api/tenant';

export interface ServiceRecordList extends Paginated<ServiceRecord> {
    total_minutes: number;
}

export interface ServiceRecordPayload {
    channel: ServiceChannel;
    minutes_spent: number;
    summary: string;
}

/**
 * Thin typed wrapper over the tenant API for the ticket screens. No state, no error handling: callers map errors.
 */
export function createTicketsApi(http: HttpClient) {
    return {
        list: (query: Record<string, QueryValue>) => http.get<Paginated<Ticket>>(`${BASE}/tickets`, { query }),

        async get(id: number): Promise<Ticket> {
            const response = await http.get<{ data: Ticket }>(`${BASE}/tickets/${id}`);

            return response.data;
        },

        async changeStatus(id: number, status: TicketStatus): Promise<Ticket> {
            const response = await http.post<{ data: Ticket }>(`${BASE}/tickets/${id}/status`, { status });

            return response.data;
        },

        async assign(id: number, assigneeId: number | null): Promise<Ticket> {
            const response = await http.put<{ data: Ticket }>(`${BASE}/tickets/${id}/assignee`, {
                assignee_id: assigneeId,
            });

            return response.data;
        },

        async updateTags(id: number, tags: string[]): Promise<Ticket> {
            const response = await http.put<{ data: Ticket }>(`${BASE}/tickets/${id}`, { tags });

            return response.data;
        },

        timeline: (id: number, page: number, perPage: number) =>
            http.get<Paginated<TimelineEntry>>(`${BASE}/tickets/${id}/timeline`, {
                query: { order: 'asc', page, per_page: perPage },
            }),

        reply(id: number, content: string, files: File[]): Promise<{ data: TimelineEntry }> {
            const form = new FormData();

            form.append('content', content);

            for (const file of files) {
                form.append('attachments[]', file);
            }

            return http.post(`${BASE}/tickets/${id}/replies`, form);
        },

        note: (id: number, content: string) =>
            http.post<{ data: TimelineEntry }>(`${BASE}/tickets/${id}/notes`, { content }),

        serviceRecords: (id: number) =>
            http.get<ServiceRecordList>(`${BASE}/tickets/${id}/service-records`, { query: { per_page: 50 } }),

        addServiceRecord: (id: number, payload: ServiceRecordPayload) =>
            http.post<{ data: ServiceRecord }>(`${BASE}/tickets/${id}/service-records`, payload),

        attachments: (id: number) =>
            http.get<Paginated<Attachment>>(`${BASE}/attachments`, {
                query: { attachable_type: 'ticket', attachable_id: id, per_page: 50 },
            }),

        uploadAttachment(id: number, file: File): Promise<{ data: Attachment }> {
            const form = new FormData();

            form.append('attachable_type', 'ticket');
            form.append('attachable_id', String(id));
            form.append('file', file);

            return http.post(`${BASE}/attachments`, form);
        },

        removeAttachment: (id: number) => http.delete(`${BASE}/attachments/${id}`),

        async attachmentUrl(id: number): Promise<string> {
            const response = await http.get<{ data: { url: string } }>(`${BASE}/attachments/${id}/url`);

            return response.data.url;
        },

        /**
         * Service order conversion (006-01). `justification` is only needed when the ticket already has an active
         * order; resolved and closed tickets are rejected with 422.
         */
        convertToServiceOrder: (id: number, justification?: string) =>
            http.post<{ data: { id: number } }>(`${BASE}/tickets/${id}/service-orders`, { justification }),
    };
}

/**
 * Lookups and admin resources. Listing endpoints are paginated; lookups ask for large pages.
 */
export function createDirectoryApi(http: HttpClient) {
    return {
        departments: (query: Record<string, QueryValue> = { per_page: 100 }) =>
            http.get<Paginated<Department>>(`${BASE}/departments`, { query }),
        tags: (search: string) => http.get<Paginated<Tag>>(`${BASE}/tags`, { query: { search, per_page: 20 } }),
        users: (role?: string) => http.get<{ data: TenantUser[] }>(`${BASE}/users`, { query: { role } }),
        customers: (query: Record<string, QueryValue>) => http.get<Paginated<Customer>>(`${BASE}/customers`, { query }),
        slaPolicies: (query: Record<string, QueryValue> = { per_page: 100 }) =>
            http.get<Paginated<SlaPolicy>>(`${BASE}/sla-policies`, { query }),
        slaTemplates: () => http.get<{ data: SlaTemplate[] }>(`${BASE}/sla/templates`),
    };
}

export function useTicketsApi() {
    return createTicketsApi(useHttpClient());
}

export function useDirectoryApi() {
    return createDirectoryApi(useHttpClient());
}
