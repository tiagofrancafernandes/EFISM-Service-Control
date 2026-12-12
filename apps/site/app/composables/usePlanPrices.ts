import { computed } from 'vue';
import { useRuntimeConfig } from '#imports';

export type PlanId = 'starter' | 'professional' | 'enterprise';

export function usePlanPrices() {
    const runtimeConfig = useRuntimeConfig();

    return computed<Record<PlanId, string>>(() => {
        const publicConfig = runtimeConfig.public as Record<string, unknown>;

        const read = (key: string): string => {
            const value = publicConfig[key];

            if (typeof value !== 'string') {
                return '';
            }

            return value.trim();
        };

        return {
            starter: read('planStarterPrice'),
            professional: read('planProfessionalPrice'),
            enterprise: read('planEnterprisePrice'),
        };
    });
}
