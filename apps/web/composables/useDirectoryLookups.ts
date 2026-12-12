import { ref } from 'vue';
import { useAuthSession } from '@saas/ui';
import type { Department, TenantUser } from '../types/api';

export interface DirectoryLookupApi {
    departments(): Promise<{ data: Department[] }>;
    users(role?: string): Promise<{ data: TenantUser[] }>;
}

/**
 * Departments (everyone with ticket access) and staff users (only sessions holding `users.manage`, because the API
 * restricts the user directory to administrators). Lookup failures degrade to empty lists: filters stay usable.
 */
export function useDirectoryLookups(api: DirectoryLookupApi) {
    const { user } = useAuthSession();

    const departments = ref<Department[]>([]);
    const staff = ref<TenantUser[]>([]);

    async function load(): Promise<void> {
        const canListUsers = (user.value?.permissions ?? []).includes('users.manage');

        const [departmentsResult, staffResult] = await Promise.allSettled([
            api.departments(),
            canListUsers ? api.users() : Promise.resolve({ data: [] as TenantUser[] }),
        ]);

        if (departmentsResult.status === 'fulfilled') {
            departments.value = departmentsResult.value.data;
        }

        if (staffResult.status === 'fulfilled') {
            staff.value = staffResult.value.data.filter(
                (candidate) => candidate.roles.includes('agent') || candidate.roles.includes('admin')
            );
        }
    }

    return { departments, staff, load };
}
