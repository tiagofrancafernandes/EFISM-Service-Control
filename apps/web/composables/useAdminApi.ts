import { useHttpClient, type HttpClient } from '@saas/ui';
import type { Customer, Department, Paginated, SlaPolicy, SlaTemplate, TenantUser } from '../types/api';
import type { QueryValue } from '../utils/ticketQuery';

const BASE = '/api/tenant';

export interface SlaTemplateImportItem {
    key: string;
    name?: string;
    first_response_minutes?: number;
    resolution_minutes?: number;
    is_default?: boolean;
}

/**
 * Admin resources of the tenant (customers, departments, users, SLA). Authorization is enforced by the API; the
 * screens only hide what the session cannot do.
 */
export function createAdminApi(http: HttpClient) {
    return {
        customers: {
            list: (query: Record<string, QueryValue>) => http.get<Paginated<Customer>>(`${BASE}/customers`, { query }),
            create: (payload: Record<string, unknown>) => http.post(`${BASE}/customers`, payload),
            update: (id: number, payload: Record<string, unknown>) => http.put(`${BASE}/customers/${id}`, payload),
            remove: (id: number) => http.delete(`${BASE}/customers/${id}`),
        },
        departments: {
            list: (query: Record<string, QueryValue>) =>
                http.get<Paginated<Department>>(`${BASE}/departments`, { query }),
            create: (payload: Record<string, unknown>) => http.post(`${BASE}/departments`, payload),
            update: (id: number, payload: Record<string, unknown>) => http.put(`${BASE}/departments/${id}`, payload),
            remove: (id: number) => http.delete(`${BASE}/departments/${id}`),
            syncUsers: (id: number, userIds: number[]) =>
                http.put(`${BASE}/departments/${id}/users`, { user_ids: userIds }),
        },
        users: {
            list: () => http.get<{ data: TenantUser[] }>(`${BASE}/users`),
            create: (payload: Record<string, unknown>) => http.post(`${BASE}/users`, payload),
            update: (id: number, payload: Record<string, unknown>) => http.put(`${BASE}/users/${id}`, payload),
            remove: (id: number) => http.delete(`${BASE}/users/${id}`),
        },
        sla: {
            list: (query: Record<string, QueryValue>) =>
                http.get<Paginated<SlaPolicy>>(`${BASE}/sla-policies`, { query }),
            create: (payload: Record<string, unknown>) => http.post(`${BASE}/sla-policies`, payload),
            update: (id: number, payload: Record<string, unknown>) => http.put(`${BASE}/sla-policies/${id}`, payload),
            remove: (id: number) => http.delete(`${BASE}/sla-policies/${id}`),
            setDefault: (id: number) => http.post(`${BASE}/sla-policies/${id}/default`),
            templates: () => http.get<{ data: SlaTemplate[] }>(`${BASE}/sla/templates`),
            importTemplates: (templates: SlaTemplateImportItem[]) =>
                http.post<{ data: SlaPolicy[] }>(`${BASE}/sla/templates/import`, { templates }),
        },
    };
}

export type AdminApi = ReturnType<typeof createAdminApi>;

export function useAdminApi(): AdminApi {
    return createAdminApi(useHttpClient());
}
