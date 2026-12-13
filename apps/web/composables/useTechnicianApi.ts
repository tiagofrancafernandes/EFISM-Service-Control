import { useHttpClient, type HttpClient } from '@saas/ui';
import type { DraftPayload, FieldServiceOrder, Paginated, ServicePhoto, ServicePhotoKind } from '../types/api';

const BASE = '/api/tenant';

/** Orders that still represent work for the technician. */
export const ACTIVE_ORDER_STATUSES = ['pending', 'scheduled', 'in_progress'];

/**
 * Thin typed wrapper over the field execution endpoints (006-01/006-02). No state and no error handling.
 */
export function createTechnicianApi(http: HttpClient) {
    return {
        /** The API already scopes the list to the orders assigned to the authenticated technician. */
        list: () =>
            http.get<Paginated<FieldServiceOrder>>(`${BASE}/service-orders`, {
                query: { status: ACTIVE_ORDER_STATUSES, per_page: 100 },
            }),

        async get(id: number): Promise<FieldServiceOrder> {
            const response = await http.get<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}`);

            return response.data;
        },

        async start(id: number): Promise<FieldServiceOrder> {
            const response = await http.post<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}/start`);

            return response.data;
        },

        async saveDraft(id: number, payload: DraftPayload): Promise<FieldServiceOrder> {
            const response = await http.put<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}/draft`, payload);

            return response.data;
        },

        async photos(id: number): Promise<ServicePhoto[]> {
            const response = await http.get<{ data: ServicePhoto[] }>(`${BASE}/service-orders/${id}/photos`);

            return response.data;
        },

        async uploadPhoto(id: number, kind: ServicePhotoKind, file: File): Promise<ServicePhoto> {
            const form = new FormData();

            form.append('kind', kind);
            form.append('file', file);

            const response = await http.post<{ data: ServicePhoto }>(`${BASE}/service-orders/${id}/photos`, form);

            return response.data;
        },

        removePhoto: (id: number, photoId: number) => http.delete(`${BASE}/service-orders/${id}/photos/${photoId}`),

        async photoUrl(photoId: number): Promise<string> {
            const response = await http.get<{ data: { url: string } }>(`${BASE}/attachments/${photoId}/url`);

            return response.data.url;
        },

        async saveSignature(id: number, signature: string, signerName: string): Promise<FieldServiceOrder> {
            const response = await http.put<{ data: FieldServiceOrder }>(`${BASE}/service-orders/${id}/signature`, {
                signature,
                signer_name: signerName,
            });

            return response.data;
        },

        async complete(id: number, payload: DraftPayload): Promise<FieldServiceOrder> {
            const response = await http.post<{ data: FieldServiceOrder }>(
                `${BASE}/service-orders/${id}/complete`,
                payload
            );

            return response.data;
        },

        pdf: (id: number) => http.get<Blob>(`${BASE}/service-orders/${id}/pdf`, { responseType: 'blob' }),
    };
}

export type TechnicianApi = ReturnType<typeof createTechnicianApi>;

export function useTechnicianApi(): TechnicianApi {
    return createTechnicianApi(useHttpClient());
}
