import { ref } from 'vue';
import { useAuthSession } from '@saas/ui';
import type { TenantUser } from '../types/api';

export interface TechnicianLookupApi {
    users(role?: string): Promise<{ data: TenantUser[] }>;
}

/**
 * Technicians available for assignment. The API restricts the user directory to `users.manage`, so other sessions get
 * an empty list (and the screens fall back to keeping the current technician). A failure degrades to an empty list.
 */
export function useTechnicianLookup(api: TechnicianLookupApi) {
    const { user } = useAuthSession();

    const technicians = ref<TenantUser[]>([]);

    async function load(): Promise<void> {
        if (!(user.value?.permissions ?? []).includes('users.manage')) {
            return;
        }

        try {
            const response = await api.users('technician');

            technicians.value = response.data.filter((candidate) => candidate.roles.includes('technician'));
        } catch {
            technicians.value = [];
        }
    }

    return { technicians, load };
}
