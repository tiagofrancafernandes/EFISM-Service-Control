import { computed } from 'vue';
import { useRuntimeConfig } from '#imports';
import { buildFaqLinks, type FaqLinks, type FaqPublicConfig } from '../utils/faqLinks';

export function useFaqLinks() {
    const runtimeConfig = useRuntimeConfig();

    return computed<FaqLinks>(() => buildFaqLinks(runtimeConfig.public as FaqPublicConfig));
}
