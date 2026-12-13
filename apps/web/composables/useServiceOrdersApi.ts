import { useHttpClient, type HttpClient } from '@saas/ui';
import type { FieldServiceOrder, Paginated, ServicePhoto } from '../types/api';
import type { QueryValue } from '../utils/ticketQuery';

const BASE = '/api/tenant';

export interface SchedulePayload {
    technician_id: number;
    /** ISO 8601 moment, or null to only (re)assign the technician. */
    scheduled_for: string | null;
}

/**
 * Typed wrapper over the service order endpoints used by agents and admins (006-01/006-02). No state, no error
 * handling: callers map errors.
 */
export function createServiceOrdersApi(http: HttpClient) {
    return {
        list: (query: Record<string, QueryValue>) =>
            http.get<Paginated<FieldServiceOrder>>(`${BASE}/service-orders`, { query }),

        async get(id: number): Promise<FieldServiceOrder> {
            const response = await http.get<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}`);

            return response.data;
        },

        async schedule(id: number, payload: SchedulePayload): Promise<FieldServiceOrder> {
            const response = await http.put<{ data: FieldServiceOrder }>(
                `${BASE}/service-orders/${id}/schedule`,
                payload
            );

            return response.data;
        },

        async cancel(id: number, reason: string): Promise<FieldServiceOrder> {
            const response = await http.post<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}/cancel`, {
                reason,
            });

            return response.data;
        },

        async photos(id: number): Promise<ServicePhoto[]> {
            const response = await http.get<{ data: ServicePhoto[] }>(`${BASE}/service-orders/${id}/photos`);

            return response.data;
        },

        async photoUrl(photoId: number): Promise<string> {
            const response = await http.get<{ data: { url: string } }>(`${BASE}/attachments/${photoId}/url`);

            return response.data.url;
        },

        pdf: (id: number) => http.get<Blob>(`${BASE}/service-orders/${id}/pdf`, { responseType: 'blob' }),

        /** Orders created from one ticket (newest first). */
        forTicket: (ticketId: number) =>
            http.get<Paginated<FieldServiceOrder>>(`${BASE}/service-orders`, {
                query: { ticket_id: ticketId, per_page: 20 },
            }),
    };
}

export type ServiceOrdersApi = ReturnType<typeof createServiceOrdersApi>;

export function useServiceOrdersApi(): ServiceOrdersApi {
    return createServiceOrdersApi(useHttpClient());
}
