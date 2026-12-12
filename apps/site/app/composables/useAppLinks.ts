import { computed } from 'vue';
import { useRuntimeConfig } from '#imports';
import { buildAppLinks, type AppLinks, type PublicAppConfig } from '../utils/appLinks';

export function useAppLinks() {
    const runtimeConfig = useRuntimeConfig();

    return computed<AppLinks>(() => {
        return buildAppLinks(runtimeConfig.public as PublicAppConfig);
    });
}
